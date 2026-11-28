import { zodResolver } from '@hookform/resolvers/zod';
import { useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { Link, useSearchParams } from 'react-router';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Form, FormControl, FormField, FormItem, FormLabel, FormMessage } from '@/components/ui/form';
import { Input } from '@/components/ui/input';
import { PasswordInput } from '@/components/shared/PasswordInput';
import { useAuth } from '@/lib/auth-context';
import { AuthHeading } from '../components/AuthHeading';
import { RateLimitAlert } from '../components/RateLimitAlert';
import { DEMO_ACCOUNTS, isDemoMode } from '../demo';
import { loginSchema, type LoginValues } from '../schemas';
import { useFormFailure } from '../use-form-failure';

const FIELD_MAP = { email: 'email', password: 'password' } as const;

const REASONS: Record<string, string> = {
  session_expired: 'Your session ended. Sign in again to pick up where you left off.',
  signed_out_everywhere: 'You were signed out on all devices.',
};

export default function LoginPage() {
  const { login } = useAuth();
  const [params] = useSearchParams();
  const next = params.get('next');
  const reason = REASONS[params.get('reason') ?? ''];
  const [submitting, setSubmitting] = useState(false);

  const form = useForm<LoginValues>({
    resolver: zodResolver(loginSchema),
    // Validated on submit, not on blur: an error that appears when a field loses focus pushes the links below it
    // down between mouse-down and mouse-up, and the click on them is lost.
    mode: 'onSubmit',
    defaultValues: { email: '', password: '' },
  });
  const { message, setMessage, countdown, handle, clear } = useFormFailure(form, FIELD_MAP);
  const { setFocus, resetField } = form;

  useEffect(() => setFocus('email'), [setFocus]);

  const onSubmit = form.handleSubmit(async (values) => {
    clear();
    setSubmitting(true);
    try {
      // On success the session flips to authenticated and <PublicOnly> forwards to `next` (same-origin only) or /dashboard.
      await login(values.email, values.password);
    } catch (error) {
      const failure = handle(error);
      if (failure?.status === 401) {
        // Never say which half was wrong; send the user back to the start of the form.
        setMessage("That email and password don't match.");
        resetField('password');
        setFocus('email');
      } else if (failure?.status === 403 && failure.code === 'account_disabled') {
        setMessage('This account has been deactivated. Ask an administrator to reactivate it.');
      }
    } finally {
      setSubmitting(false);
    }
  });

  const fillDemo = (account: (typeof DEMO_ACCOUNTS)[number]) => {
    clear();
    form.reset({ email: account.email, password: account.password });
    setFocus('password');
  };

  const withNext = (path: string) => (next ? `${path}?next=${encodeURIComponent(next)}` : path);

  return (
    <>
      <AuthHeading title="Sign in" description="Welcome back. Pick up where you left off." />

      <div className="mb-4 flex flex-col gap-3 empty:hidden">
        {reason && <Alert tone="info">{reason}</Alert>}
        {countdown.active && <RateLimitAlert remaining={countdown.remaining} />}
        {message && <Alert tone="danger">{message}</Alert>}
      </div>

      <Form {...form}>
        <form onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
          <FormField
            control={form.control}
            name="email"
            render={({ field }) => (
              <FormItem>
                <FormLabel>Email</FormLabel>
                <FormControl>
                  <Input type="email" autoComplete="username" inputMode="email" {...field} />
                </FormControl>
                <FormMessage />
              </FormItem>
            )}
          />
          <FormField
            control={form.control}
            name="password"
            render={({ field }) => (
              <FormItem>
                <FormLabel>Password</FormLabel>
                <FormControl>
                  <PasswordInput autoComplete="current-password" {...field} />
                </FormControl>
                <FormMessage />
              </FormItem>
            )}
          />
          <Link
            to="/forgot-password"
            className="w-fit rounded-sm text-sm font-medium text-primary-text hover:underline"
          >
            Forgot password?
          </Link>
          <Button type="submit" size="lg" loading={submitting} disabled={countdown.active} className="mt-1">
            Sign in
          </Button>
        </form>
      </Form>

      <p className="mt-6 text-center text-sm text-muted-foreground">
        New here?{' '}
        <Link
          to={withNext('/register')}
          className="font-medium text-primary-text underline underline-offset-2"
        >
          Create an account
        </Link>
      </p>

      {isDemoMode() && (
        <section
          aria-labelledby="demo-accounts"
          className="mt-8 rounded-lg border border-dashed border-border-strong p-4"
        >
          <h2
            id="demo-accounts"
            className="text-xs font-semibold uppercase tracking-wide text-muted-foreground"
          >
            Demo accounts
          </h2>
          <p className="mt-1 text-xs text-muted-foreground">Fills the form, then press Sign in.</p>
          <div className="mt-3 flex flex-wrap gap-2">
            {DEMO_ACCOUNTS.map((account) => (
              <Button key={account.email} variant="outline" size="sm" onClick={() => fillDemo(account)}>
                {account.label}
              </Button>
            ))}
          </div>
        </section>
      )}
    </>
  );
}
