import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http } from 'msw';
import { toast } from 'sonner';
import { addTask, addUser, db, problem } from '@/test/mocks/db';
import { server } from '@/test/mocks/server';
import { currentUrl, makeSignedInUser, renderWorkspace } from './helpers';

beforeEach(() => {
  vi.spyOn(toast, 'success').mockReturnValue('1');
  vi.spyOn(toast, 'error').mockReturnValue('1');
});
afterEach(() => vi.restoreAllMocks());

const drawer = (name: 'New task' | 'Edit task') => screen.findByRole('dialog', { name });

describe('task drawer: create', () => {
  it('validates before sending anything', async () => {
    const user = makeSignedInUser();
    const ui = userEvent.setup();
    renderWorkspace({ user, route: '/tasks/new' });
    const dialog = await drawer('New task');
    await ui.click(within(dialog).getByRole('button', { name: 'Save task' }));
    expect(await within(dialog).findByText('Give your task a title')).toBeInTheDocument();
    expect(db.tasks).toHaveLength(0);

    await ui.click(within(dialog).getByRole('textbox', { name: 'Title' }));
    await ui.paste('a'.repeat(201));
    await ui.click(within(dialog).getByRole('button', { name: 'Save task' }));
    expect(await within(dialog).findByText('Keep the title to 200 characters or fewer')).toBeInTheDocument();
    expect(db.tasks).toHaveLength(0);
  });

  it('creates the task, closes the drawer and confirms', async () => {
    const user = makeSignedInUser();
    const ui = userEvent.setup();
    renderWorkspace({ user, route: '/tasks/new?sort=title' });
    const dialog = await drawer('New task');
    await ui.type(within(dialog).getByRole('textbox', { name: 'Title' }), '  Pay rent ');
    await ui.click(within(dialog).getByRole('radio', { name: 'High' }));
    await ui.click(within(dialog).getByRole('button', { name: 'Save task' }));

    await waitFor(() => expect(db.tasks).toHaveLength(1));
    expect(db.tasks[0]).toMatchObject({
      title: 'Pay rent',
      priority: 'high',
      status: 'todo',
      user_id: user.id,
    });
    expect(toast.success).toHaveBeenCalledWith('Task saved');
    await waitFor(() => expect(currentUrl()).toBe('/tasks?sort=title'));
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(await screen.findByText('Pay rent')).toBeInTheDocument();
  });

  it('saves with Ctrl+Enter from inside a field', async () => {
    const user = makeSignedInUser();
    const ui = userEvent.setup();
    renderWorkspace({ user, route: '/tasks/new' });
    const dialog = await drawer('New task');
    await ui.type(within(dialog).getByRole('textbox', { name: 'Title' }), 'Quick save');
    await ui.keyboard('{Control>}{Enter}{/Control}');
    await waitFor(() => expect(db.tasks).toHaveLength(1));
  });

  it('puts server validation errors on their fields and keeps the values', async () => {
    const user = makeSignedInUser();
    server.use(
      http.post('/api/tasks', () =>
        problem(422, 'validation_failed', 'The request body failed validation.', {
          title: ['This title is not allowed.'],
          due_date: ['Pick a date after 1970.'],
        }),
      ),
    );
    const ui = userEvent.setup();
    renderWorkspace({ user, route: '/tasks/new' });
    const dialog = await drawer('New task');
    const title = within(dialog).getByRole('textbox', { name: 'Title' });
    await ui.type(title, 'Something');
    await ui.click(within(dialog).getByRole('button', { name: 'Save task' }));

    expect(await within(dialog).findByText('This title is not allowed.')).toBeInTheDocument();
    expect(within(dialog).getByText('Pick a date after 1970.')).toBeInTheDocument();
    expect(title).toHaveValue('Something');
    expect(title).toHaveFocus();
    expect(title).toHaveAttribute('aria-invalid', 'true');
    expect(currentUrl()).toBe('/tasks/new');
  });

  it('shows a banner with Retry for other failures and keeps the form', async () => {
    const user = makeSignedInUser();
    let fail = true;
    server.use(http.post('/api/tasks', () => (fail ? problem(500, 'internal_error', 'Boom') : undefined)));
    const ui = userEvent.setup();
    renderWorkspace({ user, route: '/tasks/new' });
    const dialog = await drawer('New task');
    await ui.type(within(dialog).getByRole('textbox', { name: 'Title' }), 'Retry me');
    await ui.click(within(dialog).getByRole('button', { name: 'Save task' }));
    expect(await within(dialog).findByText("We couldn't save this task")).toBeInTheDocument();

    fail = false;
    await ui.click(within(dialog).getByRole('button', { name: 'Retry' }));
    await waitFor(() => expect(db.tasks).toHaveLength(1));
  });
});

describe('task drawer: edit', () => {
  it('loads the task and sends only the changed fields', async () => {
    const user = makeSignedInUser();
    const task = addTask({
      title: 'Buy milk',
      description: 'Two litres',
      user_id: user.id,
      category: 'home',
    });
    let body: unknown;
    server.use(
      http.patch('/api/tasks/:id', async ({ request }) => {
        body = await request.clone().json();
        return undefined;
      }),
    );
    const ui = userEvent.setup();
    renderWorkspace({ user, route: `/tasks/${task.id}` });
    const dialog = await drawer('Edit task');
    const title = await within(dialog).findByRole('textbox', { name: 'Title' });
    expect(title).toHaveValue('Buy milk');
    expect(within(dialog).getByRole('textbox', { name: /Description/ })).toHaveValue('Two litres');

    await ui.clear(title);
    await ui.type(title, 'Buy oat milk');
    await ui.click(within(dialog).getByRole('button', { name: 'Save task' }));

    await waitFor(() => expect(db.tasks[0]?.title).toBe('Buy oat milk'));
    expect(body).toEqual({ title: 'Buy oat milk' });
    expect(db.tasks[0]?.description).toBe('Two litres');
  });

  it('clears an optional field with null', async () => {
    const user = makeSignedInUser();
    const task = addTask({ title: 'Buy milk', user_id: user.id, due_date: '2030-01-01' });
    const ui = userEvent.setup();
    renderWorkspace({ user, route: `/tasks/${task.id}` });
    const dialog = await drawer('Edit task');
    await ui.click(await within(dialog).findByRole('button', { name: 'Clear' }));
    await ui.click(within(dialog).getByRole('button', { name: 'Save task' }));
    await waitFor(() => expect(db.tasks[0]?.due_date).toBeNull());
  });

  it('asks before discarding edits, and closes straight away when nothing changed', async () => {
    const user = makeSignedInUser();
    const task = addTask({ title: 'Buy milk', user_id: user.id });
    const ui = userEvent.setup();
    renderWorkspace({ user, route: `/tasks/${task.id}` });
    let dialog = await drawer('Edit task');
    await ui.type(await within(dialog).findByRole('textbox', { name: 'Title' }), '!');
    await ui.click(within(dialog).getByRole('button', { name: 'Cancel' }));

    const confirm = await screen.findByRole('alertdialog', { name: 'Discard changes?' });
    await ui.click(within(confirm).getByRole('button', { name: 'Keep editing' }));
    expect(currentUrl()).toBe(`/tasks/${task.id}`);

    await ui.click(within(dialog).getByRole('button', { name: 'Cancel' }));
    await ui.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Discard' }));
    await waitFor(() => expect(currentUrl()).toBe('/tasks'));
    expect(db.tasks[0]?.title).toBe('Buy milk');

    await ui.click(screen.getByRole('link', { name: 'Buy milk' }));
    dialog = await drawer('Edit task');
    await within(dialog).findByRole('textbox', { name: 'Title' });
    await ui.keyboard('{Escape}');
    await waitFor(() => expect(currentUrl()).toBe('/tasks'));
  });

  it('explains a missing task and a task of someone else', async () => {
    const user = makeSignedInUser();
    const other = addUser({ name: 'Other', email: 'o@example.com' });
    const theirs = addTask({ title: 'Secret', user_id: other.id });
    const first = renderWorkspace({ user, route: '/tasks/999' });
    expect(await screen.findByText("This task doesn't exist or was deleted.")).toBeInTheDocument();
    first.unmount();

    renderWorkspace({ user, route: `/tasks/${theirs.id}` });
    expect(await screen.findByText("You don't have access to this task.")).toBeInTheDocument();
  });

  it('deletes from the drawer after confirming', async () => {
    const user = makeSignedInUser();
    const task = addTask({ title: 'Buy milk', user_id: user.id });
    const ui = userEvent.setup();
    renderWorkspace({ user, route: `/tasks/${task.id}` });
    const dialog = await drawer('Edit task');
    await ui.click(await within(dialog).findByRole('button', { name: 'Delete' }));
    await ui.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Delete' }));
    await waitFor(() => expect(db.tasks).toHaveLength(0));
    await waitFor(() => expect(currentUrl()).toBe('/tasks'));
  });
});

describe('task drawer: AI suggestion', () => {
  it('suggests a priority and category that the user can apply', async () => {
    const user = makeSignedInUser();
    const ui = userEvent.setup();
    renderWorkspace({ user, route: '/tasks/new' });
    const dialog = await drawer('New task');
    const suggest = within(dialog).getByRole('button', { name: 'Suggest with AI' });
    expect(suggest).toBeDisabled();

    await ui.type(within(dialog).getByRole('textbox', { name: 'Title' }), 'Pay the electricity bill, urgent');
    await ui.click(suggest);
    expect(await within(dialog).findByText('Suggested: Urgent priority, Finance')).toBeInTheDocument();
    expect(within(dialog).getByText('Rule-based')).toBeInTheDocument();
    // Nothing is applied until the user says so.
    expect(within(dialog).getByRole('radio', { name: 'Medium' })).toBeChecked();

    await ui.click(within(dialog).getByRole('button', { name: 'Apply' }));
    expect(within(dialog).getByRole('radio', { name: 'Urgent' })).toBeChecked();
    expect(within(dialog).getByRole('combobox', { name: /Category/ })).toHaveTextContent('Finance');
    expect(within(dialog).queryByText(/Suggested:/)).not.toBeInTheDocument();
  });

  it('can be dismissed, and a failure never blocks saving', async () => {
    const user = makeSignedInUser();
    server.use(http.post('/api/ai/suggest', () => problem(503, 'ai_unavailable', 'Nope')));
    const ui = userEvent.setup();
    renderWorkspace({ user, route: '/tasks/new' });
    const dialog = await drawer('New task');
    await ui.type(within(dialog).getByRole('textbox', { name: 'Title' }), 'Anything at all');
    await ui.click(within(dialog).getByRole('button', { name: 'Suggest with AI' }));
    expect(await within(dialog).findByText(/Suggestions are unavailable right now/)).toBeInTheDocument();
    await ui.click(within(dialog).getByRole('button', { name: 'Save task' }));
    await waitFor(() => expect(db.tasks).toHaveLength(1));
  });
});

describe('task drawer: assignment', () => {
  it('lets an admin assign the task to another active user', async () => {
    const admin = makeSignedInUser({ role: 'admin', name: 'Ada Admin' });
    const jane = addUser({ name: 'Jane Doe', email: 'jane@example.com' });
    addUser({ name: 'Gone Away', email: 'gone@example.com', is_active: false });
    const ui = userEvent.setup();
    renderWorkspace({ user: admin, route: '/admin/tasks/new' });
    const dialog = await drawer('New task');
    await ui.type(within(dialog).getByRole('textbox', { name: 'Title' }), 'For Jane');
    await ui.click(within(dialog).getByRole('combobox', { name: 'Assign to' }));
    expect(await screen.findByRole('option', { name: 'Gone Away (deactivated)' })).toHaveAttribute(
      'aria-disabled',
      'true',
    );
    await ui.click(screen.getByRole('option', { name: 'Jane Doe' }));
    await ui.click(within(dialog).getByRole('button', { name: 'Save task' }));

    await waitFor(() => expect(db.tasks).toHaveLength(1));
    expect(db.tasks[0]?.user_id).toBe(jane.id);
  });

  it('keeps new tasks with the admin by default, and regular users get no owner field', async () => {
    const admin = makeSignedInUser({ role: 'admin' });
    const ui = userEvent.setup();
    const view = renderWorkspace({ user: admin, route: '/tasks/new' });
    const dialog = await drawer('New task');
    expect(within(dialog).getByRole('combobox', { name: 'Assign to' })).toBeInTheDocument();
    await ui.type(within(dialog).getByRole('textbox', { name: 'Title' }), 'Mine');
    await ui.click(within(dialog).getByRole('button', { name: 'Save task' }));
    await waitFor(() => expect(db.tasks[0]?.user_id).toBe(admin.id));
    view.unmount();

    const regular = makeSignedInUser();
    renderWorkspace({ user: regular, route: '/tasks/new' });
    const own = await drawer('New task');
    expect(within(own).queryByRole('combobox', { name: 'Assign to' })).not.toBeInTheDocument();
  });
});
