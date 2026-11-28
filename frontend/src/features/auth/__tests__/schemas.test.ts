import { describe, expect, it } from 'vitest';
import {
  changePasswordSchema,
  loginSchema,
  PASSWORD_RULES,
  registerSchema,
  resetPasswordSchema,
} from '../schemas';
import { safeNextPath } from '../redirect';

function messages(result: {
  success: boolean;
  error?: { issues: { message: string; path: PropertyKey[] }[] };
}) {
  return result.success ? [] : (result.error?.issues ?? []).map((i) => `${String(i.path[0])}: ${i.message}`);
}

describe('registerSchema', () => {
  const valid = {
    name: 'Jane Doe',
    email: 'jane@example.com',
    password: 'Jane@12345',
    confirmPassword: 'Jane@12345',
  };

  it('accepts a valid form', () => {
    expect(registerSchema.safeParse(valid).success).toBe(true);
  });

  it('explains each failing password rule separately', () => {
    expect(
      messages(registerSchema.safeParse({ ...valid, password: 'short1', confirmPassword: 'short1' })),
    ).toContain('password: Use at least 10 characters');
    expect(
      messages(registerSchema.safeParse({ ...valid, password: '1234567890', confirmPassword: '1234567890' })),
    ).toContain('password: Include at least one letter');
    expect(
      messages(
        registerSchema.safeParse({ ...valid, password: 'abcdefghijkl', confirmPassword: 'abcdefghijkl' }),
      ),
    ).toContain('password: Include at least one number');
  });

  it('checks name, email and confirmation', () => {
    const result = messages(
      registerSchema.safeParse({ name: 'J', email: 'nope', password: 'Jane@12345', confirmPassword: 'x' }),
    );
    expect(result).toEqual(
      expect.arrayContaining(['name: Use at least 2 characters', 'email: Enter a valid email address']),
    );
    expect(messages(registerSchema.safeParse({ ...valid, confirmPassword: 'Different1234' }))).toEqual([
      "confirmPassword: Passwords don't match",
    ]);
  });

  it('trims the name before measuring it', () => {
    expect(registerSchema.safeParse({ ...valid, name: '   J   ' }).success).toBe(false);
  });
});

describe('other schemas', () => {
  it('login only requires something in both fields', () => {
    expect(loginSchema.safeParse({ email: 'a@b.co', password: 'x' }).success).toBe(true);
    // Forms show the first message per field, so an empty email reads "Enter your email address".
    expect(messages(loginSchema.safeParse({ email: '', password: '' }))).toEqual(
      expect.arrayContaining(['email: Enter your email address', 'password: Enter your password']),
    );
  });

  it('reset password applies the policy and confirmation', () => {
    expect(
      resetPasswordSchema.safeParse({ password: 'A-better-passw0rd', confirmPassword: 'A-better-passw0rd' })
        .success,
    ).toBe(true);
    expect(
      messages(resetPasswordSchema.safeParse({ password: 'A-better-passw0rd', confirmPassword: 'nope' })),
    ).toHaveLength(1);
  });

  it('change password requires a different new password', () => {
    expect(
      messages(
        changePasswordSchema.safeParse({ currentPassword: 'Same-pass-123', newPassword: 'Same-pass-123' }),
      ),
    ).toEqual(['newPassword: Choose a password you have not used here before']);
  });

  it('exposes the three server rules for the checklist', () => {
    expect(PASSWORD_RULES.map((r) => r.test('Abcdefghij1'))).toEqual([true, true, true]);
    expect(PASSWORD_RULES.map((r) => r.test('abc'))).toEqual([false, true, false]);
  });
});

describe('safeNextPath', () => {
  it('keeps app-internal paths', () => {
    expect(safeNextPath('/tasks?status=done')).toBe('/tasks?status=done');
  });

  it.each([
    'https://evil.example',
    '//evil.example',
    '/\\evil.example',
    'tasks',
    '',
    null,
    undefined,
    '/login',
    '/reset-password?token=x',
  ])('falls back for %s', (value) => {
    expect(safeNextPath(value)).toBe('/dashboard');
  });
});
