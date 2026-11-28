import { z } from 'zod';
import { HttpError } from '../errors.js';

export const STATUSES = ['todo', 'in-progress', 'done'] as const;
export const PRIORITIES = ['low', 'medium', 'high', 'urgent'] as const;
export const CATEGORIES = ['work', 'personal', 'study', 'health', 'finance', 'home', 'other'] as const;
export const DUE_FILTERS = ['overdue', 'today', 'week', 'none'] as const;
export const SORT_FIELDS = ['created_at', 'updated_at', 'due_date', 'priority', 'title', 'status'] as const;

export type TaskStatus = (typeof STATUSES)[number];
export type TaskPriority = (typeof PRIORITIES)[number];
export type TaskCategory = (typeof CATEGORIES)[number];
export type DueFilter = (typeof DUE_FILTERS)[number];
export type SortField = (typeof SORT_FIELDS)[number];
export type SortDirection = 'asc' | 'desc';

export interface TaskListQuery {
  statuses?: TaskStatus[];
  priorities?: TaskPriority[];
  /** May contain the pseudo value 'none' (tasks without a category). */
  categories?: (TaskCategory | 'none')[];
  q?: string;
  due?: DueFilter;
  scope: 'mine' | 'all';
  ownerId?: number;
  sort: SortField;
  order: SortDirection;
  page: number;
  perPage: number;
}

// A query-string value is a string, or an array when the parameter is repeated. Only single values are meaningful.
const ONCE = 'Provide this parameter only once.';
const scalar = () => z.string({ error: ONCE });

/** Comma-separated list of allowed values, de-duplicated, e.g. "todo,in-progress". */
function csv<const T extends string>(allowed: readonly T[]) {
  const parse = (raw: string): T[] | null => {
    const items = [...new Set(raw.split(',').map((s) => s.trim()))];
    return items.every((i): i is T => (allowed as readonly string[]).includes(i)) ? items : null;
  };
  return scalar()
    .refine((raw) => parse(raw) !== null, `Must be one or more of: ${allowed.join(', ')}.`)
    .transform((raw) => parse(raw) ?? []);
}

function oneOf<const T extends string>(allowed: readonly T[]) {
  return scalar().refine((v): v is T => (allowed as readonly string[]).includes(v), `Must be one of: ${allowed.join(', ')}.`);
}

function integer(min: number, max: number) {
  return scalar()
    .regex(/^\d{1,9}$/, `Must be an integer between ${min} and ${max}.`)
    .transform(Number)
    .refine((n) => n >= min && n <= max, `Must be an integer between ${min} and ${max}.`);
}

const schema = z.object({
  status: csv(STATUSES).optional(),
  priority: csv(PRIORITIES).optional(),
  category: csv([...CATEGORIES, 'none'] as const).optional(),
  q: scalar()
    .transform((v) => v.trim())
    .refine((v) => Array.from(v).length <= 100, 'Must be at most 100 characters.')
    .transform((v) => (v === '' ? undefined : v))
    .optional(),
  due: oneOf(DUE_FILTERS).optional(),
  scope: oneOf(['mine', 'all'] as const).optional(),
  owner_id: integer(1, 999_999_999).optional(),
  sort: oneOf(SORT_FIELDS).optional(),
  order: oneOf(['asc', 'desc'] as const).optional(),
  page: integer(1, 1_000_000).optional(),
  per_page: integer(1, 100).optional(),
});

/** Validates the query string like the PHP `Validator::forQuery`: every problem is reported, per field, as 400. */
export function parseTaskListQuery(input: Record<string, unknown>): TaskListQuery {
  const result = schema.safeParse(input);
  if (!result.success) {
    const fields: Record<string, string[]> = {};
    for (const issue of result.error.issues) {
      const name = String(issue.path[0] ?? 'query');
      (fields[name] ??= []).push(issue.message);
    }
    throw HttpError.invalidQuery(fields);
  }

  const v = result.data;
  if (v.scope === 'mine' && v.owner_id !== undefined) {
    throw HttpError.invalidQuery({ scope: ['scope=mine contradicts owner_id.'] });
  }

  return {
    ...(v.status && { statuses: v.status }),
    ...(v.priority && { priorities: v.priority }),
    ...(v.category && { categories: v.category }),
    ...(v.q !== undefined && { q: v.q }),
    ...(v.due && { due: v.due }),
    scope: v.scope ?? 'mine',
    ...(v.owner_id !== undefined && { ownerId: v.owner_id }),
    sort: v.sort ?? 'created_at',
    order: v.order ?? 'desc',
    page: v.page ?? 1,
    perPage: v.per_page ?? 20,
  };
}
