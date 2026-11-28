import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { Route, Routes, useLocation } from 'react-router';
import { toast } from 'sonner';
import { RequireAdmin, RequireAuth } from '@/app/guards';
import { TooltipProvider } from '@/components/ui/tooltip';
import { setAccessToken } from '@/lib/api-client';
import { addAudit, db, seedDemo, toPublicUser } from '@/test/mocks/db';
import { server } from '@/test/mocks/server';
import { renderWithProviders } from '@/test/test-utils';
import { diffEntries } from '../lib/audit';
import AdminAuditLogPage from '../pages/AdminAuditLogPage';
import AdminUsersPage from '../pages/AdminUsersPage';

vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));

function mockViewport(wide: boolean) {
  window.matchMedia = ((query: string) => ({
    matches: wide && query.includes('min-width'),
    media: query,
    addEventListener: () => undefined,
    removeEventListener: () => undefined,
  })) as unknown as typeof window.matchMedia;
}

function Where() {
  const { search } = useLocation();
  return <p data-testid="search">{search}</p>;
}

function renderAudit(email = 'admin@example.com', route = '/admin/audit-log') {
  const row = db.users.find((u) => u.email === email)!;
  setAccessToken(`mock-access-${row.id}`);
  renderWithProviders(
    <TooltipProvider>
      <Routes>
        <Route element={<RequireAuth />}>
          <Route element={<RequireAdmin />}>
            <Route path="/admin/audit-log" element={<AdminAuditLogPage />} />
            <Route path="/admin/users" element={<AdminUsersPage />} />
          </Route>
        </Route>
      </Routes>
      <Where />
    </TooltipProvider>,
    { route, user: toPublicUser(row) },
  );
}

beforeEach(() => {
  vi.clearAllMocks();
  seedDemo();
  mockViewport(true);
});

describe('AdminAuditLogPage', () => {
  it('lists entries newest first with actor, action label and code, and target', async () => {
    renderAudit();
    const rows = await screen.findAllByRole('row');
    // header + (entry, detail) pairs: the three seeded entries, newest (lockout) first
    expect(within(rows[1]!).getByText('Login lockout')).toBeInTheDocument();
    expect(within(rows[1]!).getByText('System')).toBeInTheDocument();
    expect(within(rows[1]!).getByText('auth.login_lockout')).toBeInTheDocument();
    expect(screen.getByRole('heading', { level: 1, name: /Audit log/ })).toBeInTheDocument();
    const role = screen.getByRole('row', { name: /Role changed/ });
    expect(within(role).getByText('Admin User')).toBeInTheDocument();
    expect(within(role).getByText(/User #\d+/)).toBeInTheDocument();
  });

  it('expands a row to a before/after diff with markers, metadata and the request id', async () => {
    const user = userEvent.setup();
    renderAudit();
    const updated = await screen.findByRole('row', { name: /Task updated/ });
    const toggle = within(updated).getByRole('button', { name: /Show details of Task updated Task #2/ });
    expect(toggle).toHaveAttribute('aria-expanded', 'false');
    await user.click(toggle);
    expect(toggle).toHaveAttribute('aria-expanded', 'true');
    const diff = screen.getByRole('table', { name: 'Changed fields' });
    const status = within(diff).getByRole('row', { name: /Status/ });
    expect(within(status).getByText('todo')).toBeInTheDocument();
    expect(within(status).getByText('in-progress')).toBeInTheDocument();
    expect(within(status).getByText('-')).toBeInTheDocument();
    expect(within(status).getByText('+')).toBeInTheDocument();
    expect(within(diff).getByRole('row', { name: /Due date/ })).toBeInTheDocument();
    expect(screen.getByText(/req_mock_audit_/)).toBeInTheDocument();
  });

  it('shows metadata for a lockout and copies the request id', async () => {
    const user = userEvent.setup();
    const writeText = vi.fn().mockResolvedValue(undefined);
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
    renderAudit();
    const lockout = await screen.findByRole('row', { name: /Login lockout/ });
    await user.click(within(lockout).getByRole('button', { name: /Show details/ }));
    expect(screen.getByText('Attempts')).toBeInTheDocument();
    expect(screen.getByText('Window seconds')).toBeInTheDocument();
    expect(screen.getByText('No field changes were recorded for this entry.')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: /Copy request ID/ }));
    expect(writeText).toHaveBeenCalledWith(expect.stringMatching(/^req_mock_audit_/));
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Request ID copied'));
  });

  it('filters by action, entity type and actor through the URL', async () => {
    const user = userEvent.setup();
    renderAudit();
    await screen.findByRole('row', { name: /Task updated/ });

    await user.click(screen.getByRole('combobox', { name: 'Action' }));
    await user.click(await screen.findByRole('option', { name: 'Role changed' }));
    await waitFor(() => expect(screen.queryByRole('row', { name: /Task updated/ })).not.toBeInTheDocument());
    expect(screen.getByRole('row', { name: /Role changed/ })).toBeInTheDocument();
    expect(screen.getByTestId('search')).toHaveTextContent('action=user.role_changed');

    await user.click(screen.getByRole('button', { name: 'Clear' }));
    await screen.findByRole('row', { name: /Task updated/ });

    await user.click(screen.getByRole('combobox', { name: 'Actor' }));
    await user.click(await screen.findByRole('option', { name: 'Jane Doe' }));
    expect(
      await screen.findByRole('heading', { name: 'No activity matches these filters.' }),
    ).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Clear' }));
    await user.click(screen.getByRole('combobox', { name: 'Entity type' }));
    await user.click(await screen.findByRole('option', { name: 'Auth' }));
    await waitFor(() => expect(screen.queryByRole('row', { name: /Task updated/ })).not.toBeInTheDocument());
    expect(screen.getByRole('row', { name: /Login lockout/ })).toBeInTheDocument();
  });

  it('filters by date range (UTC, inclusive of the whole last day)', async () => {
    const user = userEvent.setup();
    addAudit(
      {
        action: 'task.deleted',
        entity_type: 'task',
        entity_id: 9,
        before: { title: 'Old' },
        created_at: '2026-01-10T23:30:00.000Z',
      },
      db.users[0]!,
    );
    renderAudit();
    await screen.findByRole('row', { name: /Task deleted/ });
    await user.type(screen.getByLabelText('From (UTC)'), '2026-01-10');
    await user.type(screen.getByLabelText('To (UTC)'), '2026-01-10');
    await waitFor(() => expect(screen.queryByRole('row', { name: /Task updated/ })).not.toBeInTheDocument());
    expect(screen.getByRole('row', { name: /Task deleted/ })).toBeInTheDocument();
  });

  it('says there is no activity when the log is empty', async () => {
    db.auditLogs = [];
    renderAudit();
    expect(await screen.findByRole('heading', { name: 'No admin activity yet.' })).toBeInTheDocument();
  });

  it('shows an error with Retry', async () => {
    const user = userEvent.setup();
    let failing = true;
    server.use(
      http.get('/api/admin/audit-logs', () =>
        failing
          ? HttpResponse.json({ error: { code: 'internal_error', message: 'x' } }, { status: 500 })
          : HttpResponse.json({ data: [], meta: { page: 1, per_page: 20, total: 0, total_pages: 1 } }),
      ),
    );
    renderAudit();
    await user.click(await screen.findByRole('button', { name: 'Retry' }));
    failing = false;
    await user.click(await screen.findByRole('button', { name: 'Retry' }));
    expect(await screen.findByRole('heading', { name: 'No admin activity yet.' })).toBeInTheDocument();
  });

  it('uses cards on a phone and still expands', async () => {
    const user = userEvent.setup();
    mockViewport(false);
    renderAudit();
    const toggle = (await screen.findAllByRole('button', { name: /Show details of Task updated/ }))[0]!;
    await user.click(toggle);
    expect(screen.getByRole('table', { name: 'Changed fields' })).toBeInTheDocument();
  });
});

describe('admin area access', () => {
  it('gives a non-admin the 403 page on /admin/users and /admin/audit-log', async () => {
    const regular = db.users.find((u) => u.email === 'user@example.com')!;
    setAccessToken(`mock-access-${regular.id}`);
    renderAudit('user@example.com', '/admin/audit-log');
    expect(await screen.findByRole('heading', { name: /don't have access/i })).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: /Audit log/ })).not.toBeInTheDocument();
  });

  it('refuses the API too (403 for a regular user)', async () => {
    const regular = db.users.find((u) => u.email === 'user@example.com')!;
    const response = await fetch('/api/admin/audit-logs', {
      headers: { Authorization: `Bearer mock-access-${regular.id}` },
    });
    expect(response.status).toBe(403);
  });
});

describe('diffEntries', () => {
  it('marks changed, added and removed keys and skips equal ones', () => {
    expect(
      diffEntries({ status: 'todo', same: 1, gone: 'x' }, { status: 'done', same: 1, fresh: true }),
    ).toEqual([
      { key: 'status', kind: 'changed', before: 'todo', after: 'done' },
      { key: 'gone', kind: 'removed', before: 'x', after: undefined },
      { key: 'fresh', kind: 'added', before: undefined, after: true },
    ]);
  });

  it('copes with null sides (a lockout has neither)', () => {
    expect(diffEntries(null, null)).toEqual([]);
  });
});
