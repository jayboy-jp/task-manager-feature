/**
 * Demo conveniences (one-click sign-in, the test-inbox link) must never ship in a real deployment: they show only
 * in `npm run dev` or in a build made with VITE_DEMO_MODE=true (the Docker demo). Read at call time so tests can stub it.
 */
export const isDemoMode = (): boolean => import.meta.env.DEV || import.meta.env.VITE_DEMO_MODE === 'true';

/** Mailpit (or similar) URL for the forgot-password confirmation; only in demo mode. */
export const devMailUrl = (): string => (isDemoMode() ? (import.meta.env.VITE_DEV_MAIL_URL ?? '') : '');

/** The seeded accounts documented in the README (docs/architecture.md, seeding). */
export const DEMO_ACCOUNTS = [
  { label: 'Admin', email: 'admin@example.com', password: 'Admin@12345' },
  { label: 'User', email: 'user@example.com', password: 'User@12345' },
  { label: 'Jane', email: 'jane@example.com', password: 'Jane@12345' },
] as const;
