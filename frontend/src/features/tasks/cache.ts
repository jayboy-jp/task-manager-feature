import type { InfiniteData, QueryClient, QueryKey } from '@tanstack/react-query';
import type { Task, TaskStatus } from '@/lib/types';

/** What GET /tasks returns once the api client has unwrapped the envelope. */
export interface TaskListMeta {
  page: number;
  per_page: number;
  total: number;
  total_pages: number;
  status_counts: Record<TaskStatus, number>;
}

export interface TaskListResult {
  data: Task[];
  meta: TaskListMeta;
}

export type TaskListSnapshot = [QueryKey, unknown][];

/**
 * Query keys, always starting with the domain (frontend contract):
 *   ['tasks','list',scope,params]            one page for the table
 *   ['tasks','board',scope,status,params]    infinite column for the board
 *   ['tasks','detail',id]                    one task for the drawer
 * `params` never contains `status` for board columns: the column is the status.
 */
export const taskKeys = {
  all: ['tasks'] as const,
  list: (scope: string, params: object) => ['tasks', 'list', scope, params] as const,
  board: (scope: string, status: TaskStatus, params: object) =>
    ['tasks', 'board', scope, status, params] as const,
  detail: (id: number) => ['tasks', 'detail', id] as const,
};

function isListResult(value: unknown): value is TaskListResult {
  return typeof value === 'object' && value !== null && 'data' in value && 'meta' in value;
}

function isInfinite(value: unknown): value is InfiniteData<TaskListResult> {
  return typeof value === 'object' && value !== null && 'pages' in value;
}

function bump(counts: Record<TaskStatus, number>, from: TaskStatus, to: TaskStatus) {
  return { ...counts, [from]: Math.max(0, counts[from] - 1), [to]: counts[to] + 1 };
}

/**
 * Applies a status change to every cached task query so the UI reacts instantly:
 * table rows and the detail change in place, tab counts are adjusted, and a board card
 * leaves its old column and appears at the top of the new one.
 * Returns the snapshots needed to roll back.
 */
export function applyOptimisticStatus(
  queryClient: QueryClient,
  task: Task,
  status: TaskStatus,
): TaskListSnapshot {
  const snapshots = queryClient.getQueriesData({ queryKey: taskKeys.all });
  const moved: Task = {
    ...task,
    status,
    completed_at: status === 'done' ? (task.completed_at ?? new Date().toISOString()) : null,
    is_overdue: status === 'done' ? false : task.is_overdue,
  };

  for (const [key, value] of snapshots) {
    const kind = key[1];
    if (kind === 'detail' && key[2] === task.id) {
      queryClient.setQueryData(key, { ...(value as Task), ...moved });
    } else if (kind === 'list' && isListResult(value)) {
      const had = value.data.some((t) => t.id === task.id);
      queryClient.setQueryData<TaskListResult>(key, {
        data: value.data.map((t) => (t.id === task.id ? moved : t)),
        meta: had
          ? { ...value.meta, status_counts: bump(value.meta.status_counts, task.status, status) }
          : value.meta,
      });
    } else if (kind === 'board' && isInfinite(value)) {
      const column = key[3] as TaskStatus;
      const present = value.pages.some((page) => page.data.some((t) => t.id === task.id));
      if (column === status && !present) {
        queryClient.setQueryData<InfiniteData<TaskListResult>>(key, {
          ...value,
          pages: value.pages.map((page, index) =>
            index === 0
              ? { data: [moved, ...page.data], meta: { ...page.meta, total: page.meta.total + 1 } }
              : page,
          ),
        });
      } else if (column !== status && present) {
        queryClient.setQueryData<InfiniteData<TaskListResult>>(key, {
          ...value,
          pages: value.pages.map((page) => ({
            data: page.data.filter((t) => t.id !== task.id),
            meta: { ...page.meta, total: Math.max(0, page.meta.total - 1) },
          })),
        });
      }
    }
  }
  return snapshots;
}

export function restoreSnapshots(queryClient: QueryClient, snapshots: TaskListSnapshot): void {
  for (const [key, value] of snapshots) queryClient.setQueryData(key, value);
}

/** Finds a task in any cached list or board query: used to seed the drawer without a spinner. */
export function findCachedTask(queryClient: QueryClient, id: number): Task | undefined {
  for (const [, value] of queryClient.getQueriesData({ queryKey: taskKeys.all })) {
    if (isListResult(value)) {
      const hit = value.data.find((t) => t.id === id);
      if (hit) return hit;
    } else if (isInfinite(value)) {
      for (const page of value.pages) {
        const hit = page.data.find((t) => t.id === id);
        if (hit) return hit;
      }
    }
  }
  return undefined;
}
