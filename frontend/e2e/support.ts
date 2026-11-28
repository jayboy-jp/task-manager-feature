import { expect, type APIRequestContext, type Page } from '@playwright/test';

export const MAILPIT_URL = process.env.E2E_MAILPIT_URL ?? 'http://localhost:8025';

/** The documented demo accounts (docs/architecture.md, section 8). */
export const ACCOUNTS = {
  admin: { email: 'admin@example.com', password: 'Admin@12345' },
  user: { email: 'user@example.com', password: 'User@12345' },
} as const;

/** Unique per run, so reruns and parallel developers never collide on titles or e-mail addresses. */
export const unique = (prefix: string): string =>
  `${prefix} ${Date.now().toString(36)}${Math.floor(Math.random() * 1296).toString(36)}`;

/** Signs in through the real form and waits for the dashboard. */
export async function signIn(page: Page, account: { email: string; password: string }): Promise<void> {
  await page.goto('/login');
  await page.getByLabel('Email').fill(account.email);
  await page.getByLabel('Password', { exact: true }).fill(account.password);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page).toHaveURL(/\/dashboard$/);
}

export async function signOut(page: Page): Promise<void> {
  await page.getByRole('button', { name: /^Account menu for/ }).click();
  await page.getByRole('menuitem', { name: 'Sign out' }).click();
  await expect(page).toHaveURL(/\/login/);
}

/** An API session for set-up, expectations and clean-up that must not depend on the UI under test. */
export async function apiSession(request: APIRequestContext, account: { email: string; password: string }) {
  const headers = { 'X-Requested-With': 'XMLHttpRequest' };
  const login = await request.post('/api/auth/login', { data: account, headers });
  expect(login.ok()).toBeTruthy();
  const token = ((await login.json()) as { data: { access_token: string } }).data.access_token;
  const auth = { ...headers, Authorization: `Bearer ${token}` };
  return {
    async total(query: string): Promise<number> {
      const response = await request.get(`/api/tasks?per_page=1&${query}`, { headers: auth });
      return ((await response.json()) as { meta: { total: number } }).meta.total;
    },
    async createTask(title: string): Promise<number> {
      const response = await request.post('/api/tasks', { data: { title }, headers: auth });
      expect(response.status()).toBe(201);
      return ((await response.json()) as { data: { id: number } }).data.id;
    },
    async deleteTasksTitled(title: string): Promise<void> {
      const response = await request.get(`/api/tasks?q=${encodeURIComponent(title)}&per_page=100`, {
        headers: auth,
      });
      const { data } = (await response.json()) as { data: { id: number; title: string }[] };
      for (const task of data.filter((t) => t.title.includes(title))) {
        await request.delete(`/api/tasks/${task.id}`, { headers: auth });
      }
    },
  };
}

/** The link of the newest reset e-mail sent to `to`; polls because delivery happens after the HTTP response. */
export async function resetLinkFor(request: APIRequestContext, to: string): Promise<string> {
  let link = '';
  await expect
    .poll(
      async () => {
        const list = await request.get(
          `${MAILPIT_URL}/api/v1/search?query=${encodeURIComponent(`to:${to}`)}`,
        );
        const { messages } = (await list.json()) as { messages: { ID: string }[] };
        const newest = messages[0];
        if (!newest) return '';
        const mail = await request.get(`${MAILPIT_URL}/api/v1/message/${newest.ID}`);
        const text = ((await mail.json()) as { Text: string }).Text;
        link = /https?:\/\/\S+reset-password\?token=[0-9a-f]+/.exec(text)?.[0] ?? '';
        return link;
      },
      { message: `reset e-mail for ${to}`, timeout: 15_000 },
    )
    .not.toBe('');
  return link;
}
