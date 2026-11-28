import { expect, test } from '@playwright/test';
import { ACCOUNTS, resetLinkFor, signIn, signOut, unique } from './support';

test('signs in and out, rejects a wrong password, and sends a signed-out visitor back to the page they asked for', async ({
  page,
}) => {
  await page.goto('/tasks');
  await expect(page).toHaveURL(/\/login\?next=%2Ftasks$/);

  await page.getByLabel('Email').fill(ACCOUNTS.user.email);
  await page.getByLabel('Password', { exact: true }).fill('not-the-password-1');
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page.getByRole('alert')).toContainText("That email and password don't match.");

  await page.getByLabel('Password', { exact: true }).fill(ACCOUNTS.user.password);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page).toHaveURL(/\/tasks$/);
  await expect(page.getByRole('heading', { level: 1, name: /Tasks/ })).toBeVisible();

  // The session survives a reload: the SPA restores it from the HttpOnly refresh cookie.
  await page.reload();
  await expect(page.getByRole('heading', { level: 1, name: /Tasks/ })).toBeVisible();

  await signOut(page);
  await page.goto('/dashboard');
  await expect(page).toHaveURL(/\/login\?next=%2Fdashboard$/);
});

test('the links under the sign-in form work even while the empty email field has focus', async ({ page }) => {
  // Pressing and releasing a mouse button takes a moment. When leaving a field made its error message appear, the
  // link under it moved down in that gap and the click was lost.
  for (const [link, destination] of [
    ['Create an account', /\/register$/],
    ['Forgot password?', /\/forgot-password$/],
  ] as const) {
    await page.goto('/login');
    await page.getByLabel('Email').focus();
    await page.getByRole('link', { name: link }).click({ delay: 250 });
    await expect(page).toHaveURL(destination);
  }
});

test('registers, resets a forgotten password through the e-mailed link, and signs in with the new one', async ({
  page,
  request,
}) => {
  const stamp = unique('e2e').replace(/\W/g, '').toLowerCase();
  const email = `${stamp}@example.test`;
  const first = 'Brand-new-pass1';
  const second = 'Another-new-pass2';

  await page.goto('/register');
  await page.getByLabel('Full name').fill('E2E Person');
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Password', { exact: true }).fill(first);
  await page.getByLabel('Confirm password').fill(first);
  await page.getByRole('button', { name: 'Create account' }).click();
  await expect(page).toHaveURL(/\/dashboard$/);
  await signOut(page);

  await page.goto('/forgot-password');
  await page.getByLabel('Email').fill(email);
  await page.getByRole('button', { name: 'Send reset link' }).click();
  await expect(page.getByRole('status')).toBeVisible();

  await page.goto(await resetLinkFor(request, email));
  await page.getByLabel('New password', { exact: true }).fill(second);
  await page.getByLabel('Confirm new password').fill(second);
  await page.getByRole('button', { name: 'Update password' }).click();
  await expect(page).toHaveURL(/\/login/);

  await signIn(page, { email, password: second });
});
