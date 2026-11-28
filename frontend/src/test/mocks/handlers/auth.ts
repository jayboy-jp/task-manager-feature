import { http } from 'msw';
import type { AuthSession } from '@/lib/types';
import { addUser, currentUser, db, envelope, problem, toPublicUser, type MockUser } from '../db';

/**
 * Browser mock mode has no cookies, so the "refresh cookie" is a localStorage entry. It is empty at start
 * (signed out) and set by login, register and the dev-only `window.__mockLogin`.
 */
const SESSION_KEY = 'tf-mock-session';

export function setMockSession(userId: number | null): void {
  try {
    if (userId === null) localStorage.removeItem(SESSION_KEY);
    else localStorage.setItem(SESSION_KEY, String(userId));
  } catch {
    // storage unavailable: the mock session simply will not survive a reload
  }
}

const readMockSession = (): number | null => {
  try {
    const value = localStorage.getItem(SESSION_KEY);
    return value ? Number(value) : null;
  } catch {
    return null;
  }
};

const session = (user: MockUser): AuthSession => ({
  access_token: `mock-access-${user.id}`,
  token_type: 'Bearer',
  expires_in: 900,
  user: toPublicUser(user),
});

// --- validation: the same rules as the server (openapi.yaml, architecture.md sec 6.1) ------------------------------

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

function nameProblem(name: unknown): string | null {
  const length = typeof name === 'string' ? name.trim().length : 0;
  if (length < 2 || length > 100) return 'Must be between 2 and 100 characters.';
  return null;
}

function passwordProblem(password: unknown): string | null {
  if (typeof password !== 'string' || password.length < 10 || password.length > 128) {
    return 'Must be between 10 and 128 characters.';
  }
  if (!/\p{L}/u.test(password) || !/\d/.test(password))
    return 'Must contain at least one letter and one digit.';
  return null;
}

function validationFailed(fields: Record<string, string | null>) {
  const failing = Object.entries(fields).filter((entry): entry is [string, string] => entry[1] !== null);
  if (failing.length === 0) return null;
  return problem(
    422,
    'validation_failed',
    'The request could not be processed.',
    Object.fromEntries(failing.map(([field, message]) => [field, [message]])),
  );
}

// --- login throttling: 5 failures per e-mail lock sign-in for a minute ----------------------------------------------

const MAX_FAILURES = 5;
const LOCK_SECONDS = 60;
const failures = new Map<string, number>();

/** Tests call this between cases (the shared db reset does not know about it). */
export function resetLoginThrottle(): void {
  failures.clear();
}

export const authHandlers = [
  http.post('/api/auth/register', async ({ request }) => {
    const body = (await request.json()) as { name?: string; email?: string; password?: string };
    const invalid = validationFailed({
      name: nameProblem(body.name),
      email:
        typeof body.email === 'string' && EMAIL.test(body.email) ? null : 'Must be a valid e-mail address.',
      password: passwordProblem(body.password),
    });
    if (invalid) return invalid;
    if (db.users.some((u) => u.email.toLowerCase() === body.email?.toLowerCase())) {
      return problem(409, 'email_taken', 'An account with this email already exists.');
    }
    const user = addUser({ name: body.name?.trim() ?? '', email: body.email ?? '', password: body.password });
    setMockSession(user.id);
    return envelope(session(user), undefined, { status: 201 });
  }),

  http.post('/api/auth/login', async ({ request }) => {
    const body = (await request.json()) as { email?: string; password?: string };
    const email = (body.email ?? '').toLowerCase();
    if ((failures.get(email) ?? 0) >= MAX_FAILURES) {
      return problem(429, 'too_many_requests', 'Too many attempts.', undefined, {
        'Retry-After': String(LOCK_SECONDS),
      });
    }
    const user = db.users.find((u) => u.email.toLowerCase() === email);
    if (!user || user.password !== body.password) {
      failures.set(email, (failures.get(email) ?? 0) + 1);
      return problem(401, 'invalid_credentials', 'Invalid email or password.');
    }
    if (!user.is_active) return problem(403, 'account_disabled', 'This account has been deactivated.');
    failures.delete(email);
    user.last_login_at = new Date().toISOString();
    setMockSession(user.id);
    return envelope(session(user));
  }),

  http.post('/api/auth/refresh', () => {
    const id = readMockSession();
    const user = id === null ? undefined : db.users.find((u) => u.id === id && u.is_active);
    if (!user) return problem(401, 'token_missing', 'No refresh token.');
    return envelope(session(user));
  }),

  http.post('/api/auth/logout', () => {
    setMockSession(null);
    return new Response(null, { status: 204 });
  }),

  http.post('/api/auth/logout-all', ({ request }) => {
    if (!currentUser(request)) return problem(401, 'token_invalid', 'Invalid token.');
    setMockSession(null);
    return new Response(null, { status: 204 });
  }),

  http.get('/api/auth/me', ({ request }) => {
    const user = currentUser(request);
    return user ? envelope(toPublicUser(user)) : problem(401, 'token_missing', 'Authentication required.');
  }),

  http.patch('/api/auth/me', async ({ request }) => {
    const user = currentUser(request);
    if (!user) return problem(401, 'token_missing', 'Authentication required.');
    const body = (await request.json()) as { name?: string };
    const invalid = validationFailed({ name: nameProblem(body.name) });
    if (invalid) return invalid;
    user.name = (body.name ?? '').trim();
    return envelope(toPublicUser(user));
  }),

  http.put('/api/auth/password', async ({ request }) => {
    const user = currentUser(request);
    if (!user) return problem(401, 'token_missing', 'Authentication required.');
    const body = (await request.json()) as { current_password?: string; new_password?: string };
    // A wrong current password is a 422 on that field, not a 401: the caller is authenticated.
    const invalid = validationFailed({
      current_password: body.current_password === user.password ? null : 'Current password is incorrect.',
      new_password: passwordProblem(body.new_password),
    });
    if (invalid) return invalid;
    user.password = body.new_password ?? user.password;
    return envelope(session(user));
  }),

  http.post('/api/auth/forgot-password', async ({ request }) => {
    const body = (await request.json()) as { email?: string };
    const invalid = validationFailed({
      email:
        typeof body.email === 'string' && EMAIL.test(body.email) ? null : 'Must be a valid e-mail address.',
    });
    if (invalid) return invalid;
    // Always 202, whether or not the account exists, exactly like the real endpoint.
    return envelope(
      { message: 'If an account exists for that address, a reset link has been sent.' },
      undefined,
      {
        status: 202,
      },
    );
  }),

  http.post('/api/auth/reset-password', async ({ request }) => {
    const body = (await request.json()) as { token?: string; new_password?: string };
    const invalid = validationFailed({ new_password: passwordProblem(body.new_password) });
    if (invalid) return invalid;
    // Any token starting with "valid-token" is accepted (the SPA wants at least 16 characters).
    if (!body.token?.startsWith('valid-token')) {
      return problem(400, 'invalid_reset_token', 'This reset link has expired or was already used.');
    }
    return envelope({ message: 'Your password has been reset. Please sign in.' });
  }),
];
