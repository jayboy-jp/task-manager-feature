import type { DashboardScope } from '../api';

/** Admins viewing "Everyone" land in the admin task list, which shows everyone's tasks; everybody else in their own. */
export const tasksBase = (scope: DashboardScope): string => (scope === 'all' ? '/admin/tasks' : '/tasks');

/** A deep link into the filtered task list (the query uses the same keys as the tasks page URL state). */
export function tasksHref(scope: DashboardScope, query: Record<string, string> = {}): string {
  const search = new URLSearchParams(query).toString();
  return search ? `${tasksBase(scope)}?${search}` : tasksBase(scope);
}

export const taskHref = (scope: DashboardScope, id: number): string => `${tasksBase(scope)}/${id}`;
