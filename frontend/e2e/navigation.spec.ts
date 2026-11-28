import { expect, test, type Page } from '@playwright/test';
import { ACCOUNTS, signIn } from './support';

/**
 * Navigation matrix. For every ordered pair of screens (A, B) a user can reach: load A from scratch so its queries
 * fill the client cache, click through to B without reloading, and expect B to render.
 *
 * Why it exists: some bugs only appear when one screen is opened after another. Two hooks that shared a query key but
 * mapped the same endpoint to different shapes made the audit log crash after visiting Tasks, and work after a reload.
 * Unit tests render one screen at a time and a smoke test opens each screen fresh, so neither can see that. Walking
 * the app the way a person does can, and it costs about two minutes against a running stack.
 *
 * Read-only: it never creates or changes data.
 */

interface Screen {
  name: string;
  /** Where a full page load of this screen starts. */
  url: string;
  /** The page's single <h1>, which includes a result count on list screens. */
  heading: RegExp;
  /** How a person gets here from anywhere else (a real control, not a URL). Absent when it is only a start screen. */
  open?: (page: Page) => Promise<void>;
}

const sidebar = (page: Page, name: string) =>
  page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name, exact: true });

const DASHBOARD: Screen = {
  name: 'Dashboard',
  url: '/dashboard',
  heading: /^Good (morning|afternoon|evening)/,
  open: (page) => sidebar(page, 'Dashboard').click(),
};
const TASKS: Screen = {
  name: 'Tasks',
  url: '/tasks',
  heading: /^Tasks/,
  open: (page) => sidebar(page, 'Tasks').click(),
};
/** The same route as Tasks in its other view; only ever a place to start from. */
const BOARD: Screen = { name: 'Board', url: '/tasks?view=board', heading: /^Tasks/ };
const ALL_TASKS: Screen = {
  name: 'All tasks',
  url: '/admin/tasks',
  heading: /^All tasks/,
  open: (page) => sidebar(page, 'All tasks').click(),
};
const USERS: Screen = {
  name: 'Users',
  url: '/admin/users',
  heading: /^Users/,
  open: (page) => sidebar(page, 'Users').click(),
};
const AUDIT_LOG: Screen = {
  name: 'Audit log',
  url: '/admin/audit-log',
  heading: /^Audit log/,
  open: (page) => sidebar(page, 'Audit log').click(),
};
const PROFILE: Screen = {
  name: 'Profile',
  url: '/profile',
  heading: /^Profile/,
  open: async (page) => {
    await page.getByRole('button', { name: /^Account menu for/ }).click();
    await page.getByRole('menuitem', { name: 'Profile' }).click();
  },
};

const ROLES = [
  {
    role: 'admin',
    account: ACCOUNTS.admin,
    starts: [DASHBOARD, TASKS, BOARD, ALL_TASKS, USERS, AUDIT_LOG, PROFILE],
    targets: [DASHBOARD, TASKS, ALL_TASKS, USERS, AUDIT_LOG, PROFILE],
  },
  {
    role: 'user',
    account: ACCOUNTS.user,
    starts: [DASHBOARD, TASKS, BOARD, PROFILE],
    targets: [DASHBOARD, TASKS, PROFILE],
  },
] as const;

const ERROR_SCREEN = 'Something went wrong on our side';

test.use({ viewport: { width: 1440, height: 900 } });

/**
 * One test per role, so the whole walk shares a single sign-in. The API allows 30 sign-in attempts per IP every 15
 * minutes (successful ones included); the suite has to stay well inside that to be re-runnable.
 */
for (const { role, account, starts, targets } of ROLES) {
  test(`${role}: every screen opens from every other screen without a reload`, async ({ page }) => {
    test.setTimeout(300_000);

    // Anything the app reports on its own, collected across the whole walk.
    const problems: string[] = [];
    page.on('pageerror', (error) => problems.push(`uncaught: ${error.message}`));
    page.on('console', (message) => {
      // Chrome logs every failed request as a console error with no detail; the screen shows real failures.
      if (message.type() === 'error' && !message.text().startsWith('Failed to load resource')) {
        problems.push(`console: ${message.text().slice(0, 200)}`);
      }
    });

    await signIn(page, account);

    const failures: string[] = [];
    for (const from of starts) {
      for (const to of targets) {
        if (to.url === from.url) continue;
        problems.length = 0;
        try {
          // A, from scratch: its queries have finished and are in the cache before we leave it.
          await page.goto(from.url);
          await expect(page.getByRole('heading', { level: 1, name: from.heading })).toBeVisible();
          await page.waitForLoadState('networkidle');

          // B, by clicking the real control, without a reload.
          await to.open!(page);
          await expect(page.getByRole('heading', { level: 1, name: to.heading })).toBeVisible();
          await page.waitForLoadState('networkidle');

          await expect(page.getByText(ERROR_SCREEN)).toHaveCount(0);
          expect(problems, 'errors reported by the page').toEqual([]);
        } catch (error) {
          const reason = (error as Error).message.split('\n')[0];
          failures.push(`${from.name} -> ${to.name}: ${reason}${problems.length ? ` | ${problems[0]}` : ''}`);
        }
      }
    }

    expect(failures, 'screen pairs that failed to render after client-side navigation').toEqual([]);
  });
}
