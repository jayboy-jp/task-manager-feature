import type { TaskCategory, TaskPriority, TaskStatus } from '@/lib/types';
import {
  CATEGORIES,
  DEFAULT_PAGE_SIZE,
  DUE_VALUES,
  PAGE_SIZES,
  PRIORITIES,
  SEARCH_MAX_LENGTH,
  SORT_VALUES,
  STATUSES,
  type DueFilter,
  type SortKey,
} from './constants';

export type CategoryFilterValue = TaskCategory | 'none';
export type TaskView = 'list' | 'board';
export type SortOrder = 'asc' | 'desc';

/** Everything the toolbar can change. Lives in the URL, so every state is a shareable link. */
export interface TaskFilters {
  q: string;
  status: TaskStatus[];
  priority: TaskPriority[];
  category: CategoryFilterValue[];
  due: DueFilter | null;
  ownerId: number | null;
  sort: SortKey;
  order: SortOrder;
  page: number;
  perPage: number;
}

export const DEFAULT_FILTERS: TaskFilters = {
  q: '',
  status: [],
  priority: [],
  category: [],
  due: null,
  ownerId: null,
  sort: 'created_at',
  order: 'desc',
  page: 1,
  perPage: DEFAULT_PAGE_SIZE,
};

function csv<T extends string>(raw: string | null, allowed: readonly string[]): T[] {
  if (!raw) return [];
  const seen = new Set<string>();
  for (const part of raw.split(',')) {
    if (allowed.includes(part)) seen.add(part);
  }
  return [...seen] as T[];
}

function positiveInt(raw: string | null): number | null {
  if (!raw || !/^\d+$/.test(raw)) return null;
  const n = Number(raw);
  return n >= 1 ? n : null;
}

/** Reads filters defensively: anything unknown in a hand-edited URL falls back to the default. */
export function parseFilters(params: URLSearchParams): TaskFilters {
  const due = params.get('due');
  const sort = params.get('sort');
  const perPage = positiveInt(params.get('per_page'));
  return {
    q: (params.get('q') ?? '').slice(0, SEARCH_MAX_LENGTH),
    status: csv<TaskStatus>(params.get('status'), STATUSES),
    priority: csv<TaskPriority>(params.get('priority'), PRIORITIES),
    category: csv<CategoryFilterValue>(params.get('category'), [...CATEGORIES, 'none']),
    due: DUE_VALUES.includes(due as DueFilter) ? (due as DueFilter) : null,
    ownerId: positiveInt(params.get('owner_id')),
    sort: SORT_VALUES.includes(sort as SortKey) ? (sort as SortKey) : DEFAULT_FILTERS.sort,
    order: params.get('order') === 'asc' ? 'asc' : 'desc',
    page: positiveInt(params.get('page')) ?? 1,
    perPage:
      perPage !== null && (PAGE_SIZES as readonly number[]).includes(perPage) ? perPage : DEFAULT_PAGE_SIZE,
  };
}

/** Writes only non-default values so URLs stay short and clean. */
export function writeFilters(params: URLSearchParams, filters: TaskFilters): URLSearchParams {
  const next = new URLSearchParams(params);
  for (const key of [
    'q',
    'status',
    'priority',
    'category',
    'due',
    'owner_id',
    'sort',
    'order',
    'page',
    'per_page',
  ]) {
    next.delete(key);
  }
  if (filters.q) next.set('q', filters.q);
  if (filters.status.length) next.set('status', filters.status.join(','));
  if (filters.priority.length) next.set('priority', filters.priority.join(','));
  if (filters.category.length) next.set('category', filters.category.join(','));
  if (filters.due) next.set('due', filters.due);
  if (filters.ownerId) next.set('owner_id', String(filters.ownerId));
  if (filters.sort !== DEFAULT_FILTERS.sort) next.set('sort', filters.sort);
  if (filters.order !== DEFAULT_FILTERS.order) next.set('order', filters.order);
  if (filters.page > 1) next.set('page', String(filters.page));
  if (filters.perPage !== DEFAULT_PAGE_SIZE) next.set('per_page', String(filters.perPage));
  return next;
}

/** Number of narrowing filters (not sort or paging), used for the "Clear filters" affordance. */
export function activeFilterCount(filters: TaskFilters): number {
  return (
    (filters.q ? 1 : 0) +
    (filters.status.length ? 1 : 0) +
    (filters.priority.length ? 1 : 0) +
    (filters.category.length ? 1 : 0) +
    (filters.due ? 1 : 0) +
    (filters.ownerId ? 1 : 0)
  );
}

export function clearedFilters(filters: TaskFilters): TaskFilters {
  return {
    ...DEFAULT_FILTERS,
    sort: filters.sort,
    order: filters.order,
    perPage: filters.perPage,
  };
}
