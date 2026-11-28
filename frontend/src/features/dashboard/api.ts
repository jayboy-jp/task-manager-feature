import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { api } from '@/lib/api-client';
import type { components } from '@/lib/api-types';
import type { Task } from '@/lib/types';
import { addDays, toLocalIsoDate } from './lib/dates';

export type TaskStats = components['schemas']['TaskStats'];
export type DashboardScope = 'mine' | 'all';

/** How many rows the two task lists on the dashboard show. */
export const LIST_SIZE = 5;

/**
 * Every key starts with 'tasks', so the task mutations (which invalidate ['tasks']) refresh the dashboard too.
 * `scope` is part of the key: switching Mine / Everyone never shows the other slice's numbers.
 */
export const dashboardKeys = {
  stats: (scope: DashboardScope) => ['tasks', 'stats', scope] as const,
  dueSoon: (scope: DashboardScope) => ['tasks', 'dashboard', 'due-soon', scope] as const,
  recent: (scope: DashboardScope) => ['tasks', 'dashboard', 'recent', scope] as const,
};

export function useTaskStats(scope: DashboardScope) {
  return useQuery({
    queryKey: dashboardKeys.stats(scope),
    queryFn: async ({ signal }) =>
      (await api.get<TaskStats>('/tasks/stats', { params: { scope }, signal })).data,
    placeholderData: keepPreviousData,
  });
}

/**
 * Open tasks due within the next 7 days, overdue first. The API has no "overdue or this week" filter, so we ask
 * for open tasks ordered by due date (tasks without a date sort last) and keep the ones inside the window.
 */
export function useDueSoonTasks(scope: DashboardScope) {
  return useQuery({
    queryKey: dashboardKeys.dueSoon(scope),
    queryFn: async ({ signal }) => {
      const { data } = await api.get<Task[]>('/tasks', {
        params: { scope, status: 'todo,in-progress', sort: 'due_date', order: 'asc', per_page: 25 },
        signal,
      });
      const horizon = addDays(toLocalIsoDate(new Date()), 6);
      return data.filter((task) => task.due_date !== null && task.due_date <= horizon).slice(0, LIST_SIZE);
    },
    placeholderData: keepPreviousData,
  });
}

export function useRecentTasks(scope: DashboardScope) {
  return useQuery({
    queryKey: dashboardKeys.recent(scope),
    queryFn: async ({ signal }) =>
      (
        await api.get<Task[]>('/tasks', {
          params: { scope, sort: 'updated_at', order: 'desc', per_page: LIST_SIZE },
          signal,
        })
      ).data,
    placeholderData: keepPreviousData,
  });
}
