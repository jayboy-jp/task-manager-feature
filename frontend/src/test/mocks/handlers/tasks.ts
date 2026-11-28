import { http } from 'msw';
import type { Task, TaskCategory, TaskPriority, TaskStatus } from '@/lib/types';
import { currentUser, db, envelope, nextId, problem, type MockUser } from '../db';

/**
 * Mock of the tasks endpoints over the shared in-memory db. It follows docs/openapi.yaml closely (filters, sort,
 * pagination, `status_counts`, validation errors with `fields`, 401/403/404, admin scope rules) so the UI behaves the
 * same against the mock and the real API. Audit-log entries are not written here.
 */
const STATUSES: TaskStatus[] = ['todo', 'in-progress', 'done'];
const PRIORITIES: TaskPriority[] = ['low', 'medium', 'high', 'urgent'];
const CATEGORIES: TaskCategory[] = ['work', 'personal', 'study', 'health', 'finance', 'home', 'other'];
const DUES = ['overdue', 'today', 'week', 'none'];
const SORTS = ['created_at', 'updated_at', 'due_date', 'priority', 'title', 'status'];

const dayString = (date: Date) =>
  `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
const today = () => dayString(new Date());
const plusDays = (days: number) => {
  const date = new Date();
  date.setDate(date.getDate() + days);
  return dayString(date);
};

function isRealDate(value: unknown): value is string {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const [y = 0, m = 1, d = 1] = value.split('-').map(Number);
  const date = new Date(Date.UTC(y, m - 1, d));
  return date.getUTCMonth() === m - 1 && date.getUTCDate() === d && y >= 1970 && y <= 2100;
}

const unauthenticated = () => problem(401, 'token_missing', 'Authentication required.');
const forbidden = () => problem(403, 'forbidden', "You don't have access to this.");
const notFound = () => problem(404, 'not_found', 'Task not found.');

/** The owner's e-mail is only shown to administrators, like the real API. */
function present(task: Task, viewer: MockUser): Task {
  const { email: _email, ...owner } = task.owner;
  return { ...task, owner: viewer.role === 'admin' ? task.owner : owner };
}

function csv<T extends string>(
  raw: string | null,
  allowed: readonly string[],
  field: string,
  errors: Fields,
): T[] {
  if (raw === null || raw === '') return [];
  const values = raw.split(',');
  const bad = values.filter((value) => !allowed.includes(value));
  if (bad.length) errors[field] = [`Unsupported value: ${bad.join(', ')}.`];
  return values as T[];
}

type Fields = Record<string, string[]>;

function intParam(
  raw: string | null,
  field: string,
  fallback: number,
  min: number,
  max: number,
  errors: Fields,
) {
  if (raw === null) return fallback;
  const value = Number(raw);
  if (!Number.isInteger(value) || value < min || value > max) {
    errors[field] = [`Must be an integer between ${min} and ${max}.`];
    return fallback;
  }
  return value;
}

const PRIORITY_RANK = Object.fromEntries(PRIORITIES.map((value, index) => [value, index]));
const STATUS_RANK = Object.fromEntries(STATUSES.map((value, index) => [value, index]));

function compare(a: Task, b: Task, sort: string): number {
  switch (sort) {
    case 'priority':
      return (PRIORITY_RANK[a.priority] ?? 0) - (PRIORITY_RANK[b.priority] ?? 0);
    case 'status':
      return (STATUS_RANK[a.status] ?? 0) - (STATUS_RANK[b.status] ?? 0);
    case 'title':
      return a.title.toLowerCase().localeCompare(b.title.toLowerCase());
    case 'due_date':
      return (a.due_date ?? '').localeCompare(b.due_date ?? '');
    case 'updated_at':
      return a.updated_at.localeCompare(b.updated_at);
    default:
      return a.created_at.localeCompare(b.created_at);
  }
}

// --- list ---------------------------------------------------------------------------------------------------

const listTasks = http.get('/api/tasks', ({ request }) => {
  const viewer = currentUser(request);
  if (!viewer) return unauthenticated();
  const query = new URL(request.url).searchParams;
  const errors: Fields = {};

  const status = csv<TaskStatus>(query.get('status'), STATUSES, 'status', errors);
  const priority = csv<TaskPriority>(query.get('priority'), PRIORITIES, 'priority', errors);
  const category = csv<TaskCategory | 'none'>(
    query.get('category'),
    [...CATEGORIES, 'none'],
    'category',
    errors,
  );
  const due = query.get('due');
  if (due !== null && !DUES.includes(due)) errors.due = ['Unsupported value.'];
  const sort = query.get('sort') ?? 'created_at';
  if (!SORTS.includes(sort)) errors.sort = ['Unsupported value.'];
  const order = query.get('order') ?? 'desc';
  if (order !== 'asc' && order !== 'desc') errors.order = ['Must be asc or desc.'];
  const q = (query.get('q') ?? '').toLowerCase();
  if (q.length > 100) errors.q = ['At most 100 characters.'];
  const page = intParam(query.get('page'), 'page', 1, 1, 1_000_000, errors);
  const perPage = intParam(query.get('per_page'), 'per_page', 20, 1, 100, errors);
  const ownerId = query.get('owner_id') === null ? null : Number(query.get('owner_id'));
  if (Object.keys(errors).length)
    return problem(400, 'invalid_query', 'The query string is invalid.', errors);

  // Visibility: users see their own tasks; admins can widen to everyone's or one user's.
  const wantsOthers = query.get('scope') === 'all' || ownerId !== null;
  if (wantsOthers && viewer.role !== 'admin') return forbidden();
  let rows = db.tasks.filter((task) => {
    if (ownerId !== null) return task.user_id === ownerId;
    return query.get('scope') === 'all' ? true : task.user_id === viewer.id;
  });

  const todayValue = today();
  const weekEnd = plusDays(6);
  rows = rows.filter((task) => {
    const open = task.status !== 'done';
    if (q && !`${task.title} ${task.description ?? ''}`.toLowerCase().includes(q)) return false;
    if (priority.length && !priority.includes(task.priority)) return false;
    if (category.length && !category.includes(task.category ?? 'none')) return false;
    if (due === 'overdue') return open && task.due_date !== null && task.due_date < todayValue;
    if (due === 'today') return open && task.due_date === todayValue;
    if (due === 'week')
      return open && task.due_date !== null && task.due_date >= todayValue && task.due_date <= weekEnd;
    if (due === 'none') return task.due_date === null;
    return true;
  });

  // Counts honour every filter except `status`, so the tabs stay right while one is selected.
  const status_counts = { todo: 0, 'in-progress': 0, done: 0 } satisfies Record<TaskStatus, number>;
  for (const task of rows) status_counts[task.status] += 1;
  if (status.length) rows = rows.filter((task) => status.includes(task.status));

  const direction = order === 'asc' ? 1 : -1;
  rows = [...rows].sort((a, b) => {
    if (sort === 'due_date' && (a.due_date === null) !== (b.due_date === null))
      return a.due_date === null ? 1 : -1;
    return compare(a, b, sort) * direction || (a.id - b.id) * direction;
  });

  const total = rows.length;
  const totalPages = Math.max(1, Math.ceil(total / perPage));
  const data = rows.slice((page - 1) * perPage, page * perPage).map((task) => present(task, viewer));
  return envelope(data, { page, per_page: perPage, total, total_pages: totalPages, status_counts });
});

// --- write validation -----------------------------------------------------------------------------------------

interface TaskInput {
  title?: string;
  description?: string | null;
  status?: TaskStatus;
  priority?: TaskPriority;
  category?: TaskCategory | null;
  due_date?: string | null;
  user_id?: number;
}

/** Validates the body of POST / PUT / PATCH. `create` and `replace` need the documented required fields. */
function validate(
  body: unknown,
  mode: 'create' | 'replace' | 'update',
): { input: TaskInput } | { errors: Fields } {
  const errors: Fields = {};
  if (typeof body !== 'object' || body === null || Array.isArray(body)) {
    return { errors: { body: ['Send a JSON object.'] } };
  }
  const raw = body as Record<string, unknown>;
  const input: TaskInput = {};

  if (raw.title !== undefined) {
    const title = typeof raw.title === 'string' ? raw.title.trim() : '';
    if (title.length < 1 || title.length > 200)
      errors.title = ['Title must be between 1 and 200 characters.'];
    else input.title = title;
  } else if (mode !== 'update') {
    errors.title = ['Title is required.'];
  }

  if (raw.description !== undefined) {
    if (raw.description !== null && typeof raw.description !== 'string')
      errors.description = ['Must be text.'];
    else if (typeof raw.description === 'string' && raw.description.length > 5000) {
      errors.description = ['Description must be at most 5000 characters.'];
    } else
      input.description =
        raw.description === null || raw.description.trim() === '' ? null : raw.description.trim();
  }

  for (const [field, allowed] of [
    ['status', STATUSES],
    ['priority', PRIORITIES],
  ] as const) {
    const value = raw[field];
    if (value !== undefined) {
      if (typeof value !== 'string' || !allowed.includes(value as never))
        errors[field] = [`Unsupported ${field}.`];
      else (input as Record<string, unknown>)[field] = value;
    } else if (mode === 'replace') {
      errors[field] = [`${field[0]?.toUpperCase()}${field.slice(1)} is required.`];
    }
  }

  if (raw.category !== undefined) {
    if (raw.category !== null && !CATEGORIES.includes(raw.category as TaskCategory))
      errors.category = ['Unsupported category.'];
    else input.category = raw.category as TaskCategory | null;
  }
  if (raw.due_date !== undefined) {
    if (raw.due_date !== null && !isRealDate(raw.due_date))
      errors.due_date = ['Must be a real date (YYYY-MM-DD).'];
    else input.due_date = raw.due_date as string | null;
  }
  if (raw.user_id !== undefined) {
    if (!Number.isInteger(raw.user_id) || (raw.user_id as number) < 1)
      errors.user_id = ['Must be a user id.'];
    else input.user_id = raw.user_id as number;
  }
  if (mode === 'update' && Object.keys(raw).length === 0) errors.body = ['Send at least one field.'];
  return Object.keys(errors).length ? { errors } : { input };
}

/** Owner changes: only admins, and only to an existing active user (403 / 422 like the real API). */
function checkOwner(viewer: MockUser, input: TaskInput, currentOwner: number | null) {
  if (input.user_id === undefined || input.user_id === currentOwner) return null;
  if (viewer.role !== 'admin') return forbidden();
  const owner = db.users.find((user) => user.id === input.user_id);
  if (!owner || !owner.is_active) {
    return problem(422, 'validation_failed', 'The request body failed validation.', {
      user_id: ['The owner must be an existing, active user.'],
    });
  }
  return null;
}

const invalid = (errors: Fields) =>
  problem(422, 'validation_failed', 'The request body failed validation.', errors);
const overdue = (task: Task) => task.status !== 'done' && task.due_date !== null && task.due_date < today();

function readJson(request: Request): Promise<unknown> {
  return request.json().catch(() => undefined);
}

const createTask = http.post('/api/tasks', async ({ request }) => {
  const viewer = currentUser(request);
  if (!viewer) return unauthenticated();
  const result = validate(await readJson(request), 'create');
  if ('errors' in result) return invalid(result.errors);
  const { input } = result;
  const denied = checkOwner(viewer, input, viewer.id);
  if (denied) return denied;

  const owner = db.users.find((user) => user.id === (input.user_id ?? viewer.id)) ?? viewer;
  const now = new Date().toISOString();
  const status = input.status ?? 'todo';
  const task: Task = {
    id: nextId('task'),
    title: input.title ?? '',
    description: input.description ?? null,
    status,
    priority: input.priority ?? 'medium',
    category: input.category ?? null,
    due_date: input.due_date ?? null,
    is_overdue: false,
    completed_at: status === 'done' ? now : null,
    created_at: now,
    updated_at: now,
    user_id: owner.id,
    owner: { id: owner.id, name: owner.name, email: owner.email },
  };
  task.is_overdue = overdue(task);
  db.tasks.push(task);
  return envelope(present(task, viewer), undefined, {
    status: 201,
    headers: { Location: `/api/tasks/${task.id}` },
  });
});

/** Looks a task up for the signed-in viewer: 401, 404 and 403 exactly as documented. */
function access(request: Request, rawId: string | readonly string[] | undefined) {
  const viewer = currentUser(request);
  if (!viewer) return { error: unauthenticated() };
  const task = /^\d+$/.test(String(rawId)) ? db.tasks.find((row) => row.id === Number(rawId)) : undefined;
  if (!task) return { error: notFound() };
  if (task.user_id !== viewer.id && viewer.role !== 'admin') return { error: forbidden() };
  return { viewer, task };
}

function applyInput(task: Task, input: TaskInput, replace: boolean): void {
  if (replace) {
    // PUT clears optional fields that are omitted.
    task.description = input.description ?? null;
    task.category = input.category ?? null;
    task.due_date = input.due_date ?? null;
  } else {
    if (input.description !== undefined) task.description = input.description;
    if (input.category !== undefined) task.category = input.category;
    if (input.due_date !== undefined) task.due_date = input.due_date;
  }
  if (input.title !== undefined) task.title = input.title;
  if (input.priority !== undefined) task.priority = input.priority;
  if (input.status !== undefined && input.status !== task.status) {
    task.status = input.status;
    task.completed_at = input.status === 'done' ? new Date().toISOString() : null;
  }
  if (input.user_id !== undefined && input.user_id !== task.user_id) {
    const owner = db.users.find((user) => user.id === input.user_id);
    if (owner) {
      task.user_id = owner.id;
      task.owner = { id: owner.id, name: owner.name, email: owner.email };
    }
  }
  task.is_overdue = overdue(task);
  task.updated_at = new Date().toISOString();
}

function writeHandler(method: 'put' | 'patch') {
  return http[method]('/api/tasks/:id', async ({ request, params }) => {
    const found = access(request, params.id);
    if ('error' in found) return found.error;
    const result = validate(await readJson(request), method === 'put' ? 'replace' : 'update');
    if ('errors' in result) return invalid(result.errors);
    const denied = checkOwner(found.viewer, result.input, found.task.user_id);
    if (denied) return denied;
    applyInput(found.task, result.input, method === 'put');
    return envelope(present(found.task, found.viewer));
  });
}

const getTask = http.get('/api/tasks/:id', ({ request, params }) => {
  // `/tasks/stats` belongs to the dashboard handlers: let the next handler answer.
  if (!/^\d+$/.test(String(params.id))) return undefined;
  const found = access(request, params.id);
  return 'error' in found ? found.error : envelope(present(found.task, found.viewer));
});

const deleteTask = http.delete('/api/tasks/:id', ({ request, params }) => {
  const found = access(request, params.id);
  if ('error' in found) return found.error;
  db.tasks = db.tasks.filter((task) => task.id !== found.task.id);
  return new Response(null, { status: 204 });
});

/** GET /admin/users/options: the owner filter and "Assign to" list. Admins only. */
const userOptions = http.get('/api/admin/users/options', ({ request }) => {
  const viewer = currentUser(request);
  if (!viewer) return unauthenticated();
  if (viewer.role !== 'admin') return forbidden();
  const query = new URL(request.url).searchParams;
  const q = (query.get('q') ?? '').toLowerCase();
  const limit = Math.min(200, Math.max(1, Number(query.get('limit') ?? 100) || 100));
  const matches = db.users
    .filter((user) => !q || `${user.name} ${user.email}`.toLowerCase().includes(q))
    .sort((a, b) => a.name.localeCompare(b.name));
  const data = matches
    .slice(0, limit)
    .map(({ id, name, email, is_active }) => ({ id, name, email, is_active }));
  return envelope(data, { total: matches.length, limit });
});

export const taskHandlers = [
  listTasks,
  createTask,
  getTask,
  writeHandler('put'),
  writeHandler('patch'),
  deleteTask,
  userOptions,
];
