import type { AuthUser } from './middleware/auth.js';
import type { TaskRow } from './repository/taskRepository.js';

/** ISO-8601 UTC without milliseconds, e.g. 2026-11-27T10:00:00Z, the format of the PHP API. */
function iso(at: Date): string {
  return at.toISOString().replace(/\.\d{3}Z$/, 'Z');
}

/** Turns a row into the `Task` schema of docs/openapi.yaml. */
export function presentTask(row: TaskRow, viewer: AuthUser, today: string): Record<string, unknown> {
  return {
    id: row.id,
    title: row.title,
    description: row.description,
    status: row.status,
    priority: row.priority,
    category: row.category,
    due_date: row.due_date,
    // Both sides are 'YYYY-MM-DD', so a string comparison is a calendar comparison.
    is_overdue: row.status !== 'done' && row.due_date !== null && row.due_date < today,
    completed_at: row.completed_at === null ? null : iso(row.completed_at),
    created_at: iso(row.created_at),
    updated_at: iso(row.updated_at),
    user_id: row.user_id,
    // Only administrators see other people's e-mail addresses.
    owner: { id: row.user_id, name: row.owner_name, ...(viewer.role === 'admin' && { email: row.owner_email }) },
  };
}
