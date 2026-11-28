import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http } from 'msw';
import { toast } from 'sonner';
import { addTask, addUser, db, problem } from '@/test/mocks/db';
import { server } from '@/test/mocks/server';
import { currentUrl, makeSignedInUser, renderWorkspace, seedTasks } from './helpers';

beforeEach(() => {
  vi.spyOn(toast, 'success').mockReturnValue('1');
  vi.spyOn(toast, 'error').mockReturnValue('1');
});
afterEach(() => vi.restoreAllMocks());

const rowFor = (title: string) => screen.getByRole('row', { name: new RegExp(title) });

describe('tasks list', () => {
  it('shows a skeleton, then the rows with their badges and the total', async () => {
    const user = makeSignedInUser();
    addTask({
      title: 'Prepare quarterly report',
      description: 'Include the churn analysis',
      user_id: user.id,
      priority: 'high',
      category: 'work',
    });
    renderWorkspace({ user });

    expect(screen.getByRole('status', { name: 'Loading tasks' })).toBeInTheDocument();
    const row = await screen.findByRole('row', { name: /Prepare quarterly report/ });
    expect(within(row).getByText('High')).toBeInTheDocument();
    expect(within(row).getByText('Work')).toBeInTheDocument();
    expect(within(row).getByText('Include the churn analysis')).toBeInTheDocument();
    expect(screen.getByRole('heading', { level: 1, name: /Tasks/ })).toHaveTextContent('1 task');
  });

  it('only lists the signed-in user tasks', async () => {
    const user = makeSignedInUser();
    const other = addUser({ name: 'Other', email: 'other@example.com' });
    addTask({ title: 'Mine', user_id: user.id });
    addTask({ title: 'Theirs', user_id: other.id });
    renderWorkspace({ user });
    await screen.findByText('Mine');
    expect(screen.queryByText('Theirs')).not.toBeInTheDocument();
  });

  it('invites a first task when there are none, and the button opens the drawer route', async () => {
    const user = makeSignedInUser();
    const ui = userEvent.setup();
    renderWorkspace({ user });
    expect(await screen.findByText('No tasks yet')).toBeInTheDocument();
    await ui.click(screen.getByRole('button', { name: 'New task' }));
    expect(currentUrl()).toBe('/tasks/new');
    expect(await screen.findByRole('dialog', { name: 'New task' })).toBeInTheDocument();
  });

  it('explains an empty result and Clear filters restores the list', async () => {
    const user = makeSignedInUser();
    addTask({ title: 'Buy milk', user_id: user.id });
    const ui = userEvent.setup();
    renderWorkspace({ user, route: '/tasks?q=zzz&sort=title' });
    expect(await screen.findByText('No tasks match these filters.')).toBeInTheDocument();
    await ui.click(screen.getAllByRole('button', { name: 'Clear filters' })[0]!);
    expect(await screen.findByText('Buy milk')).toBeInTheDocument();
    expect(currentUrl()).toBe('/tasks?sort=title');
  });

  it('shows an error state and retries', async () => {
    const user = makeSignedInUser();
    addTask({ title: 'Buy milk', user_id: user.id });
    let fail = true;
    server.use(http.get('/api/tasks', () => (fail ? problem(500, 'internal_error', 'Boom') : undefined)));
    const ui = userEvent.setup();
    renderWorkspace({ user });
    expect(await screen.findByRole('alert')).toHaveTextContent('Something went wrong on our side');
    fail = false;
    await ui.click(screen.getByRole('button', { name: 'Retry' }));
    expect(await screen.findByText('Buy milk')).toBeInTheDocument();
  });

  it('becomes a card list on a phone', async () => {
    const user = makeSignedInUser();
    addTask({ title: 'Buy milk', user_id: user.id });
    renderWorkspace({ user, width: 420 });
    await screen.findByText('Buy milk');
    expect(screen.queryByRole('table')).not.toBeInTheDocument();
    expect(screen.getAllByRole('listitem').length).toBeGreaterThan(0);
    expect(screen.queryByRole('radiogroup', { name: 'View' })).not.toBeInTheDocument();
  });
});

describe('filters and the URL', () => {
  it('status tabs show counts from the server, filter the list and write the URL', async () => {
    const user = makeSignedInUser();
    seedTasks(user.id, 3, { status: 'todo' });
    seedTasks(user.id, 2, { status: 'done' });
    const ui = userEvent.setup();
    renderWorkspace({ user });

    const tabs = await screen.findByRole('group', { name: 'Filter by status' });
    await waitFor(() => expect(within(tabs).getByRole('button', { name: /^All/ })).toHaveTextContent('5'));
    expect(within(tabs).getByRole('button', { name: /^Done/ })).toHaveTextContent('2');

    await ui.click(within(tabs).getByRole('button', { name: /^Done/ }));
    expect(currentUrl()).toBe('/tasks?status=done');
    await waitFor(() => expect(screen.getAllByRole('row')).toHaveLength(3)); // header + 2
    // The counts honour every filter except the status one, so the other tabs keep their numbers.
    expect(within(tabs).getByRole('button', { name: /^To do/ })).toHaveTextContent('3');
  });

  it('keeps a filter picked while the search is still debouncing', async () => {
    const user = makeSignedInUser();
    addTask({ title: 'Buy milk', user_id: user.id, status: 'done' });
    const ui = userEvent.setup();
    renderWorkspace({ user });
    const tabs = await screen.findByRole('group', { name: 'Filter by status' });

    await ui.type(screen.getByRole('textbox', { name: 'Search tasks' }), 'milk');
    await ui.click(within(tabs).getByRole('button', { name: /^Done/ }));

    await waitFor(() => expect(currentUrl()).toBe('/tasks?q=milk&status=done'));
  });

  it('debounces the search, highlights matches and clears with Escape', async () => {
    const user = makeSignedInUser();
    addTask({ title: 'Renew passport', user_id: user.id });
    addTask({ title: 'Buy milk', user_id: user.id });
    const ui = userEvent.setup();
    renderWorkspace({ user });
    await screen.findByText('Buy milk');

    const box = screen.getByRole('textbox', { name: 'Search tasks' });
    await ui.type(box, 'pass');
    expect(currentUrl()).toBe('/tasks'); // not yet: still within the debounce window
    await waitFor(() => expect(currentUrl()).toBe('/tasks?q=pass'));
    await waitFor(() => expect(screen.queryByText('Buy milk')).not.toBeInTheDocument());
    expect(screen.getByText('pass', { selector: 'mark' })).toBeInTheDocument();

    await ui.keyboard('{Escape}');
    await waitFor(() => expect(currentUrl()).toBe('/tasks'));
    expect(await screen.findByText('Buy milk')).toBeInTheDocument();
  });

  it('reads a shared link: filters, sort and chips come from the URL', async () => {
    const user = makeSignedInUser();
    addTask({ title: 'Zebra', user_id: user.id, priority: 'high' });
    addTask({ title: 'Apple', user_id: user.id, priority: 'high' });
    addTask({ title: 'Mango', user_id: user.id, priority: 'low' });
    renderWorkspace({ user, route: '/tasks?priority=high&sort=title&order=asc' });
    await screen.findByText('Apple');
    const names = screen.getAllByRole('link').map((link) => link.textContent);
    expect(names).toEqual(['Apple', 'Zebra']);
    expect(screen.getByRole('list', { name: 'Active filters' })).toHaveTextContent('Priority: High');
  });

  it('removing a chip updates the URL', async () => {
    const user = makeSignedInUser();
    addTask({ title: 'Apple', user_id: user.id, priority: 'high' });
    const ui = userEvent.setup();
    renderWorkspace({ user, route: '/tasks?priority=high&due=today' });
    await ui.click(await screen.findByRole('button', { name: 'Remove filter Priority: High' }));
    expect(currentUrl()).toBe('/tasks?due=today');
  });

  it('paginates with the range text and the page size selector', async () => {
    const user = makeSignedInUser();
    seedTasks(user.id, 25);
    const ui = userEvent.setup();
    renderWorkspace({ user });
    expect(await screen.findByText('1–20 of 25')).toBeInTheDocument();
    await ui.click(screen.getByRole('button', { name: 'Next' }));
    expect(currentUrl()).toBe('/tasks?page=2');
    expect(await screen.findByText('21–25 of 25')).toBeInTheDocument();
    expect(screen.getAllByRole('row')).toHaveLength(6);
  });

  it('goes back a page when the current one no longer exists', async () => {
    const user = makeSignedInUser();
    seedTasks(user.id, 3);
    renderWorkspace({ user, route: '/tasks?page=9' });
    await waitFor(() => expect(currentUrl()).toBe('/tasks'));
    expect(await screen.findByText('Task 03')).toBeInTheDocument();
  });
});

describe('responsive toolbar', () => {
  it('folds the filters into a popover below 1280 px, with a count of the active ones', async () => {
    const user = makeSignedInUser();
    addTask({ title: 'Apple', user_id: user.id, priority: 'high' });
    const ui = userEvent.setup();
    renderWorkspace({ user, width: 1000, route: '/tasks?priority=high' });
    await screen.findByText('Apple');
    const button = screen.getByRole('button', { name: /^Filters/ });
    expect(within(button).getByLabelText('1 active')).toBeInTheDocument();
    expect(screen.queryByRole('combobox', { name: 'Due date' })).not.toBeInTheDocument();

    await ui.click(button);
    expect(await screen.findByRole('combobox', { name: 'Due date' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: /^Priority: High/ })).toBeInTheDocument();
  });
});

describe('role-driven UI', () => {
  it('a regular user never sees the owner column or filter', async () => {
    const user = makeSignedInUser();
    addTask({ title: 'Mine', user_id: user.id });
    renderWorkspace({ user });
    await screen.findByText('Mine');
    expect(screen.queryByRole('columnheader', { name: 'Owner' })).not.toBeInTheDocument();
    expect(screen.queryByRole('combobox', { name: 'Owner' })).not.toBeInTheDocument();
  });

  it('an admin on their own list has no owner column either', async () => {
    const admin = makeSignedInUser({ role: 'admin' });
    addTask({ title: 'Mine', user_id: admin.id });
    renderWorkspace({ user: admin });
    await screen.findByText('Mine');
    expect(screen.queryByRole('columnheader', { name: 'Owner' })).not.toBeInTheDocument();
  });

  it('the admin scope shows everyone, the owner column, the filter and the audit notice', async () => {
    const admin = makeSignedInUser({ role: 'admin', name: 'Ada Admin' });
    const jane = addUser({ name: 'Jane Doe', email: 'jane@example.com' });
    addTask({ title: 'Admin task', user_id: admin.id });
    addTask({ title: 'Jane task', user_id: jane.id });
    const ui = userEvent.setup();
    renderWorkspace({ user: admin, route: '/admin/tasks' });

    expect(await screen.findByText('Jane task')).toBeInTheDocument();
    expect(screen.getByRole('heading', { level: 1, name: /All tasks/ })).toBeInTheDocument();
    expect(screen.getByText(/recorded in the audit log/)).toBeInTheDocument();
    expect(screen.getByRole('columnheader', { name: 'Owner' })).toBeInTheDocument();

    await ui.click(screen.getByRole('combobox', { name: 'Owner' }));
    await ui.click(await screen.findByRole('option', { name: 'Jane Doe' }));
    expect(currentUrl()).toBe(`/admin/tasks?owner_id=${jane.id}`);
    await waitFor(() => expect(screen.queryByText('Admin task')).not.toBeInTheDocument());
    expect(screen.getByText('Jane task')).toBeInTheDocument();
  });

  it('clicking an owner name filters to that owner', async () => {
    const admin = makeSignedInUser({ role: 'admin' });
    const jane = addUser({ name: 'Jane Doe', email: 'jane@example.com' });
    addTask({ title: 'Jane task', user_id: jane.id });
    addTask({ title: 'Admin task', user_id: admin.id });
    const ui = userEvent.setup();
    renderWorkspace({ user: admin, route: '/admin/tasks' });
    await ui.click(await screen.findByRole('button', { name: 'Show only tasks owned by Jane Doe' }));
    expect(currentUrl()).toBe(`/admin/tasks?owner_id=${jane.id}`);
  });
});

describe('quick status change', () => {
  it('updates optimistically, saves and offers Undo', async () => {
    const user = makeSignedInUser();
    const task = addTask({ title: 'Buy milk', user_id: user.id });
    const ui = userEvent.setup();
    renderWorkspace({ user });
    await ui.click(await screen.findByRole('button', { name: 'Status: To do. Change status' }));
    await ui.click(await screen.findByRole('menuitemradio', { name: 'Done' }));

    expect(await screen.findByRole('button', { name: 'Status: Done. Change status' })).toBeInTheDocument();
    await waitFor(() => expect(db.tasks.find((t) => t.id === task.id)?.status).toBe('done'));
    expect(toast.success).toHaveBeenCalledWith(
      'Moved to Done',
      expect.objectContaining({ action: expect.anything() }),
    );
  });

  it('rolls back and says so when the server refuses', async () => {
    const user = makeSignedInUser();
    addTask({ title: 'Buy milk', user_id: user.id });
    server.use(http.patch('/api/tasks/:id', () => problem(500, 'internal_error', 'Boom')));
    const ui = userEvent.setup();
    renderWorkspace({ user });
    await ui.click(await screen.findByRole('button', { name: 'Status: To do. Change status' }));
    await ui.click(await screen.findByRole('menuitemradio', { name: 'Done' }));

    await waitFor(() =>
      expect(toast.error).toHaveBeenCalledWith(
        "Couldn't save that change. We restored the previous version.",
      ),
    );
    expect(await screen.findByRole('button', { name: 'Status: To do. Change status' })).toBeInTheDocument();
  });
});

describe('delete', () => {
  it('asks first, then deletes and confirms with a toast', async () => {
    const user = makeSignedInUser();
    addTask({ title: 'Buy milk', user_id: user.id });
    const ui = userEvent.setup();
    renderWorkspace({ user });
    await screen.findByText('Buy milk');
    await ui.click(screen.getByRole('button', { name: 'Actions for Buy milk' }));
    await ui.click(await screen.findByRole('menuitem', { name: 'Delete' }));

    const dialog = await screen.findByRole('alertdialog', { name: 'Delete "Buy milk"?' });
    expect(db.tasks).toHaveLength(1);
    await ui.click(within(dialog).getByRole('button', { name: 'Delete' }));

    await waitFor(() => expect(db.tasks).toHaveLength(0));
    expect(toast.success).toHaveBeenCalledWith('Task deleted');
    expect(await screen.findByText('No tasks yet')).toBeInTheDocument();
  });

  it('keeps the task when the confirmation is cancelled', async () => {
    const user = makeSignedInUser();
    addTask({ title: 'Buy milk', user_id: user.id });
    const ui = userEvent.setup();
    renderWorkspace({ user });
    await ui.click(await screen.findByRole('button', { name: 'Actions for Buy milk' }));
    await ui.click(await screen.findByRole('menuitem', { name: 'Delete' }));
    await ui.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Cancel' }));
    expect(db.tasks).toHaveLength(1);
    expect(rowFor('Buy milk')).toBeInTheDocument();
  });
});

describe('board', () => {
  it('shows the three columns with counts and moves a card through the Move to menu', async () => {
    const user = makeSignedInUser();
    const task = addTask({ title: 'Buy milk', user_id: user.id });
    addTask({ title: 'Write report', user_id: user.id, status: 'in-progress' });
    const ui = userEvent.setup();
    renderWorkspace({ user, route: '/tasks?view=board' });

    const todo = await screen.findByRole('region', { name: 'To do, 1 tasks' });
    const done = screen.getByRole('region', { name: /^Done/ });
    expect(within(todo).getByText('Buy milk')).toBeInTheDocument();
    expect(screen.getByRole('region', { name: 'In progress, 1 tasks' })).toBeInTheDocument();
    expect(within(done).getByText('No tasks here')).toBeInTheDocument();

    await ui.click(within(todo).getByRole('button', { name: 'Actions for Buy milk' }));
    await ui.click(await screen.findByRole('menuitem', { name: 'Done' }));

    await waitFor(() =>
      expect(within(screen.getByRole('region', { name: /^Done/ })).getByText('Buy milk')).toBeInTheDocument(),
    );
    await waitFor(() => expect(db.tasks.find((t) => t.id === task.id)?.status).toBe('done'));
    expect(
      within(screen.getByRole('region', { name: /^To do/ })).queryByText('Buy milk'),
    ).not.toBeInTheDocument();
  });

  it('rolls a failed move back and tells the user', async () => {
    const user = makeSignedInUser();
    addTask({ title: 'Buy milk', user_id: user.id });
    server.use(http.patch('/api/tasks/:id', () => problem(500, 'internal_error', 'Boom')));
    const ui = userEvent.setup();
    renderWorkspace({ user, route: '/tasks?view=board' });
    await ui.click(await screen.findByRole('button', { name: 'Actions for Buy milk' }));
    await ui.click(await screen.findByRole('menuitem', { name: 'In progress' }));

    await waitFor(() => expect(toast.error).toHaveBeenCalled());
    expect(
      await within(await screen.findByRole('region', { name: /^To do/ })).findByText('Buy milk'),
    ).toBeInTheDocument();
  });

  it('describes keyboard dragging to screen readers and labels every drag handle', async () => {
    const user = makeSignedInUser();
    addTask({ title: 'Buy milk', user_id: user.id });
    renderWorkspace({ user, route: '/tasks?view=board' });
    expect(await screen.findByRole('button', { name: 'Drag Buy milk' })).toBeInTheDocument();
    expect(document.body).toHaveTextContent(/press space or enter/);
  });

  it('a column plus button opens the drawer with that status', async () => {
    const user = makeSignedInUser();
    const ui = userEvent.setup();
    renderWorkspace({ user, route: '/tasks?view=board' });
    await ui.click(await screen.findByRole('button', { name: 'Add a task to In progress' }));
    expect(currentUrl()).toBe('/tasks/new?view=board');
    const dialog = await screen.findByRole('dialog', { name: 'New task' });
    expect(within(dialog).getByRole('radio', { name: 'In progress' })).toBeChecked();
  });

  it('switches view from the header and offers no board on a phone', async () => {
    const user = makeSignedInUser();
    addTask({ title: 'Buy milk', user_id: user.id });
    const ui = userEvent.setup();
    const view = renderWorkspace({ user });
    await ui.click(await screen.findByRole('radio', { name: 'Board' }));
    expect(currentUrl()).toBe('/tasks?view=board');
    expect(await screen.findByRole('region', { name: /^To do/ })).toBeInTheDocument();
    view.unmount();

    renderWorkspace({ user, route: '/tasks?view=board', width: 420 });
    await screen.findByText('Buy milk');
    expect(screen.queryByRole('region', { name: /^To do/ })).not.toBeInTheDocument();
  });

  it('loads more cards in a column', async () => {
    const user = makeSignedInUser();
    seedTasks(user.id, 23);
    const ui = userEvent.setup();
    renderWorkspace({ user, route: '/tasks?view=board' });
    const todo = await screen.findByRole('region', { name: 'To do, 23 tasks' });
    await within(todo).findByText('Task 23');
    expect(within(todo).getAllByRole('listitem')).toHaveLength(20);
    await ui.click(within(todo).getByRole('button', { name: 'Show more' }));
    await waitFor(() => expect(within(todo).getAllByRole('listitem')).toHaveLength(23));
  });
});
