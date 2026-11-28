import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm, useWatch } from 'react-hook-form';
import { toast } from 'sonner';
import { PasswordInput } from '@/components/shared/PasswordInput';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Form, FormControl, FormField, FormItem, FormLabel, FormMessage } from '@/components/ui/form';
import { changePassword } from '@/features/auth/api';
import { PasswordStrengthMeter } from '@/features/auth/components/PasswordStrengthMeter';
import { RateLimitAlert } from '@/features/auth/components/RateLimitAlert';
import { changePasswordSchema, type ChangePasswordValues } from '@/features/auth/schemas';
import { useFormFailure } from '@/features/auth/use-form-failure';
import { useAuth } from '@/lib/auth-context';
import type { User } from '@/lib/types';
import { SettingsCard } from './SettingsCard';

const FIELD_MAP = { current_password: 'currentPassword', new_password: 'newPassword' } as const;

/**
 * PUT /auth/password revokes every other session and returns a fresh one for this device, which must be adopted
 * (otherwise the old access token is dead and the next request would sign this tab out too).
 */
export function PasswordCard({ user }: { user: User }) {
  const { adoptSession } = useAuth();
  const [saving, setSaving] = useState(false);
  const form = useForm<ChangePasswordValues>({
    resolver: zodResolver(changePasswordSchema),
    mode: 'onBlur',
    defaultValues: { currentPassword: '', newPassword: '' },
  });
  const { message, countdown, handle, clear } = useFormFailure(form, FIELD_MAP);
  const newPassword = useWatch({ control: form.control, name: 'newPassword' });

  const onSubmit = form.handleSubmit(async ({ currentPassword, newPassword: next }) => {
    clear();
    setSaving(true);
    try {
      adoptSession(await changePassword(currentPassword, next));
      form.reset();
      toast.success('Password changed. Other devices were signed out.');
    } catch (error) {
      handle(error);
    } finally {
      setSaving(false);
    }
  });

  return (
    <SettingsCard title="Password" description="Changing it signs out every other device.">
      <div className="mb-4 flex flex-col gap-3 empty:hidden">
        {countdown.active && <RateLimitAlert remaining={countdown.remaining} />}
        {message && <Alert tone="danger">{message}</Alert>}
      </div>
      <Form {...form}>
        <form onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
          {/* A hidden username helps password managers file the new password under the right account. */}
          <input type="text" name="username" autoComplete="username" value={user.email} readOnly hidden />
          <FormField
            control={form.control}
            name="currentPassword"
            render={({ field }) => (
              <FormItem>
                <FormLabel>Current password</FormLabel>
                <FormControl>
                  <PasswordInput autoComplete="current-password" {...field} />
                </FormControl>
                <FormMessage />
              </FormItem>
            )}
          />
          <FormField
            control={form.control}
            name="newPassword"
            render={({ field }) => (
              <FormItem>
                <FormLabel>New password</FormLabel>
                <FormControl>
                  <PasswordInput autoComplete="new-password" {...field} />
                </FormControl>
                <FormMessage />
                <PasswordStrengthMeter
                  password={newPassword}
                  context={{ name: user.name, email: user.email }}
                  className="mt-1"
                />
              </FormItem>
            )}
          />
          <div>
            <Button type="submit" loading={saving} disabled={countdown.active}>
              Change password
            </Button>
          </div>
        </form>
      </Form>
    </SettingsCard>
  );
}
