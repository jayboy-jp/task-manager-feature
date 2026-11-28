import { api } from '@/lib/api-client';
import type { AuthSession, User } from '@/lib/types';

/** Plain calls for the screens that need no cache: forgot and reset password, profile name, password change. */
export const requestPasswordReset = (email: string) => api.post('/auth/forgot-password', { email });

export const resetPassword = (token: string, newPassword: string) =>
  api.post('/auth/reset-password', { token, new_password: newPassword });

export async function updateProfileName(name: string): Promise<User> {
  return (await api.patch<User>('/auth/me', { name })).data;
}

/** Revokes every other session and returns a fresh one for this device (the caller adopts it). */
export async function changePassword(currentPassword: string, newPassword: string): Promise<AuthSession> {
  return (
    await api.put<AuthSession>('/auth/password', {
      current_password: currentPassword,
      new_password: newPassword,
    })
  ).data;
}
