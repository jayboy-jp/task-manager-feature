import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { Route, Routes, useLocation } from 'react-router';
import { appEvents } from '@/lib/events';
import { setAccessToken } from '@/lib/api-client';
import { addTask, addUser, db, envelope, resetDb, seedDemo, toPublicUser } from '@/test/mocks/db';
import { server } from '@/test/mocks/server';
import { renderWithProviders } from '@/test/test-utils';
import { niceMax } from '../components/DailyChart';
import { addDays, toLocalIsoDate } from '../lib/dates';
import DashboardPage from '../pages/DashboardPage';

const day = (offset: number) => addDays(toLocalIsoDate(new Date()), offset);

/** GET /api/tasks stand-in (the real handler belongs to the tasks feature): filters and sorts the way the dashboard asks. */
function useTaskListHandler() {
  server.use(
    http.get('/api/tasks', ({ request }) => {
      const url = new URL(request.url);
      const scope = url.searchParams.get('scope');
      const statuses = url.searchParams.get('status')?.split(',');
      const me = Number(/mock-access-(\d+)/.exec(request.headers.get('Authorization') ?? '')?.[1]);
      let tasks = scope === 'all' ? [...db.tasks] : db.tasks.filter((t) => t.user_id === me);
      if (statuses) tasks = tasks.filter((t) => statuses.includes(t.status));
      const sort = url.searchParams.get('sort');
      if (sort === 'due_date') {
        tasks.sort((a, b) => (a.due_date ?? '9999').localeCompare(b.due_date ?? '9999'));
      } else if (sort === 'updated_at') {
        tasks.sort((a, b) => b.updated_at.localeCompare(a.updated_at));
      }
      const perPage = Number(url.searchParams.get('per_page') ?? 20);
      return HttpResponse.json({
        data: tasks.slice(0, perPage),
        meta: { page: 1, per_page: perPage, total: tasks.length, total_pages: 1 },
      });
    }),
  );
}

function Where() {
  const { pathname, search } = useLocation();
  return <p data-testid="where">{pathname + search}</p>;
}

function renderDashboard(email: string, route = '/dashboard') {
  const row = db.users.find((u) => u.email === email)!;
  setAccessToken(`mock-access-${row.id}`);
  renderWithProviders(
    <>
      <Routes>
        <Route path="/dashboard" element={<DashboardPage />} />
        <Route path="*" element={null} />
      </Routes>
      <Where />
    </>,
    { route, user: toPublicUser(row) },
  );
}

beforeEach(() => {
  seedDemo();
  useTaskListHandler();
});

describe('DashboardPage', () => {
  it('greets the user and shows skeletons, then the four tiles', async () => {
    renderDashboard('user@example.com');
    expect(
      screen.getByRole('heading', { level: 1, name: /^Good (morning|afternoon|evening), Demo$/ }),
    ).toBeInTheDocument();
    // user@example.com: 3 open (1 in progress), 1 done, 1 overdue, 1 due this week
    const open = await screen.findByRole('link', { name: /^Open/ });
    expect(open).toHaveTextContent('3');
    expect(open).toHaveTextContent('1 in progress');
    expect(open).toHaveAttribute('href', '/tasks?status=todo%2Cin-progress');
    expect(screen.getByRole('link', { name: /^Overdue/ })).toHaveTextContent('1');
    expect(screen.getByRole('link', { name: /^Overdue/ })).toHaveAttribute('href', '/tasks?due=overdue');
    expect(screen.getByRole('link', { name: /^Due today/ })).toHaveAttribute('href', '/tasks?due=today');
    const completion = screen.getByRole('link', { name: /^Completion/ });
    expect(completion).toHaveTextContent('25%');
    expect(completion).toHaveTextContent('1 of 4 done');
  });

  it('shows the status distribution, the priority breakdown and the 14-day chart with table twins', async () => {
    const user = userEvent.setup();
    renderDashboard('user@example.com');
    const status = await screen.findByRole('region', { name: 'Status' });
    expect(within(status).getByRole('link', { name: /To do: 2 \(50%\)/ })).toHaveAttribute(
      'href',
      '/tasks?status=todo',
    );
    const priority = screen.getByRole('region', { name: 'Priority' });
    expect(within(priority).getByRole('link', { name: /Urgent\s*1\s*tasks/ })).toHaveAttribute(
      'href',
      '/tasks?priority=urgent',
    );
    const chart = screen.getByRole('region', { name: 'Completed per day' });
    expect(within(chart).getAllByRole('button', { name: / completed$/ })).toHaveLength(14);

    await user.click(within(chart).getByRole('button', { name: 'View as table' }));
    const table = within(chart).getByRole('table', { name: 'Completed per day' });
    expect(within(table).getAllByRole('row')).toHaveLength(15);
    expect(within(table).getByRole('row', { name: new RegExp(`${day(-1)}.*1`) })).toBeInTheDocument();
  });

  it('lists what is due soon with overdue first, and what changed recently', async () => {
    renderDashboard('user@example.com');
    const due = await screen.findByRole('region', { name: 'Due soon' });
    await within(due).findByText('Book dentist appointment');
    const items = within(due).getAllByRole('link');
    // the overdue dentist task sorts before the report due in 2 days
    const rows = items.filter((link) => link.getAttribute('href')?.match(/^\/tasks\/\d+$/));
    expect(rows.map((r) => r.textContent)).toEqual([
      expect.stringContaining('Book dentist appointment'),
      expect.stringContaining('Prepare quarterly report'),
    ]);
    expect(rows[0]).toHaveTextContent('Overdue');
    expect(within(due).getByRole('link', { name: 'View all' })).toHaveAttribute('href', '/tasks?due=week');
    const recent = screen.getByRole('region', { name: 'Recently updated' });
    expect(await within(recent).findByText('Buy groceries')).toBeInTheDocument();
  });

  it('shows the empty state with both create actions when there are no tasks', async () => {
    const user = userEvent.setup();
    db.tasks = [];
    const created: string[] = [];
    const offNew = appEvents.on('task:new', () => created.push('task'));
    const offSmart = appEvents.on('smart-add:open', () => created.push('smart'));
    renderDashboard('user@example.com');
    expect(await screen.findByRole('heading', { name: 'Nothing here yet' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /^Open/ })).toHaveTextContent('0');
    await user.click(screen.getByRole('button', { name: 'New task' }));
    await user.click(screen.getByRole('button', { name: 'Smart add' }));
    expect(created).toEqual(['task', 'smart']);
    offNew();
    offSmart();
  });

  it('gives each failing section its own error with Retry', async () => {
    const user = userEvent.setup();
    let failing = true;
    server.use(
      http.get('/api/tasks/stats', () =>
        failing
          ? HttpResponse.json(
              { error: { code: 'internal_error', message: 'boom', request_id: 'req_1' } },
              { status: 500 },
            )
          : envelope({
              total: 0,
              by_status: { todo: 0, 'in-progress': 0, done: 0 },
              by_priority: { low: 0, medium: 0, high: 0, urgent: 0 },
              overdue: 0,
              due_today: 0,
              due_this_week: 0,
              completed_per_day: [],
              completion_rate: 0,
            }),
      ),
    );
    renderDashboard('user@example.com');
    const alert = await screen.findByRole('alert');
    expect(alert).toHaveTextContent("We couldn't load your numbers");
    expect(alert).toHaveTextContent('Reference: req_1');
    failing = false;
    await user.click(within(alert).getByRole('button', { name: 'Retry' }));
    expect(await screen.findByRole('heading', { name: 'Nothing here yet' })).toBeInTheDocument();
  });

  it('keeps the lists usable when only one of them fails', async () => {
    server.use(
      http.get('/api/tasks', () =>
        HttpResponse.json({ error: { code: 'internal_error', message: 'x' } }, { status: 500 }),
      ),
    );
    renderDashboard('user@example.com');
    expect(await screen.findByRole('link', { name: /^Open/ })).toBeInTheDocument();
    const due = screen.getByRole('region', { name: 'Due soon' });
    expect(await within(due).findByRole('alert')).toHaveTextContent('Retry');
  });
});

describe('DashboardPage scope switch', () => {
  it('is only offered to admins', async () => {
    renderDashboard('user@example.com');
    await screen.findByRole('link', { name: /^Open/ });
    expect(screen.queryByRole('radiogroup', { name: 'Whose tasks' })).not.toBeInTheDocument();
  });

  it('ignores ?scope=all for a regular user (the API would answer 403)', async () => {
    renderDashboard('user@example.com', '/dashboard?scope=all');
    const open = await screen.findByRole('link', { name: /^Open/ });
    expect(open).toHaveAttribute('href', '/tasks?status=todo%2Cin-progress');
    expect(open).toHaveTextContent('3');
  });

  it('switches an admin between Mine and Everyone, scoping every widget and link', async () => {
    const user = userEvent.setup();
    renderDashboard('admin@example.com');
    const open = await screen.findByRole('link', { name: /^Open/ });
    expect(open).toHaveTextContent('1'); // only the admin's own task
    // State the intent instead of leaning on seed-order ties: Jane's task is the one touched most recently, so it
    // heads the "Recently updated" list whatever the order the demo tasks were created in.
    const janes = db.tasks.find((t) => t.owner.name === 'Jane Doe');
    expect(janes).toBeDefined();
    janes!.updated_at = new Date().toISOString();
    await user.click(screen.getByRole('radio', { name: 'Everyone' }));
    await waitFor(() => expect(screen.getByTestId('where')).toHaveTextContent('/dashboard?scope=all'));
    await waitFor(() => expect(screen.getByRole('link', { name: /^Open/ })).toHaveTextContent('5'));
    expect(screen.getByRole('link', { name: /^Open/ })).toHaveAttribute(
      'href',
      '/admin/tasks?status=todo%2Cin-progress',
    );
    // the lists name the owner now
    const recent = screen.getByRole('region', { name: 'Recently updated' });
    expect(await within(recent).findByText('Jane Doe')).toBeInTheDocument();
    await user.click(screen.getByRole('radio', { name: 'Mine' }));
    await waitFor(() => expect(screen.getByRole('link', { name: /^Open/ })).toHaveTextContent('1'));
  });
});

describe('niceMax', () => {
  it('rounds the chart maximum up to a clean tick', () => {
    expect([0, 3, 5, 7, 12, 23, 41, 130].map(niceMax)).toEqual([4, 4, 5, 10, 20, 40, 50, 200]);
  });
});

describe('dashboard helpers sanity', () => {
  it('creates tasks completed today in the right column of the chart', async () => {
    resetDb();
    const owner = addUser({ name: 'Solo Tester', email: 'solo@example.com' });
    addTask({ title: 'Ship it', user_id: owner.id, status: 'done', completed_at: new Date().toISOString() });
    renderDashboard('solo@example.com');
    const chart = await screen.findByRole('region', { name: 'Completed per day' });
    const buttons = within(chart).getAllByRole('button', { name: /completed$/ });
    expect(buttons.at(-1)).toHaveAccessibleName(/: 1 completed$/);
  });
});
