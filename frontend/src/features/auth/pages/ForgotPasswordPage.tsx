import { zodResolver } from '@hookform/resolvers/zod';
import { MailCheck } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useForm } from 'react-hook-form';
import { Link } from 'react-router';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Form, FormControl, FormField, FormItem, FormLabel, FormMessage } from '@/components/ui/form';
import { Input } from '@/components/ui/input';
import { requestPasswordReset } from '../api';
import { AuthHeading } from '../components/AuthHeading';
import { RateLimitAlert } from '../components/RateLimitAlert';
import { devMailUrl } from '../demo';
import { forgotPasswordSchema, type ForgotPasswordValues } from '../schemas';
import { useFormFailure } from '../use-form-failure';

const FIELD_MAP = { email: 'email' } as const;

export default function ForgotPasswordPage() {
  const [sentTo, setSentTo] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);

  const form = useForm<ForgotPasswordValues>({
    resolver: zodResolver(forgotPasswordSchema),
    // Validated on submit, not on blur: an error that appears when a field loses focus pushes the links below it
    // down between mouse-down and mouse-up, and the click on them is lost.
    mode: 'onSubmit',
    defaultValues: { email: '' },
  });
  const { message, countdown, handle, clear } = useFormFailure(form, FIELD_MAP);
  const { setFocus } = form;

  useEffect(() => setFocus('email'), [setFocus]);

  const onSubmit = form.handleSubmit(async ({ email }) => {
    clear();
    setSubmitting(true);
    try {
      await requestPasswordReset(email);
      setSentTo(email);
    } catch (error) {
      handle(error);
    } finally {
      setSubmitting(false);
    }
  });

  if (sentTo !== null) {
    const mailUrl = devMailUrl();
    return (
      <>
        <AuthHeading title="Check your email" />
        <div role="status" className="flex flex-col gap-4 rounded-lg border border-border bg-surface p-5">
          <span className="grid size-10 place-items-center rounded-full bg-success-soft text-success-text">
            <MailCheck className="size-5" aria-hidden="true" />
          </span>
          {/* The same sentence for every address: the screen never reveals whether an account exists. */}
          <p className="text-sm leading-6">
            If an account exists for <strong className="font-semibold">{sentTo}</strong>, a reset link is on
            its way. The link is valid for 60 minutes.
          </p>
          {mailUrl && (
            <p className="text-sm text-muted-foreground">
              Demo mode:{' '}
              <a
                href={mailUrl}
                target="_blank"
                rel="noreferrer"
                className="font-medium text-primary-text underline underline-offset-2"
              >
                open the test inbox
              </a>
              .
            </p>
          )}
        </div>
        <Button asChild variant="outline" className="mt-5 w-full">
          <Link to="/login">Back to sign in</Link>
        </Button>
      </>
    );
  }

  return (
    <>
      <AuthHeading
        title="Forgot your password?"
        description="Enter your email and we will send you a link to choose a new one."
      />
      <div className="mb-4 flex flex-col gap-3 empty:hidden">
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
                  <Input type="email" autoComplete="email" inputMode="email" {...field} />
                </FormControl>
                <FormMessage />
              </FormItem>
            )}
          />
          <Button type="submit" size="lg" loading={submitting} disabled={countdown.active}>
            Send reset link
          </Button>
        </form>
      </Form>
      <p className="mt-6 text-center text-sm">
        <Link to="/login" className="font-medium text-primary-text underline underline-offset-2">
          Back to sign in
        </Link>
      </p>
    </>
  );
}
