import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { toast } from 'sonner';
import { RoleBadge } from '@/components/shared/RoleBadge';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Form, FormControl, FormField, FormItem, FormLabel, FormMessage } from '@/components/ui/form';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { updateProfileName } from '@/features/auth/api';
import { profileSchema, type ProfileValues } from '@/features/auth/schemas';
import { useFormFailure } from '@/features/auth/use-form-failure';
import { useAuth } from '@/lib/auth-context';
import type { User } from '@/lib/types';
import { SettingsCard } from './SettingsCard';

const FIELD_MAP = { name: 'name' } as const;

/** Name is the only editable field (PATCH /auth/me); e-mail and role are shown read-only. */
export function AccountCard({ user }: { user: User }) {
  const { setUser } = useAuth();
  const [saving, setSaving] = useState(false);
  const form = useForm<ProfileValues>({
    resolver: zodResolver(profileSchema),
    mode: 'onBlur',
    defaultValues: { name: user.name },
  });
  const { message, handle, clear } = useFormFailure(form, FIELD_MAP);

  const onSubmit = form.handleSubmit(async ({ name }) => {
    clear();
    setSaving(true);
    try {
      const updated = await updateProfileName(name);
      setUser(updated);
      form.reset({ name: updated.name });
      toast.success('Profile updated');
    } catch (error) {
      handle(error);
    } finally {
      setSaving(false);
    }
  });

  return (
    <SettingsCard title="Account" description="How you appear to other people in TaskFlow.">
      {message && (
        <Alert tone="danger" className="mb-4">
          {message}
        </Alert>
      )}
      <Form {...form}>
        <form onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
          <FormField
            control={form.control}
            name="name"
            render={({ field }) => (
              <FormItem>
                <FormLabel>Name</FormLabel>
                <FormControl>
                  <Input autoComplete="name" {...field} />
                </FormControl>
                <FormMessage />
              </FormItem>
            )}
          />
          <div className="flex flex-col gap-1.5">
            <Label htmlFor="profile-email">Email</Label>
            <Input id="profile-email" value={user.email} readOnly aria-describedby="profile-email-hint" />
            <p id="profile-email-hint" className="text-xs text-muted-foreground">
              Your email is your sign-in name and cannot be changed here.
            </p>
          </div>
          <div className="flex items-center gap-2 text-sm">
            <span className="text-muted-foreground">Role</span>
            <RoleBadge role={user.role} />
          </div>
          <div>
            <Button type="submit" loading={saving} disabled={!form.formState.isDirty}>
              Save changes
            </Button>
          </div>
        </form>
      </Form>
    </SettingsCard>
  );
}
