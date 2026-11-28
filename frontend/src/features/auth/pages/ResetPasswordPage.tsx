import { zodResolver } from '@hookform/resolvers/zod';
import { LinkIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useForm, useWatch } from 'react-hook-form';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { toast } from 'sonner';
import { PasswordInput } from '@/components/shared/PasswordInput';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Form, FormControl, FormField, FormItem, FormLabel, FormMessage } from '@/components/ui/form';
import { useAuth } from '@/lib/auth-context';
import { resetPassword } from '../api';
import { AuthHeading } from '../components/AuthHeading';
import { PasswordStrengthMeter } from '../components/PasswordStrengthMeter';
import { RateLimitAlert } from '../components/RateLimitAlert';
import { RESET_TOKEN_MIN, resetPasswordSchema, type ResetPasswordValues } from '../schemas';
import { useFormFailure } from '../use-form-failure';

const FIELD_MAP = { new_password: 'password' } as const;

export default function ResetPasswordPage() {
  const [params] = useSearchParams();
  const token = params.get('token') ?? '';
  const navigate = useNavigate();
  const { status, logout } = useAuth();
  const [submitting, setSubmitting] = useState(false);
  const [rejected, setRejected] = useState(false);

  const form = useForm<ResetPasswordValues>({
    resolver: zodResolver(resetPasswordSchema),
    // Validated on submit, not on blur: an error that appears when a field loses focus pushes the links below it
    // down between mouse-down and mouse-up, and the click on them is lost.
    mode: 'onSubmit',
    defaultValues: { password: '', confirmPassword: '' },
  });
  const { message, countdown, handle, clear } = useFormFailure(form, FIELD_MAP);
  const { setFocus, control } = form;
  const password = useWatch({ control, name: 'password' });

  const tokenLooksValid = token.length >= RESET_TOKEN_MIN;
  useEffect(() => {
    if (tokenLooksValid) setFocus('password');
  }, [tokenLooksValid, setFocus]);

  const onSubmit = form.handleSubmit(async ({ password: secret }) => {
    clear();
    setSubmitting(true);
    try {
      await resetPassword(token, secret);
      // The API revoked every session of this account; a browser that is still signed in drops its stale one.
      if (status === 'authenticated') await logout();
      toast.success('Password updated. Sign in with your new password.');
      navigate('/login', { replace: true });
    } catch (error) {
      const failure = handle(error);
      if (failure?.status === 400) setRejected(true);
    } finally {
      setSubmitting(false);
    }
  });

  if (!tokenLooksValid || rejected) {
    return (
      <>
        <AuthHeading title="This link can't be used" />
        <div role="alert" className="flex flex-col gap-4 rounded-lg border border-border bg-surface p-5">
          <span className="grid size-10 place-items-center rounded-full bg-danger-soft text-danger-text">
            <LinkIcon className="size-5" aria-hidden="true" />
          </span>
          <p className="text-sm leading-6">This reset link has expired or was already used.</p>
        </div>
        <Button asChild className="mt-5 w-full">
          <Link to="/forgot-password">Request a new link</Link>
        </Button>
        <p className="mt-6 text-center text-sm">
          <Link to="/login" className="font-medium text-primary-text underline underline-offset-2">
            Back to sign in
          </Link>
        </p>
      </>
    );
  }

  return (
    <>
      <AuthHeading
        title="Choose a new password"
        description="You will be signed out everywhere and asked to sign in again."
      />
      <div className="mb-4 flex flex-col gap-3 empty:hidden">
        {countdown.active && <RateLimitAlert remaining={countdown.remaining} />}
        {message && <Alert tone="danger">{message}</Alert>}
      </div>
      <Form {...form}>
        <form onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
          <FormField
            control={form.control}
            name="password"
            render={({ field }) => (
              <FormItem>
                <FormLabel>New password</FormLabel>
                <FormControl>
                  <PasswordInput autoComplete="new-password" {...field} />
                </FormControl>
                <FormMessage />
                <PasswordStrengthMeter password={password} className="mt-1" />
              </FormItem>
            )}
          />
          <FormField
            control={form.control}
            name="confirmPassword"
            render={({ field }) => (
              <FormItem>
                <FormLabel>Confirm new password</FormLabel>
                <FormControl>
                  <PasswordInput autoComplete="new-password" {...field} />
                </FormControl>
                <FormMessage />
              </FormItem>
            )}
          />
          <Button type="submit" size="lg" loading={submitting} disabled={countdown.active} className="mt-2">
            Update password
          </Button>
        </form>
      </Form>
    </>
  );
}
