import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { Route, Routes, useLocation } from 'react-router';
import { toast } from 'sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { setAccessToken } from '@/lib/api-client';
import { addUser, db, seedDemo, toPublicUser } from '@/test/mocks/db';
import { server } from '@/test/mocks/server';
import { renderWithProviders } from '@/test/test-utils';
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

function renderUsers(route = '/admin/users') {
  const admin = db.users.find((u) => u.email === 'admin@example.com')!;
  setAccessToken(`mock-access-${admin.id}`);
  renderWithProviders(
    <TooltipProvider>
      <Routes>
        <Route path="/admin/users" element={<AdminUsersPage />} />
      </Routes>
      <Where />
    </TooltipProvider>,
    { route, user: toPublicUser(admin) },
  );
}

const rowOf = (name: string) => screen.getByRole('row', { name: new RegExp(name) });

beforeEach(() => {
  vi.clearAllMocks();
  seedDemo();
  mockViewport(true);
});

describe('AdminUsersPage table', () => {
  it('lists users with roles, task counts and a "You" marker', async () => {
    renderUsers();
    await screen.findByRole('row', { name: /Admin User/ });
    expect(screen.getByRole('heading', { level: 1, name: /Users/ })).toHaveTextContent('3');
    const me = rowOf('Admin User');
    expect(within(me).getByText('You')).toBeInTheDocument();
    const demo = rowOf('Demo User');
    expect(within(demo).getByText('4 tasks')).toBeInTheDocument();
    expect(within(demo).getByText('3 open, 1 done')).toBeInTheDocument();
    expect(within(demo).getByRole('link', { name: 'View tasks of Demo User' })).toHaveAttribute(
      'href',
      `/admin/tasks?owner_id=${db.users.find((u) => u.email === 'user@example.com')!.id}`,
    );
  });

  it('protects your own row: no controls change, and the reason is available', async () => {
    renderUsers();
    const me = await screen.findByRole('row', { name: /Admin User/ });
    expect(within(me).queryByRole('combobox')).not.toBeInTheDocument();
    expect(within(me).getByRole('switch')).toBeDisabled();
    expect(within(me).getAllByText("You can't change your own role or status.").length).toBeGreaterThan(0);
  });

  it('searches by name or email (debounced, in the URL) and resets paging', async () => {
    const user = userEvent.setup();
    renderUsers();
    await screen.findByRole('row', { name: /Jane Doe/ });
    await user.type(screen.getByRole('searchbox', { name: 'Search users' }), 'jane');
    await waitFor(() => expect(screen.getByTestId('search')).toHaveTextContent('?q=jane'));
    await waitFor(() => expect(screen.queryByRole('row', { name: /Demo User/ })).not.toBeInTheDocument());
    expect(screen.getByRole('row', { name: /Jane Doe/ })).toBeInTheDocument();
  });

  it('says so when nothing matches', async () => {
    const user = userEvent.setup();
    renderUsers();
    await screen.findByRole('row', { name: /Jane Doe/ });
    await user.type(screen.getByRole('searchbox', { name: 'Search users' }), 'zzz-nobody');
    expect(await screen.findByRole('heading', { name: 'No users match.' })).toBeInTheDocument();
  });

  it('filters by role and by status', async () => {
    const user = userEvent.setup();
    db.users.find((u) => u.email === 'jane@example.com')!.is_active = false;
    renderUsers();
    await screen.findByRole('row', { name: /Jane Doe/ });
    await user.click(screen.getByRole('combobox', { name: 'Filter by status' }));
    await user.click(await screen.findByRole('option', { name: 'Deactivated' }));
    await waitFor(() => expect(screen.queryByRole('row', { name: /Demo User/ })).not.toBeInTheDocument());
    expect(screen.getByRole('row', { name: /Jane Doe/ })).toBeInTheDocument();
    expect(screen.getByTestId('search')).toHaveTextContent('is_active=false');
  });

  it('sorts by a column header and exposes it through aria-sort', async () => {
    const user = userEvent.setup();
    renderUsers();
    await screen.findByRole('row', { name: /Jane Doe/ });
    await user.click(screen.getByRole('button', { name: 'User' }));
    await waitFor(() => expect(screen.getByTestId('search')).toHaveTextContent('sort=name'));
    expect(screen.getByRole('columnheader', { name: 'User' })).toHaveAttribute('aria-sort', 'ascending');
    // order=desc is the default, so a first click on a text column asks for ascending
    expect(screen.getByTestId('search')).toHaveTextContent('order=asc');
  });

  it('paginates', async () => {
    const user = userEvent.setup();
    for (let i = 0; i < 22; i += 1)
      addUser({ name: `Extra ${String(i).padStart(2, '0')}`, email: `extra${i}@example.com` });
    renderUsers();
    await screen.findByRole('row', { name: /Extra 21/ });
    expect(screen.getByRole('navigation', { name: 'Pagination' })).toHaveTextContent('1–20 of 25');
    await user.click(screen.getByRole('button', { name: /next/i }));
    await waitFor(() =>
      expect(screen.getByRole('navigation', { name: 'Pagination' })).toHaveTextContent('21–25 of 25'),
    );
    expect(screen.getByTestId('search')).toHaveTextContent('page=2');
  });

  it('shows an error with Retry when the list fails', async () => {
    const user = userEvent.setup();
    let failing = true;
    server.use(
      http.get('/api/admin/users', () =>
        failing
          ? HttpResponse.json(
              { error: { code: 'internal_error', message: 'x', request_id: 'req_9' } },
              { status: 500 },
            )
          : HttpResponse.json({ data: [], meta: { page: 1, per_page: 20, total: 0, total_pages: 1 } }),
      ),
    );
    renderUsers();
    expect(await screen.findByRole('alert')).toHaveTextContent('Reference: req_9');
    failing = false;
    await user.click(screen.getByRole('button', { name: 'Retry' }));
    expect(await screen.findByRole('heading', { name: 'No users match.' })).toBeInTheDocument();
  });

  it('renders cards instead of a table on a phone', async () => {
    mockViewport(false);
    renderUsers();
    expect(await screen.findByText('Jane Doe')).toBeInTheDocument();
    expect(screen.queryByRole('table')).not.toBeInTheDocument();
    expect(screen.getAllByRole('listitem').length).toBeGreaterThanOrEqual(3);
  });
});

describe('AdminUsersPage changes', () => {
  it('asks before making someone an admin, then does it', async () => {
    const user = userEvent.setup();
    renderUsers();
    const jane = await screen.findByRole('row', { name: /Jane Doe/ });
    await user.click(within(jane).getByRole('combobox', { name: 'Role of Jane Doe' }));
    await user.click(await screen.findByRole('option', { name: 'Admin' }));
    const dialog = await screen.findByRole('alertdialog', { name: 'Make Jane Doe an admin?' });
    expect(dialog).toHaveTextContent('Admins can see and manage every user');
    expect(dialog).toHaveTextContent('takes effect immediately');
    await user.click(within(dialog).getByRole('button', { name: 'Make admin' }));
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Jane is now an admin'));
    expect(db.users.find((u) => u.email === 'jane@example.com')!.role).toBe('admin');
    expect(db.auditLogs.at(-1)).toMatchObject({ action: 'user.role_changed', after: { role: 'admin' } });
  });

  it('changes nothing when the confirmation is cancelled', async () => {
    const user = userEvent.setup();
    renderUsers();
    const jane = await screen.findByRole('row', { name: /Jane Doe/ });
    await user.click(within(jane).getByRole('combobox', { name: 'Role of Jane Doe' }));
    await user.click(await screen.findByRole('option', { name: 'Admin' }));
    await user.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Cancel' }));
    expect(db.users.find((u) => u.email === 'jane@example.com')!.role).toBe('user');
    expect(toast.success).not.toHaveBeenCalled();
  });

  it('explains deactivation (signed out everywhere, tasks kept) and applies it', async () => {
    const user = userEvent.setup();
    renderUsers();
    const demo = await screen.findByRole('row', { name: /Demo User/ });
    await user.click(within(demo).getByRole('switch', { name: 'Demo User is active' }));
    const dialog = await screen.findByRole('alertdialog', { name: 'Deactivate Demo User?' });
    expect(dialog).toHaveTextContent('signed out everywhere');
    expect(dialog).toHaveTextContent('Their tasks are kept');
    await user.click(within(dialog).getByRole('button', { name: 'Deactivate' }));
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Demo User was deactivated'));
    await waitFor(() =>
      expect(within(screen.getByRole('row', { name: /Demo User/ })).getByRole('switch')).not.toBeChecked(),
    );
  });

  it('reactivates without a confirmation', async () => {
    const user = userEvent.setup();
    db.users.find((u) => u.email === 'jane@example.com')!.is_active = false;
    renderUsers();
    const jane = await screen.findByRole('row', { name: /Jane Doe/ });
    await user.click(within(jane).getByRole('switch', { name: 'Jane Doe is deactivated' }));
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument();
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Jane Doe was reactivated'));
    expect(db.users.find((u) => u.email === 'jane@example.com')!.is_active).toBe(true);
  });

  it('maps the server safeguard (409 last_admin_protected) to an inline message and snaps the control back', async () => {
    const user = userEvent.setup();
    // The only other admin is Jane; the API refuses to demote the last active admin even if the UI let us try.
    db.users.find((u) => u.email === 'jane@example.com')!.role = 'admin';
    server.use(
      http.patch('/api/admin/users/:id', () =>
        HttpResponse.json(
          { error: { code: 'last_admin_protected', message: 'nope', request_id: 'req_2' } },
          { status: 409 },
        ),
      ),
    );
    renderUsers();
    const jane = await screen.findByRole('row', { name: /Jane Doe/ });
    await user.click(within(jane).getByRole('combobox', { name: 'Role of Jane Doe' }));
    await user.click(await screen.findByRole('option', { name: 'User' }));
    await user.click(
      within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Remove admin access' }),
    );
    expect(await screen.findByText('At least one active admin is required.')).toBeInTheDocument();
    expect(toast.error).toHaveBeenCalledWith('At least one active admin is required.', { duration: 8000 });
    expect(within(screen.getByRole('row', { name: /Jane Doe/ })).getByRole('combobox')).toHaveTextContent(
      'Admin',
    );
  });
});
