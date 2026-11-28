import { setupWorker } from 'msw/browser';
import { db, seedDemo } from './db';
import { setMockSession } from './handlers/auth';
import { handlers } from './handlers';

declare global {
  interface Window {
    /** Dev-only: sign in as a seeded user without the login form, then reload. */
    __mockLogin?: (who: 'admin' | 'user' | 'jane') => void;
  }
}

const EMAILS = { admin: 'admin@example.com', user: 'user@example.com', jane: 'jane@example.com' } as const;

export async function startMockApi(): Promise<void> {
  seedDemo();
  window.__mockLogin = (who) => {
    const user = db.users.find((u) => u.email === EMAILS[who]);
    if (user) setMockSession(user.id);
    window.location.reload();
  };
  await setupWorker(...handlers).start({ onUnhandledRequest: 'bypass', quiet: true });
}
