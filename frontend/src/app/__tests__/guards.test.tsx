import { screen } from '@testing-library/react';
import { Route, Routes, useLocation } from 'react-router';
import { PublicOnly, RequireAdmin, RequireAuth } from '@/app/guards';
import { makeUser, renderWithProviders } from '@/test/test-utils';

function Where() {
  const { pathname, search } = useLocation();
  return <p data-testid="where">{pathname + search}</p>;
}

const tree = (
  <Routes>
    <Route element={<PublicOnly />}>
      <Route path="/login" element={<h1>Login page</h1>} />
    </Route>
    <Route element={<RequireAuth />}>
      <Route path="/dashboard" element={<h1>Dashboard page</h1>} />
      <Route path="/tasks" element={<h1>Tasks page</h1>} />
      <Route element={<RequireAdmin />}>
        <Route path="/admin/users" element={<h1>Users page</h1>} />
      </Route>
    </Route>
    <Route path="*" element={<Where />} />
  </Routes>
);

describe('route guards', () => {
  it('sends a signed-out visitor to /login with the page they wanted as ?next', async () => {
    renderWithProviders(
      <>
        {tree}
        <Where />
      </>,
      { route: '/tasks?status=done' },
    );
    expect(await screen.findByText('Login page')).toBeInTheDocument();
    expect(screen.getByTestId('where')).toHaveTextContent('/login?next=%2Ftasks%3Fstatus%3Ddone');
  });

  it('shows a splash, not the login page, while the session is being restored', () => {
    renderWithProviders(tree, { route: '/tasks', user: undefined });
    expect(screen.getByRole('status')).toHaveTextContent(/loading/i);
    expect(screen.queryByText('Login page')).not.toBeInTheDocument();
  });

  it('lets a signed-in user through', () => {
    renderWithProviders(tree, { route: '/tasks', user: makeUser() });
    expect(screen.getByText('Tasks page')).toBeInTheDocument();
  });

  it('renders the 403 page in place for a non-admin on an admin route (URL kept)', () => {
    renderWithProviders(
      <>
        {tree}
        <Where />
      </>,
      { route: '/admin/users', user: makeUser() },
    );
    expect(screen.getByRole('heading', { name: /don't have access/i })).toBeInTheDocument();
    expect(screen.getByTestId('where')).toHaveTextContent('/admin/users');
  });

  it('lets an admin into admin routes', () => {
    renderWithProviders(tree, { route: '/admin/users', user: makeUser({ role: 'admin' }) });
    expect(screen.getByText('Users page')).toBeInTheDocument();
  });

  it('redirects a signed-in user away from /login, honouring only same-origin ?next', () => {
    renderWithProviders(tree, { route: '/login?next=%2Ftasks', user: makeUser() });
    expect(screen.getByText('Tasks page')).toBeInTheDocument();
  });

  it('ignores an open-redirect ?next and falls back to the dashboard', () => {
    renderWithProviders(tree, { route: '/login?next=https%3A%2F%2Fevil.example', user: makeUser() });
    expect(screen.getByText('Dashboard page')).toBeInTheDocument();
  });
});
