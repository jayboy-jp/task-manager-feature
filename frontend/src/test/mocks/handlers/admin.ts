import { http } from 'msw';
import type { components } from '@/lib/api-types';
import type { Task } from '@/lib/types';
import {
  addAudit,
  currentUser,
  db,
  envelope,
  paginate,
  problem,
  toPublicUser,
  type AuditLog,
  type MockUser,
} from '../db';

type AdminUser = components['schemas']['AdminUser'];

type Counts = AdminUser['task_counts'];

function taskCounts(tasks: Task[], userId: number): Counts {
  const own = tasks.filter((t) => t.user_id === userId);
  const count = (status: Task['status']) => own.filter((t) => t.status === status).length;
  return { todo: count('todo'), 'in-progress': count('in-progress'), done: count('done'), total: own.length };
}

const adminView = (user: MockUser): AdminUser => ({
  ...toPublicUser(user),
  task_counts: taskCounts(db.tasks, user.id),
});

/** Resolves the caller, or the 401/403 response the real API would send. */
function requireAdmin(request: Request): { admin: MockUser } | { failure: Response } {
  const user = currentUser(request);
  if (!user) return { failure: problem(401, 'token_missing', 'Authentication required.') };
  if (user.role !== 'admin')
    return { failure: problem(403, 'forbidden', 'Administrator access is required.') };
  return { admin: user };
}

const numberParam = (url: URL, name: string, fallback: number): number => {
  const value = Number(url.searchParams.get(name));
  return Number.isInteger(value) && value >= 1 ? value : fallback;
};

const matches = (user: MockUser, q: string) =>
  user.name.toLowerCase().includes(q) || user.email.toLowerCase().includes(q);

export const adminHandlers = [
  http.get('/api/admin/users', ({ request }) => {
    const auth = requireAdmin(request);
    if ('failure' in auth) return auth.failure;
    const url = new URL(request.url);
    const q = (url.searchParams.get('q') ?? '').trim().toLowerCase();
    const role = url.searchParams.get('role');
    const active = url.searchParams.get('is_active');
    const sort = (url.searchParams.get('sort') ?? 'created_at') as
      'created_at' | 'name' | 'email' | 'last_login_at' | 'role';
    const direction = url.searchParams.get('order') === 'asc' ? 1 : -1;

    const rows = db.users
      .filter((u) => (q ? matches(u, q) : true))
      .filter((u) => (role ? u.role === role : true))
      .filter((u) => (active === null ? true : u.is_active === (active === 'true')))
      .sort((a, b) => {
        // A user who never signed in sorts as the oldest; ties fall back to id in the same direction.
        const key = (u: MockUser) => String(u[sort] ?? '');
        return (key(a).localeCompare(key(b)) || a.id - b.id) * direction;
      });

    const { data, meta } = paginate(rows, numberParam(url, 'page', 1), numberParam(url, 'per_page', 20));
    return envelope(data.map(adminView), meta);
  }),

  http.get('/api/admin/users/options', ({ request }) => {
    const auth = requireAdmin(request);
    if ('failure' in auth) return auth.failure;
    const url = new URL(request.url);
    const q = (url.searchParams.get('q') ?? '').trim().toLowerCase();
    const limit = Math.min(200, numberParam(url, 'limit', 100));
    const rows = db.users
      .filter((u) => (q ? matches(u, q) : true))
      .sort((a, b) => a.name.localeCompare(b.name));
    return envelope(
      rows.slice(0, limit).map(({ id, name, email, is_active }) => ({ id, name, email, is_active })),
      { total: rows.length, limit },
    );
  }),

  http.get('/api/admin/users/:id', ({ request, params }) => {
    const auth = requireAdmin(request);
    if ('failure' in auth) return auth.failure;
    const user = db.users.find((u) => u.id === Number(params.id));
    return user ? envelope(adminView(user)) : problem(404, 'not_found', 'User not found.');
  }),

  http.patch('/api/admin/users/:id', async ({ request, params }) => {
    const auth = requireAdmin(request);
    if ('failure' in auth) return auth.failure;
    const { admin } = auth;
    const target = db.users.find((u) => u.id === Number(params.id));
    if (!target) return problem(404, 'not_found', 'User not found.');

    const body = (await request.json()) as { role?: string; is_active?: boolean; name?: string };
    if (body.role === undefined && body.is_active === undefined && body.name === undefined) {
      return problem(422, 'validation_failed', 'Nothing to change.', { body: ['Send at least one field.'] });
    }
    if (body.role !== undefined && body.role !== 'admin' && body.role !== 'user') {
      return problem(422, 'validation_failed', 'The request could not be processed.', {
        role: ['Must be admin or user.'],
      });
    }
    const roleChange = body.role !== undefined && body.role !== target.role;
    const deactivation = body.is_active === false && target.is_active;

    // The two safeguards, exactly as documented for PATCH /admin/users/{id}.
    if (target.id === admin.id && (roleChange || body.is_active === false)) {
      return problem(409, 'cannot_modify_self', 'You cannot change your own role or deactivate yourself.');
    }
    const activeAdmins = db.users.filter((u) => u.role === 'admin' && u.is_active).length;
    const losesAdmin =
      target.role === 'admin' && target.is_active && ((roleChange && body.role === 'user') || deactivation);
    if (losesAdmin && activeAdmins <= 1) {
      return problem(
        409,
        'last_admin_protected',
        'The last active administrator cannot be demoted or deactivated.',
      );
    }

    const entry = (
      action: AuditLog['action'],
      before: Record<string, unknown>,
      after: Record<string, unknown>,
    ) => addAudit({ action, entity_type: 'user', entity_id: target.id, before, after }, admin);

    if (roleChange) {
      const before = { role: target.role };
      target.role = body.role as MockUser['role'];
      entry('user.role_changed', before, { role: target.role });
    }
    if (body.is_active !== undefined && body.is_active !== target.is_active) {
      target.is_active = body.is_active;
      entry(
        body.is_active ? 'user.reactivated' : 'user.deactivated',
        { is_active: !body.is_active },
        { is_active: body.is_active },
      );
    }
    if (body.name !== undefined && body.name.trim() !== target.name) {
      const before = { name: target.name };
      target.name = body.name.trim();
      entry('user.renamed', before, { name: target.name });
    }
    return envelope(adminView(target));
  }),

  http.get('/api/admin/audit-logs', ({ request }) => {
    const auth = requireAdmin(request);
    if ('failure' in auth) return auth.failure;
    const url = new URL(request.url);
    const actor = Number(url.searchParams.get('actor_id')) || null;
    const action = url.searchParams.get('action');
    const entityType = url.searchParams.get('entity_type');
    const from = url.searchParams.get('from');
    const to = url.searchParams.get('to');
    // A bare date means the whole UTC day; `to` is inclusive.
    const fromTime = from ? Date.parse(from.length <= 10 ? `${from}T00:00:00Z` : from) : null;
    const toTime = to
      ? to.length <= 10
        ? Date.parse(`${to}T00:00:00Z`) + 86_400_000 - 1
        : Date.parse(to)
      : null;

    const rows = db.auditLogs
      .filter((e) => (actor === null ? true : e.actor?.id === actor))
      .filter((e) => (action ? e.action === action : true))
      .filter((e) => (entityType ? e.entity_type === entityType : true))
      .filter((e) => (fromTime === null ? true : Date.parse(e.created_at) >= fromTime))
      .filter((e) => (toTime === null ? true : Date.parse(e.created_at) <= toTime))
      .sort((a, b) => b.id - a.id);

    const { data, meta } = paginate(rows, numberParam(url, 'page', 1), numberParam(url, 'per_page', 20));
    return envelope(data, meta);
  }),
];
