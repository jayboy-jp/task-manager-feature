import { HttpResponse } from 'msw';
import type { components } from '@/lib/api-types';
import type { PaginationMeta, Task, User } from '@/lib/types';

export type AuditLog = components['schemas']['AuditLog'];
/** A user row with its (plain, throwaway) password. Never reaches a response. */
export type MockUser = User & { password: string };

/** The shared in-memory "database" behind every MSW handler (browser mock mode and tests alike). */
export const db = {
  users: [] as MockUser[],
  tasks: [] as Task[],
  auditLogs: [] as AuditLog[],
  /** Reset tokens issued by /auth/forgot-password, for tests. */
  resetTokens: new Map<string, number>(),
};

let counters: Record<string, number> = {};

export function nextId(kind: 'user' | 'task' | 'audit' = 'task'): number {
  counters[kind] = (counters[kind] ?? 0) + 1;
  return counters[kind];
}

export function resetDb(): void {
  db.users = [];
  db.tasks = [];
  db.auditLogs = [];
  db.resetTokens.clear();
  counters = {};
}

/**
 * While seeding, every default timestamp derives from ONE instant. Separate Date.now() calls put a stray millisecond
 * between tasks, which silently reorders "most recently updated" lists (a dashboard test once failed on CI that way).
 */
let seedClock: number | null = null;
const nowMs = () => seedClock ?? Date.now();
const iso = (daysAgo: number) => new Date(nowMs() - daysAgo * 86_400_000).toISOString();
const day = (offset: number) => {
  const d = new Date();
  d.setDate(d.getDate() + offset);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

export function addUser(input: Partial<MockUser> & Pick<MockUser, 'name' | 'email'>): MockUser {
  const user: MockUser = {
    id: nextId('user'),
    role: 'user',
    is_active: true,
    created_at: iso(30),
    last_login_at: null,
    password: 'Passw0rd!23',
    ...input,
  };
  db.users.push(user);
  return user;
}

export function addTask(input: Partial<Task> & Pick<Task, 'title' | 'user_id'>): Task {
  const owner = db.users.find((u) => u.id === input.user_id);
  const task: Task = {
    id: nextId('task'),
    description: null,
    status: 'todo',
    priority: 'medium',
    category: null,
    due_date: null,
    is_overdue: false,
    completed_at: null,
    created_at: iso(5),
    updated_at: iso(1),
    owner: { id: input.user_id, name: owner?.name ?? 'Unknown', email: owner?.email },
    ...input,
  };
  task.is_overdue = task.status !== 'done' && task.due_date !== null && task.due_date < day(0);
  db.tasks.push(task);
  return task;
}

/** Appends an audit entry (newest has the highest id). Admin mutations in the handlers call this, as the real API does. */
export function addAudit(
  input: Pick<AuditLog, 'action' | 'entity_type' | 'entity_id'> & Partial<AuditLog>,
  actor: Pick<User, 'id' | 'name' | 'email'> | null,
): AuditLog {
  const entry: AuditLog = {
    id: nextId('audit'),
    actor: actor && { id: actor.id, name: actor.name, email: actor.email },
    before: null,
    after: null,
    metadata: null,
    ip: '127.0.0.1',
    user_agent: 'Mozilla/5.0 (mock)',
    request_id: `req_mock_audit_${db.auditLogs.length + 1}`,
    created_at: new Date(nowMs()).toISOString(),
    ...input,
  };
  db.auditLogs.push(entry);
  return entry;
}

/** Mirrors the documented demo data (docs/architecture.md section on seeding): 3 demo logins plus a few tasks. */
export function seedDemo(): void {
  seedClock = Date.now();
  try {
    seedDemoRows();
  } finally {
    seedClock = null;
  }
}

function seedDemoRows(): void {
  resetDb();
  const admin = addUser({
    name: 'Admin User',
    email: 'admin@example.com',
    role: 'admin',
    password: 'Admin@12345',
  });
  const user = addUser({ name: 'Demo User', email: 'user@example.com', password: 'User@12345' });
  const jane = addUser({ name: 'Jane Doe', email: 'jane@example.com', password: 'Jane@12345' });
  addTask({
    title: 'Prepare quarterly report',
    user_id: user.id,
    priority: 'high',
    category: 'work',
    due_date: day(2),
  });
  addTask({ title: 'Book dentist appointment', user_id: user.id, category: 'health', due_date: day(-1) });
  addTask({
    title: 'Renew passport',
    user_id: user.id,
    status: 'in-progress',
    priority: 'urgent',
    category: 'personal',
  });
  addTask({
    title: 'Buy groceries',
    user_id: user.id,
    status: 'done',
    priority: 'low',
    category: 'home',
    completed_at: iso(1),
  });
  addTask({
    title: 'Review pull requests',
    user_id: jane.id,
    priority: 'medium',
    category: 'work',
    due_date: day(0),
  });
  addTask({ title: 'Audit access rights', user_id: admin.id, priority: 'high', category: 'work' });

  // A little history so the audit-log screen is not empty in mock mode.
  const at = (hoursAgo: number) => new Date(nowMs() - hoursAgo * 3_600_000).toISOString();
  addAudit(
    {
      action: 'user.role_changed',
      entity_type: 'user',
      entity_id: jane.id,
      before: { role: 'user' },
      after: { role: 'admin' },
      created_at: at(30),
    },
    admin,
  );
  addAudit(
    {
      action: 'task.updated',
      entity_type: 'task',
      entity_id: 2,
      before: { status: 'todo', due_date: '2026-11-01' },
      after: { status: 'in-progress', due_date: '2026-11-05' },
      created_at: at(5),
    },
    admin,
  );
  addAudit(
    {
      action: 'auth.login_lockout',
      entity_type: 'auth',
      entity_id: null,
      metadata: { email: 'user@example.com', attempts: 5, window_seconds: 900 },
      created_at: at(2),
    },
    null,
  );
}

// --- helpers shared by handler modules -----------------------------------------------------------------------

/** Mock bearer tokens are `mock-access-<userId>`. Returns the active user the request is signed in as, or null. */
export function currentUser(request: Request): MockUser | null {
  const match = /^Bearer mock-access-(\d+)$/.exec(request.headers.get('Authorization') ?? '');
  const user = match ? db.users.find((u) => u.id === Number(match[1])) : undefined;
  return user?.is_active ? user : null;
}

export function envelope<T, M = undefined>(data: T, meta?: M, init?: ResponseInit) {
  return HttpResponse.json(meta === undefined ? { data } : { data, meta }, init);
}

/** An RFC-style error response in the API's envelope: `{ error: { code, message, fields?, request_id } }`. */
export function problem(
  status: number,
  code: string,
  message: string,
  fields?: Record<string, string[]>,
  headers?: HeadersInit,
) {
  return HttpResponse.json(
    { error: { code, message, ...(fields ? { fields } : {}), request_id: `req_mock_${nextRequest()}` } },
    { status, headers },
  );
}

let requests = 0;
const nextRequest = () => String(++requests).padStart(6, '0');

export function paginate<T>(items: T[], page: number, perPage: number): { data: T[]; meta: PaginationMeta } {
  const totalPages = Math.max(1, Math.ceil(items.length / perPage));
  return {
    data: items.slice((page - 1) * perPage, page * perPage),
    meta: { page, per_page: perPage, total: items.length, total_pages: totalPages },
  };
}

export function toPublicUser(user: MockUser): User {
  const { password: _password, ...rest } = user;
  return rest;
}
