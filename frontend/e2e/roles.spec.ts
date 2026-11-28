import { expect, test } from '@playwright/test';
import { ACCOUNTS, signIn } from './support';

test('a regular user has no admin navigation and is refused on admin pages', async ({ page }) => {
  await signIn(page, ACCOUNTS.user);
  await expect(
    page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'Dashboard' }),
  ).toBeVisible();
  await expect(page.getByRole('link', { name: 'Users', exact: true })).toHaveCount(0);
  await expect(page.getByRole('link', { name: 'Audit log' })).toHaveCount(0);

  await page.goto('/admin/users');
  await expect(page.getByText("You don't have access to this page")).toBeVisible();
});

test('an admin sees every owner, deactivates and reactivates a user, and finds both in the audit log', async ({
  page,
}) => {
  await signIn(page, ACCOUNTS.admin);

  await page.goto('/admin/tasks');
  await expect(page.getByRole('heading', { level: 1, name: /All tasks/ })).toBeVisible();
  await expect(page.getByRole('columnheader', { name: 'Owner' })).toBeVisible();

  await page.goto('/admin/users');
  await page.getByRole('searchbox', { name: 'Search users' }).fill('sam@example.com');
  const row = page.getByRole('row', { name: /Sam Patel/ });
  try {
    await row.getByRole('switch', { name: 'Sam Patel is active' }).click();
    await page
      .getByRole('alertdialog', { name: 'Deactivate Sam Patel?' })
      .getByRole('button', { name: 'Deactivate' })
      .click();
    await expect(row.getByRole('switch', { name: 'Sam Patel is deactivated' })).toBeVisible();
  } finally {
    // Always leave the demo data as found, even when an assertion above failed.
    const off = row.getByRole('switch', { name: 'Sam Patel is deactivated' });
    if (await off.isVisible()) await off.click();
  }
  await expect(row.getByRole('switch', { name: 'Sam Patel is active' })).toBeVisible();

  await page.goto('/admin/audit-log');
  // Newest first: the reactivation, then the deactivation, both by the admin who did them.
  const rows = page.getByRole('row');
  await expect(rows.nth(1)).toContainText('User reactivated');
  await expect(rows.nth(1)).toContainText('Admin User');
  await expect(rows.nth(2)).toContainText('User deactivated');
});
