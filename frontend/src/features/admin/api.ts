import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { api } from '@/lib/api-client';
import type { components } from '@/lib/api-types';

export type AdminUser = components['schemas']['AdminUser'];
export type AuditLog = components['schemas']['AuditLog'];
export type AuditAction = components['schemas']['AuditAction'];
export type AuditEntityType = components['schemas']['AuditEntityType'];
export type UserOption = components['schemas']['UserOption'];
export type PageMeta = components['schemas']['PaginationMeta'];
export type UserRole = components['schemas']['UserRole'];
export type UpdateUserInput = components['schemas']['UpdateUserRequest'];

export type UserSort = 'created_at' | 'name' | 'email' | 'last_login_at' | 'role';
export type SortOrder = 'asc' | 'desc';

export interface AdminUserFilters {
  q?: string;
  role?: UserRole;
  is_active?: boolean;
  sort?: UserSort;
  order?: SortOrder;
  page?: number;
  per_page?: number;
}

export interface AuditLogFilters {
  actor_id?: number;
  action?: AuditAction;
  entity_type?: AuditEntityType;
  /** `YYYY-MM-DD`, inclusive. */
  from?: string;
  /** `YYYY-MM-DD`, inclusive (the whole day). */
  to?: string;
  page?: number;
  per_page?: number;
}

/** Drops undefined and empty values so they never reach the query string. */
function clean<T extends object>(filters: T): Record<string, string | number | boolean> {
  return Object.fromEntries(
    Object.entries(filters).filter(([, value]) => value !== undefined && value !== ''),
  ) as Record<string, string | number | boolean>;
}

export const adminKeys = {
  users: (filters: AdminUserFilters) => ['admin', 'users', 'list', filters] as const,
  options: (q: string) => ['admin', 'users', 'options', q] as const,
  auditLogs: (filters: AuditLogFilters) => ['admin', 'audit-logs', filters] as const,
};

export function useAdminUsers(filters: AdminUserFilters) {
  return useQuery({
    queryKey: adminKeys.users(filters),
    queryFn: async ({ signal }) => {
      const { data, meta } = await api.get<AdminUser[], PageMeta>('/admin/users', {
        params: clean(filters),
        signal,
      });
      return { items: data, meta };
    },
    placeholderData: keepPreviousData,
  });
}

/** Lightweight user list for selects (`GET /admin/users/options`). Includes deactivated users. */
export function useUserOptions(q = '') {
  return useQuery({
    queryKey: adminKeys.options(q),
    queryFn: async ({ signal }) => {
      const { data, meta } = await api.get<UserOption[], { total: number; limit: number }>(
        '/admin/users/options',
        {
          params: clean({ q, limit: 100 }),
          signal,
        },
      );
      return { items: data, total: meta.total };
    },
    staleTime: 60_000,
  });
}

export function useAuditLogs(filters: AuditLogFilters) {
  return useQuery({
    queryKey: adminKeys.auditLogs(filters),
    queryFn: async ({ signal }) => {
      const { data, meta } = await api.get<AuditLog[], PageMeta>('/admin/audit-logs', {
        params: clean(filters),
        signal,
      });
      return { items: data, meta };
    },
    placeholderData: keepPreviousData,
  });
}

/**
 * PATCH /admin/users/:id. Deliberately not optimistic (role and active changes are rare and important): the caller
 * shows a spinner and the list is refetched on success. The audit log changes too, so its pages go stale.
 */
export function useUpdateAdminUser() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async ({ id, changes }: { id: number; changes: UpdateUserInput }) =>
      (await api.patch<AdminUser>(`/admin/users/${id}`, changes)).data,
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: ['admin', 'users'] }),
        queryClient.invalidateQueries({ queryKey: ['admin', 'audit-logs'] }),
      ]);
    },
  });
}
