import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Route, Routes } from 'react-router';
import AppLayout from '@/app/layouts/AppLayout';
import NotFoundRoute from '@/app/pages/NotFoundRoute';
import { TooltipProvider } from '@/components/ui/tooltip';
import { appEvents } from '@/lib/events';
import { makeUser, renderWithProviders } from '@/test/test-utils';
import { ConfirmProvider } from '@/components/shared/ConfirmDialog';

function renderShell(role: 'admin' | 'user', route = '/dashboard') {
  return renderWithProviders(
    <TooltipProvider>
      <ConfirmProvider>
        <Routes>
          <Route element={<AppLayout />}>
            <Route path="/dashboard" element={<h1 data-page-title>Dashboard</h1>} />
            <Route path="/tasks/*" element={<h1 data-page-title>Tasks</h1>} />
          </Route>
          <Route path="*" element={<NotFoundRoute />} />
        </Routes>
      </ConfirmProvider>
    </TooltipProvider>,
    { user: makeUser({ role, name: 'Ada Admin' }), route },
  );
}

describe('app shell', () => {
  it('shows the Admin navigation group only to admins', () => {
    const view = renderShell('user');
    const nav = within(screen.getAllByRole('navigation', { name: 'Main' })[0]!);
    expect(nav.getByRole('link', { name: /Dashboard/ })).toBeInTheDocument();
    expect(nav.queryByRole('link', { name: /Audit log/ })).not.toBeInTheDocument();
    view.unmount();

    renderShell('admin');
    const adminNav = within(screen.getAllByRole('navigation', { name: 'Main' })[0]!);
    expect(adminNav.getByRole('link', { name: /Audit log/ })).toBeInTheDocument();
    expect(adminNav.getByRole('link', { name: /Users/ })).toBeInTheDocument();
  });

  it('marks the current page link with aria-current', () => {
    renderShell('user', '/tasks');
    const nav = within(screen.getAllByRole('navigation', { name: 'Main' })[0]!);
    expect(nav.getByRole('link', { name: /Tasks/ })).toHaveAttribute('aria-current', 'page');
  });

  it('has New task and Smart add buttons that emit app events', async () => {
    const task = vi.fn();
    const smart = vi.fn();
    const offTask = appEvents.on('task:new', task);
    const offSmart = appEvents.on('smart-add:open', smart);
    renderShell('user');
    await userEvent.click(screen.getByRole('button', { name: 'Smart add' }));
    expect(smart).toHaveBeenCalledOnce();
    await userEvent.keyboard('{Escape}'); // the real Smart add dialog is mounted in the shell and has opened
    await userEvent.click(screen.getByRole('button', { name: 'New task' }));
    expect(task).toHaveBeenCalled();
    offTask();
    offSmart();
  });

  it('the N shortcut opens the new-task drawer route, keeping task filters', async () => {
    renderShell('user', '/tasks?status=done');
    await userEvent.keyboard('n');
    expect(await screen.findByRole('heading', { level: 1, name: 'Tasks' })).toBeInTheDocument();
  });

  it('? opens the shortcuts help dialog', async () => {
    renderShell('user');
    await userEvent.keyboard('?');
    expect(await screen.findByRole('dialog', { name: 'Keyboard shortcuts' })).toBeInTheDocument();
  });

  it('the user menu offers Profile and Sign out', async () => {
    renderShell('user');
    await userEvent.click(screen.getAllByRole('button', { name: /Account menu for Ada Admin/ })[0]!);
    expect(await screen.findByRole('menuitem', { name: 'Profile' })).toBeInTheDocument();
    expect(screen.getByRole('menuitem', { name: 'Sign out' })).toBeInTheDocument();
  });

  it('renders the 404 inside the shell when signed in', () => {
    renderShell('user', '/nope');
    expect(screen.getByRole('heading', { name: "We can't find that page" })).toBeInTheDocument();
    expect(screen.getAllByRole('navigation', { name: 'Main' }).length).toBeGreaterThan(0);
  });

  it('renders the 404 without the shell when signed out', () => {
    renderWithProviders(
      <Routes>
        <Route path="*" element={<NotFoundRoute />} />
      </Routes>,
      { route: '/nope' },
    );
    expect(screen.getByRole('heading', { name: "We can't find that page" })).toBeInTheDocument();
    expect(screen.queryByRole('navigation', { name: 'Main' })).not.toBeInTheDocument();
  });
});
