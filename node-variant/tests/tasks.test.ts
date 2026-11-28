import request from 'supertest';
import type { Express } from 'express';
import type pg from 'pg';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { bearer, loadFixtures, makeApp, makePool } from './fixtures.js';

let db: pg.Pool;
let app: Express;
let user: string;
let admin: string;

beforeAll(async () => {
  db = makePool();
  await loadFixtures(db);
  app = makeApp(db);
  user = await bearer(2, 'user');
  admin = await bearer(1, 'admin');
});
afterAll(async () => {
  await db.end();
});

interface Task { id: number; title: string; is_overdue: boolean; owner: Record<string, unknown> }
const list = async (query: string, auth = user, headers: Record<string, string> = {}): Promise<request.Response> =>
  request(app).get(`/api/tasks${query}`).set('Authorization', auth).set(headers);
const ids = (res: request.Response): number[] => (res.body as { data: Task[] }).data.map((t) => t.id);

describe('GET /api/tasks', () => {
  it('lists only the caller\'s tasks, newest first, with the envelope and counts', async () => {
    const res = await list('');
    expect(res.status).toBe(200);
    expect(ids(res)).toEqual([1, 2, 3, 4, 5, 6, 7]);
    expect(res.body.meta).toEqual({ page: 1, per_page: 20, total: 7, total_pages: 1, status_counts: { todo: 4, 'in-progress': 1, done: 2 } });
  });

  it('formats a task like the PHP API', async () => {
    const task = (await list('?per_page=1')).body.data[0];
    expect(task).toEqual({
      id: 1, title: 'Pay electricity bill', description: 'Use the savings account', status: 'todo', priority: 'urgent', category: 'finance',
      due_date: '2026-11-27', is_overdue: false, completed_at: null, created_at: '2026-11-20T10:00:00Z', updated_at: expect.stringMatching(/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/) as unknown,
      user_id: 2, owner: { id: 2, name: 'Demo User' },
    });
    const done = (await list('?status=done&sort=created_at&order=asc')).body.data[0];
    expect(done).toMatchObject({ id: 7, completed_at: '2026-11-12T08:00:00Z', is_overdue: false });
  });

  it('filters by status (single and list) and keeps the counts independent of the status filter', async () => {
    const one = await list('?status=done');
    expect(ids(one)).toEqual([3, 7]);
    expect(one.body.meta).toMatchObject({ total: 2, status_counts: { todo: 4, 'in-progress': 1, done: 2 } });
    const two = await list('?status=todo,in-progress');
    expect(ids(two)).toEqual([1, 2, 4, 5, 6]);
    expect(two.body.meta.total).toBe(5);
  });

  it('filters by priority, category (incl. none) and combinations', async () => {
    expect(ids(await list('?priority=urgent,high'))).toEqual([1, 2]);
    expect(ids(await list('?category=finance'))).toEqual([1, 2]);
    expect(ids(await list('?category=none'))).toEqual([5]);
    expect(ids(await list('?category=health,none'))).toEqual([3, 5]);
    expect(ids(await list('?status=todo&priority=low&category=work'))).toEqual([6]);
  });

  it('applies the other filters to the counts but not the status one', async () => {
    const res = await list('?priority=medium&status=done');
    expect(ids(res)).toEqual([7]);
    expect(res.body.meta.status_counts).toEqual({ todo: 1, 'in-progress': 1, done: 1 });
  });

  it('searches title and description case-insensitively and treats LIKE wildcards literally', async () => {
    expect(ids(await list('?q=ELECTRICITY'))).toEqual([1]);
    expect(ids(await list('?q=savings'))).toEqual([1]);
    expect(ids(await list('?q=100%25'))).toEqual([5]);
    expect(ids(await list('?q=%25'))).toEqual([5]);
    expect(ids(await list('?q=snake_case'))).toEqual([6]);
    expect(ids(await list('?q=snake%5Fcase'))).toEqual([6]);
    expect(ids(await list('?q=snakeXcase'))).toEqual([]);
    expect(ids(await list('?q=%20%20'))).toHaveLength(7);
  });

  it('is not injectable through any parameter', async () => {
    const payload = encodeURIComponent("'; DROP TABLE tasks; --");
    expect(ids(await list(`?q=${payload}`))).toEqual([]);
    for (const param of ['status', 'priority', 'category', 'sort', 'order', 'due', 'scope', 'page', 'per_page']) {
      expect((await list(`?${param}=${payload}`)).status).toBe(400);
    }
    expect((await list('?q=%27%20OR%201%3D1%20--')).body.data).toEqual([]);
    expect((await db.query('SELECT count(*)::int AS n FROM tasks')).rows[0]).toEqual({ n: 10 });
    expect((await list('', user, { 'X-Timezone': "UTC'; DROP TABLE tasks; --" })).status).toBe(200);
  });

  it('filters by due date relative to the viewer\'s day', async () => {
    expect(ids(await list('?due=overdue'))).toEqual([2]);
    expect(ids(await list('?due=today'))).toEqual([1]);
    expect(ids(await list('?due=week&sort=due_date&order=asc'))).toEqual([1, 4]);
    expect(ids(await list('?due=none'))).toEqual([3, 5]);
    // 2026-11-27 10:00 UTC is already 2026-11-28 in Kiritimati (UTC+14): the pay-by-today task becomes overdue.
    expect(ids(await list('?due=overdue', user, { 'X-Timezone': 'Pacific/Kiritimati' }))).toEqual([1, 2]);
    expect(ids(await list('?due=overdue', user, { 'X-Timezone': 'Not/AZone' }))).toEqual([2]);
  });

  it('marks overdue tasks (open and past their due date)', async () => {
    const tasks = (await list('')).body.data as Task[];
    expect(tasks.filter((t) => t.is_overdue).map((t) => t.id)).toEqual([2]);
  });

  it('sorts by every field in both directions, ties broken by id', async () => {
    expect(ids(await list('?sort=created_at&order=asc'))).toEqual([7, 6, 5, 4, 3, 2, 1]);
    // ENUM columns sort by declaration order (low < urgent, todo < done), not alphabetically.
    expect(ids(await list('?sort=priority&order=desc'))).toEqual([1, 2, 7, 5, 4, 6, 3]);
    expect(ids(await list('?sort=priority&order=asc'))).toEqual([3, 6, 4, 5, 7, 2, 1]);
    expect(ids(await list('?sort=title&order=asc'))).toEqual([4, 3, 7, 1, 5, 2, 6]);
    expect(ids(await list('?sort=status&order=asc'))).toEqual([1, 2, 5, 6, 4, 3, 7]);
    expect(ids(await list('?sort=updated_at&order=desc'))).toHaveLength(7);
  });

  it('sorts tasks without a due date last in both directions', async () => {
    expect(ids(await list('?sort=due_date&order=asc'))).toEqual([7, 2, 1, 4, 6, 3, 5]);
    expect(ids(await list('?sort=due_date&order=desc'))).toEqual([6, 4, 1, 2, 7, 5, 3]);
  });

  it('paginates and reports the totals; a page past the end is empty, not an error', async () => {
    const p1 = await list('?per_page=3&page=1');
    expect(ids(p1)).toEqual([1, 2, 3]);
    expect(p1.body.meta).toMatchObject({ page: 1, per_page: 3, total: 7, total_pages: 3 });
    expect(ids(await list('?per_page=3&page=3'))).toEqual([7]);
    const beyond = await list('?per_page=3&page=9');
    expect(beyond.status).toBe(200);
    expect(beyond.body.data).toEqual([]);
    expect(beyond.body.meta).toMatchObject({ total: 7, total_pages: 3, status_counts: { todo: 4, 'in-progress': 1, done: 2 } });
  });

  it('returns an empty page with zero counts when nothing matches', async () => {
    const res = await list('?q=zzzzzz');
    expect(res.body).toEqual({ data: [], meta: { page: 1, per_page: 20, total: 0, total_pages: 0, status_counts: { todo: 0, 'in-progress': 0, done: 0 } } });
  });

  it('reports every invalid parameter with its field', async () => {
    const res = await list('?status=nope&per_page=101&page=0&sort=owner&order=up&due=soon&q=' + 'x'.repeat(101) + '&scope=everyone&category=zzz&priority=huge');
    expect(res.status).toBe(400);
    expect(res.body.error.code).toBe('invalid_query');
    expect(Object.keys(res.body.error.fields as object).sort()).toEqual(['category', 'due', 'order', 'page', 'per_page', 'priority', 'q', 'scope', 'sort', 'status']);
    expect((await list('?status=todo&status=done')).body.error.fields).toHaveProperty('status');
    expect((await list('?page=1.5')).status).toBe(400);
    expect((await list('?page=-1')).status).toBe(400);
    expect((await list('?per_page=0')).status).toBe(400);
  });

  it('ignores unknown parameters', async () => {
    expect((await list('?foo=bar')).status).toBe(200);
  });
});

describe('scoping', () => {
  it('forbids scope=all and owner_id for a regular user', async () => {
    for (const q of ['?scope=all', '?owner_id=3', '?scope=mine&owner_id=2']) {
      const res = await list(q);
      expect(res.status, q).toBe(q.includes('scope=mine') ? 400 : 403);
      if (res.status === 403) expect(res.body.error.code).toBe('forbidden');
    }
  });

  it('shows an admin their own tasks by default, with the owner e-mail visible to admins only', async () => {
    const res = await list('', admin);
    expect(ids(res)).toEqual([10]);
    expect((res.body.data as Task[])[0]?.owner).toEqual({ id: 1, name: 'Admin User', email: 'admin@example.com' });
  });

  it('lets an admin list everyone (scope=all) and one owner (owner_id)', async () => {
    const all = await list('?scope=all', admin);
    expect(all.body.meta.total).toBe(10);
    expect(ids(all)).toEqual([10, 8, 1, 2, 3, 4, 5, 6, 7, 9]);
    expect(ids(await list('?owner_id=3', admin))).toEqual([8, 9]);
    expect(ids(await list('?scope=all&owner_id=3', admin))).toEqual([8, 9]);
    expect((await list('?scope=all&q=renew', admin)).body.meta.total).toBe(2);
  });
});

describe('GET /api/tasks/:id', () => {
  const get = async (id: string, auth = user): Promise<request.Response> => request(app).get(`/api/tasks/${id}`).set('Authorization', auth);

  it('returns an own task in the data envelope', async () => {
    const res = await get('1');
    expect(res.status).toBe(200);
    expect(res.body.data).toMatchObject({ id: 1, title: 'Pay electricity bill', owner: { id: 2, name: 'Demo User' } });
    expect(res.body.data.owner).not.toHaveProperty('email');
  });

  it('is 403 for another user\'s task and fine for an admin', async () => {
    const res = await get('8');
    expect(res.status).toBe(403);
    expect(res.body.error.code).toBe('forbidden');
    const adminRes = await get('8', admin);
    expect(adminRes.status).toBe(200);
    expect(adminRes.body.data.owner).toEqual({ id: 3, name: 'Jane Doe', email: 'jane@example.com' });
  });

  it('is 404 for a missing, malformed or injected id', async () => {
    for (const id of ['999', '0', '-1', 'abc', '1.5', '1%20OR%201%3D1', '99999999999999999999', '%E0%A4%A']) {
      const res = await get(id);
      expect(res.status, id).toBe(404);
      expect(res.body.error.code).toBe('not_found');
    }
  });
});
