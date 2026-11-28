import { z } from 'zod';

/**
 * Client-side mirrors of the server validation rules (docs/architecture.md sec 6.1, openapi.yaml).
 * The server stays the authority: these exist to give instant, friendly feedback, and any
 * 422 `fields` from the API are mapped back onto the same inputs.
 */
export const NAME_MIN = 2;
export const NAME_MAX = 100;
export const EMAIL_MAX = 254;
export const PASSWORD_MIN = 10;
export const PASSWORD_MAX = 128;

export interface PasswordRule {
  id: 'length' | 'letter' | 'digit';
  label: string;
  test: (value: string) => boolean;
}

/** The three rules the API enforces; rendered as a live checklist and reused by the Zod schema. */
export const PASSWORD_RULES: readonly PasswordRule[] = [
  {
    id: 'length',
    label: `${PASSWORD_MIN}-${PASSWORD_MAX} characters`,
    test: (v) => v.length >= PASSWORD_MIN && v.length <= PASSWORD_MAX,
  },
  { id: 'letter', label: 'A letter', test: (v) => /\p{L}/u.test(v) },
  { id: 'digit', label: 'A number', test: (v) => /\d/.test(v) },
];

const nameField = z
  .string()
  .trim()
  .min(1, 'Enter your name')
  .min(NAME_MIN, `Use at least ${NAME_MIN} characters`)
  .max(NAME_MAX, `Keep your name to ${NAME_MAX} characters or fewer`);

const emailField = z
  .string()
  .trim()
  .min(1, 'Enter your email address')
  .max(EMAIL_MAX, `Keep the email to ${EMAIL_MAX} characters or fewer`)
  .email('Enter a valid email address');

/** New-password policy: same three rules as the server, with one message per failing rule. */
const newPasswordField = z
  .string()
  .min(1, 'Choose a password')
  .superRefine((value, ctx) => {
    if (value.length === 0) return;
    if (value.length < PASSWORD_MIN) {
      ctx.addIssue({ code: 'custom', message: `Use at least ${PASSWORD_MIN} characters` });
    } else if (value.length > PASSWORD_MAX) {
      ctx.addIssue({ code: 'custom', message: `Use ${PASSWORD_MAX} characters or fewer` });
    } else if (!/\p{L}/u.test(value)) {
      ctx.addIssue({ code: 'custom', message: 'Include at least one letter' });
    } else if (!/\d/.test(value)) {
      ctx.addIssue({ code: 'custom', message: 'Include at least one number' });
    }
  });

export const loginSchema = z.object({
  email: emailField,
  password: z.string().min(1, 'Enter your password').max(PASSWORD_MAX, 'That password is too long'),
});
export type LoginValues = z.infer<typeof loginSchema>;

export const registerSchema = z
  .object({
    name: nameField,
    email: emailField,
    password: newPasswordField,
    confirmPassword: z.string().min(1, 'Type your password again'),
  })
  .refine((v) => v.password === v.confirmPassword, {
    path: ['confirmPassword'],
    message: "Passwords don't match",
  });
export type RegisterValues = z.infer<typeof registerSchema>;

export const forgotPasswordSchema = z.object({ email: emailField });
export type ForgotPasswordValues = z.infer<typeof forgotPasswordSchema>;

export const resetPasswordSchema = z
  .object({
    password: newPasswordField,
    confirmPassword: z.string().min(1, 'Type your password again'),
  })
  .refine((v) => v.password === v.confirmPassword, {
    path: ['confirmPassword'],
    message: "Passwords don't match",
  });
export type ResetPasswordValues = z.infer<typeof resetPasswordSchema>;

export const profileSchema = z.object({ name: nameField });
export type ProfileValues = z.infer<typeof profileSchema>;

export const changePasswordSchema = z
  .object({
    currentPassword: z.string().min(1, 'Enter your current password'),
    newPassword: newPasswordField,
  })
  .refine((v) => v.newPassword !== v.currentPassword, {
    path: ['newPassword'],
    message: 'Choose a password you have not used here before',
  });
export type ChangePasswordValues = z.infer<typeof changePasswordSchema>;

/** A reset token is a 256-bit hex string; anything under 16 characters is rejected by the API too. */
export const RESET_TOKEN_MIN = 16;
