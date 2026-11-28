import { describe, expect, it } from 'vitest';
import type { Task } from '@/lib/types';
import { applyOptimisticStatus, restoreSnapshots, taskKeys, type TaskListResult } from '../cache';
import { QueryClient } from '@tanstack/react-query';
import { toApiParams } from '../api';
import { activeFilterCount, clearedFilters, DEFAULT_FILTERS, parseFilters, writeFilters } from '../filters';
import { toCreatePayload, toFormValues, toPatch, EMPTY_FORM } from '../form';
import { isRealDate, taskFormSchema } from '../schemas';
import { snippet, splitHighlight } from '../search-highlight';

const params = (query: string) => new URLSearchParams(query);

describe('filters <-> URL', () => {
  it('reads defaults from an empty query string', () => {
    expect(parseFilters(params(''))).toEqual(DEFAULT_FILTERS);
  });

  it('round-trips every filter through the query string', () => {
    const filters = {
      ...DEFAULT_FILTERS,
      q: 'report',
      status: ['todo', 'done'] as const,
      priority: ['high'] as const,
      category: ['work', 'none'] as const,
      due: 'week' as const,
      ownerId: 7,
      sort: 'due_date' as const,
      order: 'asc' as const,
      page: 3,
      perPage: 50,
    };
    const written = writeFilters(new URLSearchParams(), {
      ...filters,
      status: [...filters.status],
      priority: [...filters.priority],
      category: [...filters.category],
    });
    expect(parseFilters(written)).toEqual({
      ...filters,
      status: [...filters.status],
      priority: [...filters.priority],
      category: [...filters.category],
    });
  });

  it('writes only non-default values, so shared links stay short', () => {
    expect(writeFilters(new URLSearchParams(), DEFAULT_FILTERS).toString()).toBe('');
    expect(writeFilters(new URLSearchParams(), { ...DEFAULT_FILTERS, page: 2 }).toString()).toBe('page=2');
  });

  it('keeps unrelated parameters such as the view', () => {
    const next = writeFilters(params('view=board&q=old'), { ...DEFAULT_FILTERS, q: 'new' });
    expect(next.get('view')).toBe('board');
    expect(next.get('q')).toBe('new');
  });

  it('ignores unknown or malicious values from a hand-edited URL', () => {
    const parsed = parseFilters(
      params('status=todo,bogus&priority=<script>&due=never&sort=password&page=-4&per_page=7&owner_id=abc'),
    );
    expect(parsed.status).toEqual(['todo']);
    expect(parsed.priority).toEqual([]);
    expect(parsed.due).toBeNull();
    expect(parsed.sort).toBe('created_at');
    expect(parsed.page).toBe(1);
    expect(parsed.perPage).toBe(20);
    expect(parsed.ownerId).toBeNull();
  });

  it('caps the search text at 100 characters', () => {
    expect(parseFilters(params(`q=${'a'.repeat(150)}`)).q).toHaveLength(100);
  });

  it('counts narrowing filters but not sort or paging, and clearing keeps sort and page size', () => {
    const filters = {
      ...DEFAULT_FILTERS,
      q: 'x',
      priority: ['low' as const],
      sort: 'title' as const,
      perPage: 50,
      page: 4,
    };
    expect(activeFilterCount(filters)).toBe(2);
    expect(clearedFilters(filters)).toEqual({ ...DEFAULT_FILTERS, sort: 'title', perPage: 50 });
  });

  it('sends the owner only in the admin scope and leaves the status out for board columns', () => {
    const filters = { ...DEFAULT_FILTERS, ownerId: 4, status: ['todo' as const], q: 'a' };
    expect(toApiParams(filters, 'mine')).not.toHaveProperty('owner_id');
    expect(toApiParams(filters, 'mine')).not.toHaveProperty('scope');
    expect(toApiParams(filters, 'all')).toMatchObject({ scope: 'all', owner_id: 4, status: 'todo' });
    expect(toApiParams(filters, 'all', { omitStatus: true })).not.toHaveProperty('status');
  });
});

describe('search highlight', () => {
  it('splits around case-insensitive matches and treats the query literally', () => {
    expect(splitHighlight('Renew Passport, renew visa', 'renew')).toEqual([
      { text: 'Renew', match: true },
      { text: ' Passport, ', match: false },
      { text: 'renew', match: true },
      { text: ' visa', match: false },
    ]);
    expect(splitHighlight('a.b (c)', '.')).toEqual([
      { text: 'a', match: false },
      { text: '.', match: true },
      { text: 'b (c)', match: false },
    ]);
    expect(splitHighlight('nothing', '')).toEqual([{ text: 'nothing', match: false }]);
  });

  it('moves the snippet window so a late match stays visible', () => {
    const text = `${'word '.repeat(60)}passport ${'tail '.repeat(30)}`;
    const out = snippet(text, 'passport', 100);
    expect(out).toContain('passport');
    expect(out.startsWith('…')).toBe(true);
    expect(snippet('short text', 'x')).toBe('short text');
  });
});

describe('form <-> API payloads', () => {
  const task = {
    id: 1,
    title: 'Buy milk',
    description: null,
    status: 'todo',
    priority: 'low',
    category: null,
    due_date: '2026-12-01',
    user_id: 5,
    owner: { id: 5, name: 'A' },
  } as Task;

  it('maps a task to form strings', () => {
    expect(toFormValues(task)).toMatchObject({
      description: '',
      category: '',
      due_date: '2026-12-01',
      user_id: '5',
    });
  });

  it('leaves empty optional fields out of a create body, and the owner unless an admin chose someone else', () => {
    const base = { ...EMPTY_FORM, title: '  Pay rent ', category: 'finance' as const };
    expect(toCreatePayload(base, 5)).toEqual({
      title: 'Pay rent',
      status: 'todo',
      priority: 'medium',
      category: 'finance',
    });
    expect(toCreatePayload({ ...base, user_id: '5' }, 5)).not.toHaveProperty('user_id');
    expect(toCreatePayload({ ...base, user_id: '9' }, 5)).toHaveProperty('user_id', 9);
  });

  it('sends only dirty fields in a PATCH and turns cleared fields into null', () => {
    const values = { ...toFormValues(task), title: 'Buy oat milk', due_date: '' };
    expect(toPatch(values, ['title', 'due_date'])).toEqual({ title: 'Buy oat milk', due_date: null });
  });
});

describe('task schema', () => {
  const valid = { ...EMPTY_FORM, title: 'Hello' };
  it('requires a title and limits lengths like the API', () => {
    expect(taskFormSchema.safeParse({ ...valid, title: '   ' }).success).toBe(false);
    expect(taskFormSchema.safeParse({ ...valid, title: 'a'.repeat(201) }).success).toBe(false);
    expect(taskFormSchema.safeParse({ ...valid, description: 'a'.repeat(5001) }).success).toBe(false);
    expect(taskFormSchema.safeParse(valid).success).toBe(true);
  });

  it('accepts only real calendar dates in the supported range', () => {
    expect(isRealDate('2026-02-29')).toBe(false);
    expect(isRealDate('2028-02-29')).toBe(true);
    expect(isRealDate('1969-12-31')).toBe(false);
    expect(isRealDate('2026-1-5')).toBe(false);
  });
});

describe('optimistic cache updates', () => {
  const make = (id: number, status: Task['status']): Task =>
    ({
      id,
      title: `T${id}`,
      status,
      completed_at: null,
      is_overdue: false,
      user_id: 1,
      owner: { id: 1, name: 'A' },
    }) as Task;
  const meta = {
    page: 1,
    per_page: 20,
    total: 2,
    total_pages: 1,
    status_counts: { todo: 2, 'in-progress': 0, done: 0 },
  };

  it('updates the list rows and tab counts, and restores them from the snapshot', () => {
    const client = new QueryClient();
    const key = taskKeys.list('mine', {});
    client.setQueryData<TaskListResult>(key, { data: [make(1, 'todo'), make(2, 'todo')], meta });

    const snapshots = applyOptimisticStatus(client, make(1, 'todo'), 'done');
    const during = client.getQueryData<TaskListResult>(key);
    expect(during?.data[0]?.status).toBe('done');
    expect(during?.data[0]?.completed_at).not.toBeNull();
    expect(during?.meta.status_counts).toEqual({ todo: 1, 'in-progress': 0, done: 1 });

    restoreSnapshots(client, snapshots);
    expect(client.getQueryData<TaskListResult>(key)?.data[0]?.status).toBe('todo');
    expect(client.getQueryData<TaskListResult>(key)?.meta.status_counts.todo).toBe(2);
  });

  it('moves a card between board columns', () => {
    const client = new QueryClient();
    const column = (status: Task['status'], rows: Task[]) =>
      client.setQueryData(taskKeys.board('mine', status, {}), {
        pages: [{ data: rows, meta: { ...meta, total: rows.length } }],
        pageParams: [1],
      });
    column('todo', [make(1, 'todo')]);
    column('done', []);
    applyOptimisticStatus(client, make(1, 'todo'), 'done');
    const read = (status: Task['status']) =>
      client.getQueryData<{ pages: TaskListResult[] }>(taskKeys.board('mine', status, {}))?.pages[0];
    expect(read('todo')?.data).toHaveLength(0);
    expect(read('done')?.data.map((t) => t.id)).toEqual([1]);
    expect(read('done')?.meta.total).toBe(1);
  });
});
