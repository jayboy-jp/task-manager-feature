import { zodResolver } from '@hookform/resolvers/zod';
import { useEffect, useState } from 'react';
import { useForm, useWatch } from 'react-hook-form';
import { Link, useSearchParams } from 'react-router';
import { toast } from 'sonner';
import { PasswordInput } from '@/components/shared/PasswordInput';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Form, FormControl, FormField, FormItem, FormLabel, FormMessage } from '@/components/ui/form';
import { Input } from '@/components/ui/input';
import { useAuth } from '@/lib/auth-context';
import { APP_NAME } from '@/lib/brand';
import { AuthHeading } from '../components/AuthHeading';
import { PasswordStrengthMeter } from '../components/PasswordStrengthMeter';
import { RateLimitAlert } from '../components/RateLimitAlert';
import { registerSchema, type RegisterValues } from '../schemas';
import { useFormFailure } from '../use-form-failure';

const FIELD_MAP = { name: 'name', email: 'email', password: 'password' } as const;

export default function RegisterPage() {
  const { register } = useAuth();
  const [params] = useSearchParams();
  const next = params.get('next');
  const [submitting, setSubmitting] = useState(false);
  const [emailTaken, setEmailTaken] = useState(false);

  const form = useForm<RegisterValues>({
    resolver: zodResolver(registerSchema),
    // Validated on submit, not on blur: an error that appears when a field loses focus pushes the links below it
    // down between mouse-down and mouse-up, and the click on them is lost.
    mode: 'onSubmit',
    defaultValues: { name: '', email: '', password: '', confirmPassword: '' },
  });
  const { message, countdown, handle, clear } = useFormFailure(form, FIELD_MAP);
  const { setFocus, control } = form;
  const [name, email, password] = useWatch({ control, name: ['name', 'email', 'password'] });

  useEffect(() => setFocus('name'), [setFocus]);

  const onSubmit = form.handleSubmit(async ({ name: fullName, email: address, password: secret }) => {
    clear();
    setEmailTaken(false);
    setSubmitting(true);
    try {
      // The session starts at once; <PublicOnly> then forwards to `next` or the dashboard.
      await register({ name: fullName, email: address, password: secret });
      toast.success(`Welcome to ${APP_NAME}`);
    } catch (error) {
      const failure = handle(error);
      if (failure?.status === 409) {
        setEmailTaken(true);
        setFocus('email');
      }
    } finally {
      setSubmitting(false);
    }
  });

  const signInPath = next ? `/login?next=${encodeURIComponent(next)}` : '/login';

  return (
    <>
      <AuthHeading title="Create your account" description="It takes a minute. No card, no spam." />

      <div className="mb-4 flex flex-col gap-3 empty:hidden">
        {countdown.active && <RateLimitAlert remaining={countdown.remaining} />}
        {emailTaken && (
          <Alert
            tone="danger"
            action={
              <Link
                to={signInPath}
                className="shrink-0 self-center text-sm font-medium text-primary-text hover:underline"
              >
                Sign in instead
              </Link>
            }
          >
            An account with this email already exists.
          </Alert>
        )}
        {message && !emailTaken && <Alert tone="danger">{message}</Alert>}
      </div>

      <Form {...form}>
        <form onSubmit={onSubmit} noValidate className="flex flex-col gap-4">
          <FormField
            control={form.control}
            name="name"
            render={({ field }) => (
              <FormItem>
                <FormLabel>Full name</FormLabel>
                <FormControl>
                  <Input autoComplete="name" {...field} />
                </FormControl>
                <FormMessage />
              </FormItem>
            )}
          />
          <FormField
            control={form.control}
            name="email"
            render={({ field }) => (
              <FormItem>
                <FormLabel>Email</FormLabel>
                <FormControl>
                  <Input type="email" autoComplete="email" inputMode="email" {...field} />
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
                  <PasswordInput autoComplete="new-password" {...field} />
                </FormControl>
                <FormMessage />
                <PasswordStrengthMeter password={password} context={{ name, email }} className="mt-1" />
              </FormItem>
            )}
          />
          <FormField
            control={form.control}
            name="confirmPassword"
            render={({ field }) => (
              <FormItem>
                <FormLabel>Confirm password</FormLabel>
                <FormControl>
                  <PasswordInput autoComplete="new-password" {...field} />
                </FormControl>
                <FormMessage />
              </FormItem>
            )}
          />
          <Button type="submit" size="lg" loading={submitting} disabled={countdown.active} className="mt-2">
            Create account
          </Button>
        </form>
      </Form>

      <p className="mt-6 text-center text-sm text-muted-foreground">
        Already have an account?{' '}
        <Link to={signInPath} className="font-medium text-primary-text underline underline-offset-2">
          Sign in
        </Link>
      </p>
    </>
  );
}
