import { expect, test } from '@playwright/test';
import { ACCOUNTS, apiSession, signIn, unique } from './support';

test('creates, edits and deletes a task in the drawer and shows a server-side validation error', async ({
  page,
  request,
}) => {
  const title = unique('Drawer task');
  const renamed = `${title} (edited)`;
  await signIn(page, ACCOUNTS.user);
  await page.goto('/tasks');
  const api = await apiSession(request, ACCOUNTS.user);

  try {
    await page.getByRole('button', { name: 'New task' }).first().click();
    const drawer = page.getByRole('dialog', { name: 'New task' });

    // The form accepts a control character; only the API rejects it, and its message must land on the field.
    await drawer.getByRole('textbox', { name: 'Title' }).fill(`${title}\u0007`);
    await drawer.getByRole('button', { name: 'Save task' }).click();
    await expect(drawer.getByText('Title must not contain control characters.')).toBeVisible();

    await drawer.getByRole('textbox', { name: 'Title' }).fill(title);
    await drawer.getByRole('textbox', { name: /Description/ }).fill('Created by the smoke suite');
    await drawer.getByRole('radio', { name: 'High' }).click();
    await drawer.getByRole('button', { name: 'Save task' }).click();
    await expect(drawer).toBeHidden();

    await page.getByRole('textbox', { name: 'Search tasks' }).fill(title);
    const row = page.getByRole('row', { name: new RegExp(title) });
    await expect(row).toContainText('High');

    await page.getByRole('link', { name: title }).click();
    const editor = page.getByRole('dialog', { name: 'Edit task' });
    await expect(editor.getByRole('textbox', { name: 'Title' })).toHaveValue(title);
    await editor.getByRole('textbox', { name: 'Title' }).fill(renamed);
    await editor.getByRole('button', { name: 'Save task' }).click();
    await expect(editor).toBeHidden();
    await expect(page.getByRole('link', { name: renamed })).toBeVisible();

    await page.getByRole('button', { name: `Actions for ${renamed}` }).click();
    await page.getByRole('menuitem', { name: 'Delete' }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Delete' }).click();
    await expect(page.getByRole('link', { name: renamed })).toBeHidden();
  } finally {
    await api.deleteTasksTitled(title);
  }
});

test('changes status from the row and moves a card between board columns, and the server keeps both', async ({
  page,
  request,
}) => {
  const title = unique('Status task');
  const api = await apiSession(request, ACCOUNTS.user);
  await api.createTask(title);

  try {
    await signIn(page, ACCOUNTS.user);
    await page.goto(`/tasks?q=${encodeURIComponent(title)}`);
    await page.getByRole('button', { name: 'Status: To do. Change status' }).click();
    await page.getByRole('menuitemradio', { name: 'Done' }).click();
    await expect(page.getByRole('button', { name: 'Status: Done. Change status' })).toBeVisible();

    await page.reload();
    await expect(page.getByRole('button', { name: 'Status: Done. Change status' })).toBeVisible();

    await page.getByRole('radio', { name: 'Board' }).click();
    const done = page.getByRole('region', { name: /^Done/ });
    await expect(done.getByText(title)).toBeVisible();
    await done.getByRole('button', { name: `Actions for ${title}` }).click();
    await page.getByRole('menuitem', { name: 'In progress' }).click();
    await expect(page.getByRole('region', { name: /^In progress/ }).getByText(title)).toBeVisible();
    await expect(done.getByText(title)).toBeHidden();

    await page.reload();
    await expect(page.getByRole('region', { name: /^In progress/ }).getByText(title)).toBeVisible();
  } finally {
    await api.deleteTasksTitled(title);
  }
});

test('status tabs, search and pagination agree with what the API reports for the seeded tasks', async ({
  page,
  request,
}) => {
  const admin = await apiSession(request, ACCOUNTS.admin);
  const everything = await admin.total('scope=all');
  const done = await admin.total('scope=all&status=done');
  expect(everything).toBeGreaterThan(20);

  await signIn(page, ACCOUNTS.admin);
  await page.goto('/admin/tasks');
  await expect(page.getByText(`1–20 of ${everything}`)).toBeVisible();
  await page.getByRole('button', { name: 'Next' }).click();
  await expect(page.getByText(`21–${Math.min(40, everything)} of ${everything}`)).toBeVisible();

  const tabs = page.getByRole('group', { name: 'Filter by status' });
  await expect(tabs.getByRole('button', { name: /^All/ })).toContainText(String(everything));
  await expect(tabs.getByRole('button', { name: /^Done/ })).toContainText(String(done));
  await tabs.getByRole('button', { name: /^Done/ }).click();
  await expect(page.getByRole('row')).toHaveCount(Math.min(done, 20) + 1);

  await tabs.getByRole('button', { name: /^All/ }).click();
  await page.getByRole('textbox', { name: 'Search tasks' }).fill('groceries');
  const row = page.getByRole('row', { name: /Buy groceries for the week/ });
  await expect(row).toBeVisible();
  await expect(row.locator('mark')).toContainText(/groceries/i);
  await page.getByRole('textbox', { name: 'Search tasks' }).fill('zzz-no-such-task');
  await expect(page.getByText('No tasks match these filters.')).toBeVisible();
});

test('Smart add turns a sentence into a previewed task and creates it once confirmed', async ({
  page,
  request,
}) => {
  const title = unique('Smart task');
  const api = await apiSession(request, ACCOUNTS.user);
  await signIn(page, ACCOUNTS.user);

  try {
    await page.getByRole('button', { name: 'Smart add' }).click();
    const dialog = page.getByRole('dialog', { name: /Smart add/ });
    await dialog
      .getByRole('textbox', { name: 'Describe your task' })
      .fill('Pay the electricity bill tomorrow, urgent');
    await dialog.getByRole('button', { name: 'Create preview' }).click();

    await expect(dialog.getByText("Here's what we understood")).toBeVisible();
    await expect(dialog.getByText('Rule-based', { exact: true })).toBeVisible();
    await expect(dialog.getByRole('combobox', { name: 'Priority' })).toHaveText(/Urgent/);
    await expect(dialog.getByRole('combobox', { name: /Category/ })).toHaveText(/Finance/);

    await dialog.getByRole('textbox', { name: 'Title' }).fill(title);
    await dialog.getByRole('button', { name: 'Create task' }).click();
    await expect(dialog).toBeHidden();

    await page.goto(`/tasks?q=${encodeURIComponent(title)}`);
    const row = page.getByRole('row', { name: new RegExp(title) });
    await expect(row).toContainText('Urgent');
    await expect(row).toContainText('Finance');
  } finally {
    await api.deleteTasksTitled(title);
  }
});
