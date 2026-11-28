import { useQueryClient } from '@tanstack/react-query';
import { useCallback, useState } from 'react';
import { toast } from 'sonner';
import { ApiError } from '@/lib/api-client';
import { errorMessage } from '@/lib/errors';
import { useUpdateAdminUser, type AdminUser, type UpdateUserInput, type UserRole } from './api';
import { describeChange, LAST_ADMIN_PROTECTED, SELF_PROTECTED, type UserChange } from './lib/users';

/** Maps the two safeguards the API enforces (409) onto the copy the UI uses for its disabled controls. */
function failureMessage(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.code === 'cannot_modify_self') return SELF_PROTECTED;
    if (error.code === 'last_admin_protected') return LAST_ADMIN_PROTECTED;
    if (error.status === 404) return 'This user no longer exists.';
  }
  return errorMessage(error);
}

/**
 * Role and active changes are rare and important, so they are never optimistic: a dangerous change waits for a
 * confirmation, the row shows a spinner while the request runs, and the list is refetched afterwards whatever happened
 * (the controls are driven by server data, so a rejected change simply snaps back).
 */
export function useUserChanges() {
  const queryClient = useQueryClient();
  const mutation = useUpdateAdminUser();
  const [pending, setPending] = useState<UserChange | null>(null);
  const [errors, setErrors] = useState<Record<number, string>>({});
  const [busyId, setBusyId] = useState<number | null>(null);

  const apply = useCallback(
    async (user: AdminUser, changes: UpdateUserInput, success: string) => {
      setBusyId(user.id);
      setErrors(({ [user.id]: _cleared, ...rest }) => rest);
      try {
        await mutation.mutateAsync({ id: user.id, changes });
        toast.success(success);
      } catch (error) {
        const message = failureMessage(error);
        setErrors((current) => ({ ...current, [user.id]: message }));
        toast.error(message, { duration: 8000 });
        await queryClient.invalidateQueries({ queryKey: ['admin', 'users'] });
      } finally {
        setBusyId(null);
      }
    },
    [mutation, queryClient],
  );

  const requestRole = useCallback((user: AdminUser, role: UserRole) => {
    if (role !== user.role) setPending({ kind: 'role', user, role });
  }, []);

  const requestActive = useCallback(
    (user: AdminUser, active: boolean) => {
      if (active) {
        // Reactivating restores access, nothing to warn about.
        void apply(user, { is_active: true }, `${user.name} was reactivated`);
      } else {
        setPending({ kind: 'deactivate', user });
      }
    },
    [apply],
  );

  const confirm = useCallback(() => {
    if (!pending) return;
    const change = pending;
    setPending(null);
    const { success } = describeChange(change);
    void apply(change.user, change.kind === 'role' ? { role: change.role } : { is_active: false }, success);
  }, [pending, apply]);

  return { pending, busyId, errors, requestRole, requestActive, confirm, cancel: () => setPending(null) };
}
