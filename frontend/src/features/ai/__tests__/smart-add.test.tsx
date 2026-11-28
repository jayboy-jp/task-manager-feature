import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http } from 'msw';
import { Route, Routes, useLocation } from 'react-router';
import { toast } from 'sonner';
import { TasksWorkspace } from '@/features/tasks/components/TasksWorkspace';
import { setViewport, makeSignedInUser } from '@/features/tasks/__tests__/helpers';
import { appEvents } from '@/lib/events';
import { db, envelope, problem } from '@/test/mocks/db';
import { aiHandlers, AI_CALLS_PER_HOUR, parseText } from '@/test/mocks/handlers/ai';
import { server } from '@/test/mocks/server';
import { renderWithProviders } from '@/test/test-utils';
import { SmartAddDialog } from '../SmartAddDialog';

function Where() {
  const { pathname, search } = useLocation();
  return <output data-testid="where">{pathname + search}</output>;
}

function renderSmartAdd() {
  const user = makeSignedInUser();
  setViewport(1400);
  renderWithProviders(
    <>
      <Routes>
        <Route path="/tasks/*" element={<TasksWorkspace scope="mine" />} />
      </Routes>
      <SmartAddDialog />
      <Where />
    </>,
    { user, route: '/tasks' },
  );
  return { user, ui: userEvent.setup() };
}

const open = () => act(() => appEvents.emit('smart-add:open'));
const dialog = () => screen.findByRole('dialog', { name: /Smart add/ });
const where = () => screen.getByTestId('where').textContent;

beforeEach(() => {
  vi.spyOn(toast, 'success').mockReturnValue('1');
});
afterEach(() => vi.restoreAllMocks());

describe('smart add dialog', () => {
  it('stays closed until the smart-add:open event', async () => {
    renderSmartAdd();
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    open();
    expect(await dialog()).toBeInTheDocument();
  });

  it('turns a sentence into an editable preview, and nothing is saved until Create task', async () => {
    const { user, ui } = renderSmartAdd();
    open();
    const box = await dialog();
    const create = within(box).getByRole('button', { name: 'Create preview' });
    expect(create).toBeDisabled();

    await ui.type(
      within(box).getByRole('textbox', { name: 'Describe your task' }),
      'Pay the electricity bill tomorrow, it is urgent',
    );
    await ui.click(create);

    expect(await within(box).findByText("Here's what we understood")).toBeInTheDocument();
    expect(within(box).getByText('Rule-based')).toBeInTheDocument();
    expect(within(box).getByText(/Parsed on this server/)).toBeInTheDocument();
    expect(within(box).getByText(/Claude isn't configured here/)).toBeInTheDocument();
    expect(within(box).getByRole('textbox', { name: 'Title' })).toHaveValue('Pay the electricity bill');
    expect(within(box).getByRole('combobox', { name: 'Priority' })).toHaveTextContent('Urgent');
    expect(within(box).getByRole('combobox', { name: /Category/ })).toHaveTextContent('Finance');
    expect(within(box).getByLabelText(/Due date/)).not.toHaveValue('');
    expect(db.tasks).toHaveLength(0);

    const title = within(box).getByRole('textbox', { name: 'Title' });
    await ui.clear(title);
    await ui.type(title, 'Pay electricity');
    await ui.click(within(box).getByRole('button', { name: 'Create task' }));

    await waitFor(() => expect(db.tasks).toHaveLength(1));
    expect(db.tasks[0]).toMatchObject({
      title: 'Pay electricity',
      priority: 'urgent',
      category: 'finance',
      status: 'todo',
      user_id: user.id,
    });
    expect(toast.success).toHaveBeenCalledWith(
      'Task created',
      expect.objectContaining({ action: expect.objectContaining({ label: 'View' }) }),
    );
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(await screen.findByText('Pay electricity')).toBeInTheDocument();
  });

  it('goes Back to the text, which is still there', async () => {
    const { ui } = renderSmartAdd();
    open();
    const box = await dialog();
    await ui.type(within(box).getByRole('textbox', { name: 'Describe your task' }), 'Buy milk tomorrow');
    await ui.click(within(box).getByRole('button', { name: 'Create preview' }));
    await ui.click(await within(box).findByRole('button', { name: 'Back' }));
    expect(within(box).getByRole('textbox', { name: 'Describe your task' })).toHaveValue('Buy milk tomorrow');
  });

  it('fills a quick example', async () => {
    const { ui } = renderSmartAdd();
    open();
    const box = await dialog();
    await ui.click(within(box).getByRole('button', { name: 'Buy groceries tomorrow evening' }));
    expect(within(box).getByRole('textbox', { name: 'Describe your task' })).toHaveValue(
      'Buy groceries tomorrow evening',
    );
  });

  it('hands the preview to the task editor with Open in editor', async () => {
    const { ui } = renderSmartAdd();
    open();
    const box = await dialog();
    await ui.type(
      within(box).getByRole('textbox', { name: 'Describe your task' }),
      'Call the dentist, high priority',
    );
    await ui.click(within(box).getByRole('button', { name: 'Create preview' }));
    await ui.click(await within(box).findByRole('button', { name: 'Open in editor' }));

    const drawer = await screen.findByRole('dialog', { name: 'New task' });
    expect(where()).toBe('/tasks/new');
    expect(within(drawer).getByRole('textbox', { name: 'Title' })).toHaveValue('Call the dentist');
    expect(within(drawer).getByRole('radio', { name: 'High' })).toBeChecked();
    expect(db.tasks).toHaveLength(0);
  });

  it('shows warnings and the Claude source with its privacy note', async () => {
    server.use(
      http.get('/api/ai/status', () =>
        envelope({ enabled: true, provider: 'claude', model: 'claude-opus-5-5' }),
      ),
      http.post('/api/ai/parse-task', () =>
        envelope({
          suggestion: {
            title: 'Pay rent',
            description: null,
            priority: 'high',
            category: 'finance',
            due_date: null,
            status: 'todo',
          },
          source: 'claude',
          model: 'claude-opus-5-5',
          warnings: ['The due date was ambiguous and was left empty.'],
        }),
      ),
    );
    const { ui } = renderSmartAdd();
    open();
    const box = await dialog();
    expect(await within(box).findByText(/sent to Claude \(Anthropic\)/)).toBeInTheDocument();
    await ui.type(within(box).getByRole('textbox', { name: 'Describe your task' }), 'pay rent soon');
    await ui.click(within(box).getByRole('button', { name: 'Create preview' }));
    expect(await within(box).findByText('Claude')).toBeInTheDocument();
    expect(within(box).getByText('The due date was ambiguous and was left empty.')).toBeInTheDocument();
    expect(within(box).queryByText(/isn't configured/)).not.toBeInTheDocument();
  });

  it('says so when no task can be found in the text', async () => {
    const { ui } = renderSmartAdd();
    open();
    const box = await dialog();
    await ui.type(within(box).getByRole('textbox', { name: 'Describe your task' }), '?!');
    await ui.click(within(box).getByRole('button', { name: 'Create preview' }));
    expect(await within(box).findByText(/couldn't find a task in that text/)).toBeInTheDocument();
  });

  it('offers Retry and Add manually when the AI is unavailable (503)', async () => {
    let fail = true;
    server.use(
      http.post('/api/ai/parse-task', () => (fail ? problem(503, 'ai_unavailable', 'Down') : undefined)),
    );
    const { ui } = renderSmartAdd();
    open();
    const box = await dialog();
    await ui.type(within(box).getByRole('textbox', { name: 'Describe your task' }), 'Buy milk tomorrow');
    await ui.click(within(box).getByRole('button', { name: 'Create preview' }));
    expect(await within(box).findByRole('alert')).toHaveTextContent("Smart add couldn't read that");

    fail = false;
    await ui.click(within(box).getByRole('button', { name: 'Retry' }));
    expect(await within(box).findByText("Here's what we understood")).toBeInTheDocument();
  });

  it('Add manually opens the empty task drawer', async () => {
    server.use(http.post('/api/ai/parse-task', () => problem(503, 'ai_unavailable', 'Down')));
    const { ui } = renderSmartAdd();
    open();
    const box = await dialog();
    await ui.type(within(box).getByRole('textbox', { name: 'Describe your task' }), 'Buy milk tomorrow');
    await ui.click(within(box).getByRole('button', { name: 'Create preview' }));
    await ui.click(await within(box).findByRole('button', { name: 'Add manually' }));
    expect(await screen.findByRole('dialog', { name: 'New task' })).toBeInTheDocument();
    expect(where()).toBe('/tasks/new');
  });

  it('tells the user when the hourly AI quota is used up (429)', async () => {
    server.use(
      http.post('/api/ai/parse-task', () =>
        problem(429, 'too_many_requests', 'Limit', undefined, { 'Retry-After': '1800' }),
      ),
    );
    const { ui } = renderSmartAdd();
    open();
    const box = await dialog();
    await ui.type(within(box).getByRole('textbox', { name: 'Describe your task' }), 'Buy milk tomorrow');
    await ui.click(within(box).getByRole('button', { name: 'Create preview' }));
    expect(await within(box).findByText(/Try again in 30 min, or add the task manually/)).toBeInTheDocument();
  });

  it('is disabled with an explanation when the provider is not configured', async () => {
    server.use(
      http.get('/api/ai/status', () => envelope({ enabled: false, provider: 'claude', model: null })),
    );
    const { ui } = renderSmartAdd();
    open();
    const box = await dialog();
    expect(await within(box).findByText("Smart add isn't available right now")).toBeInTheDocument();
    expect(within(box).getByRole('button', { name: 'Create preview' })).toBeDisabled();
    await ui.click(within(box).getByRole('button', { name: 'Add manually' }));
    expect(await screen.findByRole('dialog', { name: 'New task' })).toBeInTheDocument();
  });

  it('Escape while reading closes the dialog and starts fresh next time', async () => {
    server.use(
      http.post('/api/ai/parse-task', async () => {
        await new Promise((resolve) => setTimeout(resolve, 400));
        return undefined;
      }),
    );
    const { ui } = renderSmartAdd();
    open();
    const box = await dialog();
    await ui.type(within(box).getByRole('textbox', { name: 'Describe your task' }), 'Buy milk tomorrow');
    await ui.click(within(box).getByRole('button', { name: 'Create preview' }));
    expect(await within(box).findByText('Reading your note...')).toBeInTheDocument();
    await ui.keyboard('{Escape}');
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());

    open();
    expect(await within(await dialog()).findByRole('textbox', { name: 'Describe your task' })).toHaveValue(
      '',
    );
    expect(db.tasks).toHaveLength(0);
  });
});

describe('mock rule engine', () => {
  it('resolves relative dates against the given day', () => {
    // 2026-11-27 is a Friday.
    expect(parseText('Call mom tomorrow', '2026-11-27').due_date).toBe('2026-11-28');
    expect(parseText('Submit report friday', '2026-11-27').due_date).toBe('2026-12-04');
    expect(parseText('Submit report in 3 days', '2026-11-27').due_date).toBe('2026-11-30');
    expect(parseText('Buy milk', '2026-11-27').due_date).toBeNull();
  });

  it('answers 429 once the hourly quota is used up', async () => {
    const user = makeSignedInUser();
    expect(aiHandlers).toHaveLength(3);
    for (let i = 0; i < AI_CALLS_PER_HOUR; i += 1) {
      const response = await fetch('/api/ai/suggest', {
        method: 'POST',
        headers: { Authorization: `Bearer mock-access-${user.id}`, 'Content-Type': 'application/json' },
        body: JSON.stringify({ title: 'Buy milk' }),
      });
      expect(response.status).toBe(200);
    }
    const limited = await fetch('/api/ai/suggest', {
      method: 'POST',
      headers: { Authorization: `Bearer mock-access-${user.id}`, 'Content-Type': 'application/json' },
      body: JSON.stringify({ title: 'Buy milk' }),
    });
    expect(limited.status).toBe(429);
    expect(limited.headers.get('Retry-After')).toBe('1800');
  });
});
