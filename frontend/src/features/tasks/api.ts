import {
  keepPreviousData,
  useInfiniteQuery,
  useMutation,
  useQuery,
  useQueryClient,
} from '@tanstack/react-query';
import { toast } from 'sonner';
import { api } from '@/lib/api-client';
import type { Task, TaskCategory, TaskPriority, TaskStatus } from '@/lib/types';
import {
  applyOptimisticStatus,
  findCachedTask,
  restoreSnapshots,
  taskKeys,
  type TaskListResult,
  type TaskListSnapshot,
} from './cache';
import { BOARD_PAGE_SIZE, STATUS_LABELS } from './constants';
import type { TaskFilters } from './filters';

export type TaskScope = 'mine' | 'all';

/** Body of POST/PUT/PATCH /tasks. Every field is optional here, the server decides what is required. */
export interface TaskPayload {
  title?: string;
  description?: string | null;
  status?: TaskStatus;
  priority?: TaskPriority;
  category?: TaskCategory | null;
  due_date?: string | null;
  user_id?: number;
}

export interface UserOption {
  id: number;
  name: string;
  email: string;
  is_active: boolean;
}

type Params = Record<string, string | number>;

/** Query-string parameters for GET /tasks. `omitStatus` is used by board columns. */
export function toApiParams(
  filters: TaskFilters,
  scope: TaskScope,
  options: { omitStatus?: boolean } = {},
): Params {
  const params: Params = {};
  if (scope === 'all') params.scope = 'all';
  if (filters.q) params.q = filters.q;
  if (!options.omitStatus && filters.status.length) params.status = filters.status.join(',');
  if (filters.priority.length) params.priority = filters.priority.join(',');
  if (filters.category.length) params.category = filters.category.join(',');
  if (filters.due) params.due = filters.due;
  if (scope === 'all' && filters.ownerId) params.owner_id = filters.ownerId;
  params.sort = filters.sort;
  params.order = filters.order;
  return params;
}

export function useTasks(filters: TaskFilters, scope: TaskScope, enabled = true) {
  const params = { ...toApiParams(filters, scope), page: filters.page, per_page: filters.perPage };
  return useQuery({
    queryKey: taskKeys.list(scope, params),
    enabled,
    queryFn: async ({ signal }) => {
      const { data, meta } = await api.get<Task[], TaskListResult['meta']>('/tasks', { params, signal });
      return { data, meta } satisfies TaskListResult;
    },
    // Keep the previous page on screen (dimmed) while a filter change refetches: no layout shift.
    placeholderData: keepPreviousData,
  });
}

/** One board column: its own paginated query, loaded 20 at a time with "Show more". */
export function useBoardColumn(status: TaskStatus, filters: TaskFilters, scope: TaskScope, enabled = true) {
  const params = toApiParams(filters, scope, { omitStatus: true });
  return useInfiniteQuery({
    queryKey: taskKeys.board(scope, status, params),
    enabled,
    initialPageParam: 1,
    queryFn: async ({ pageParam, signal }) => {
      const { data, meta } = await api.get<Task[], TaskListResult['meta']>('/tasks', {
        params: { ...params, status, page: pageParam, per_page: BOARD_PAGE_SIZE },
        signal,
      });
      return { data, meta } satisfies TaskListResult;
    },
    getNextPageParam: (last) => (last.meta.page < last.meta.total_pages ? last.meta.page + 1 : undefined),
    placeholderData: keepPreviousData,
  });
}

export function useTask(id: number | null) {
  const queryClient = useQueryClient();
  return useQuery({
    queryKey: taskKeys.detail(id ?? 0),
    enabled: id !== null,
    queryFn: async ({ signal }) => (await api.get<Task>(`/tasks/${id}`, { signal })).data,
    // Seed from any list already on screen so editing opens without a skeleton.
    initialData: () => (id === null ? undefined : findCachedTask(queryClient, id)),
    initialDataUpdatedAt: 0,
  });
}

/**
 * Cache key of the owner picker. It must differ from the admin feature's `adminKeys.options(q)`: both call
 * GET /admin/users/options but map the response to different shapes (`{ users }` here, `{ items }` there), so a
 * shared key made whichever screen opened second read the other's cached shape and crash (for example the tasks
 * screen followed by the audit log within the stale window). It stays under ['admin', 'users'] so user changes
 * still invalidate it.
 */
export const ownerOptionsKey = (q: string) => ['admin', 'users', 'owner-options', q] as const;

/** Admin-only list of users for the owner filter and "Assign to". */
export function useOwnerOptions(enabled: boolean, q = '') {
  return useQuery({
    queryKey: ownerOptionsKey(q),
    enabled,
    staleTime: 60_000,
    queryFn: async ({ signal }) => {
      const { data, meta } = await api.get<UserOption[], { total: number; limit: number }>(
        '/admin/users/options',
        { params: q ? { q } : {}, signal },
      );
      return { users: data, total: meta.total };
    },
  });
}

/** Task writes change counts on the admin user list too (ux contract), so both are invalidated. */
function useInvalidateTasks() {
  const queryClient = useQueryClient();
  return () =>
    Promise.all([
      queryClient.invalidateQueries({ queryKey: taskKeys.all }),
      queryClient.invalidateQueries({ queryKey: ['admin', 'users'] }),
    ]);
}

export function useCreateTask() {
  const invalidate = useInvalidateTasks();
  return useMutation({
    mutationFn: async (payload: TaskPayload) => (await api.post<Task>('/tasks', payload)).data,
    onSettled: invalidate,
  });
}

/** PATCH: only the fields that changed. */
export function useUpdateTask() {
  const invalidate = useInvalidateTasks();
  return useMutation({
    mutationFn: async ({ id, patch }: { id: number; patch: TaskPayload }) =>
      (await api.patch<Task>(`/tasks/${id}`, patch)).data,
    onSettled: invalidate,
  });
}

/** PUT: full replacement of the editable fields (omitted optional fields are cleared). */
export function useReplaceTask() {
  const invalidate = useInvalidateTasks();
  return useMutation({
    mutationFn: async ({ id, body }: { id: number; body: TaskPayload }) =>
      (await api.put<Task>(`/tasks/${id}`, body)).data,
    onSettled: invalidate,
  });
}

export function useDeleteTask() {
  const queryClient = useQueryClient();
  const invalidate = useInvalidateTasks();
  return useMutation({
    mutationFn: async (id: number) => {
      await api.delete(`/tasks/${id}`);
      return id;
    },
    onSuccess: (id) => {
      queryClient.removeQueries({ queryKey: taskKeys.detail(id) });
    },
    onSettled: invalidate,
  });
}

interface StatusContext {
  snapshots: TaskListSnapshot;
}

/**
 * Quick status change (menu, drag and drop, "Move to"). Optimistic: every cached list, column and
 * detail updates at once; on failure the snapshots are restored and a toast says so (ux-spec 9).
 */
export function useUpdateTaskStatus() {
  const queryClient = useQueryClient();
  const invalidate = useInvalidateTasks();
  return useMutation<Task, Error, { task: Task; status: TaskStatus }, StatusContext>({
    mutationFn: async ({ task, status }) => (await api.patch<Task>(`/tasks/${task.id}`, { status })).data,
    onMutate: async ({ task, status }) => {
      await queryClient.cancelQueries({ queryKey: taskKeys.all });
      return { snapshots: applyOptimisticStatus(queryClient, task, status) };
    },
    onError: (_error, _vars, context) => {
      if (context) restoreSnapshots(queryClient, context.snapshots);
      toast.error("Couldn't save that change. We restored the previous version.");
    },
    onSettled: invalidate,
  });
}

/** Status change with the "Moved to Done. Undo" toast. Returns a stable-enough callback for handlers. */
export function useStatusChange() {
  const { mutate } = useUpdateTaskStatus();
  return function changeStatus(task: Task, status: TaskStatus): void {
    if (task.status === status) return;
    const previous = task.status;
    mutate(
      { task, status },
      {
        onSuccess: (updated) => {
          toast.success(`Moved to ${STATUS_LABELS[status]}`, {
            action: {
              label: 'Undo',
              onClick: () => mutate({ task: updated, status: previous }),
            },
          });
        },
      },
    );
  };
}
