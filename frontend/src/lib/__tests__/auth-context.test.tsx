import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { setMockSession } from '@/test/mocks/handlers/auth';
import { addUser } from '@/test/mocks/db';
import { server } from '@/test/mocks/server';
import { makeUser, renderWithProviders } from '@/test/test-utils';
import { getAccessToken } from '@/lib/api-client';
import { useAuth } from '@/lib/auth-context';

function Probe() {
  const { status, user, isAdmin, login, logout } = useAuth();
  return (
    <div>
      <p data-testid="status">{status}</p>
      <p data-testid="user">{user?.email ?? 'none'}</p>
      <p data-testid="admin">{String(isAdmin)}</p>
      <button onClick={() => void login('jane@example.com', 'Jane@12345')}>login</button>
      <button onClick={() => login('jane@example.com', 'wrong').catch(() => undefined)}>bad-login</button>
      <button onClick={() => void logout()}>logout</button>
    </div>
  );
}

describe('AuthProvider', () => {
  it('restores the session on boot from the refresh cookie', async () => {
    const jane = addUser({ name: 'Jane', email: 'jane@example.com', password: 'Jane@12345' });
    setMockSession(jane.id);
    renderWithProviders(<Probe />, { user: undefined });

    expect(screen.getByTestId('status')).toHaveTextContent('loading');
    await waitFor(() => expect(screen.getByTestId('status')).toHaveTextContent('authenticated'));
    expect(screen.getByTestId('user')).toHaveTextContent('jane@example.com');
    expect(getAccessToken()).toBe(`mock-access-${jane.id}`);
  });

  it('treats 401 token_missing on boot as silently signed out', async () => {
    renderWithProviders(<Probe />, { user: undefined });
    await waitFor(() => expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated'));
    expect(getAccessToken()).toBeNull();
  });

  it('restores only once even though StrictMode-style double mounts call refresh twice', async () => {
    let calls = 0;
    server.use(
      http.post('/api/auth/refresh', async () => {
        calls += 1;
        await new Promise((resolve) => setTimeout(resolve, 20));
        return HttpResponse.json(
          { error: { code: 'token_missing', message: 'x', request_id: 'r' } },
          { status: 401 },
        );
      }),
    );
    renderWithProviders(
      <>
        <Probe />
        <Probe />
      </>,
      { user: undefined },
    );
    await waitFor(() => expect(screen.getAllByTestId('status')[0]).toHaveTextContent('unauthenticated'));
    expect(calls).toBe(1);
  });

  it('logs in, exposes the user and role, and keeps the token in memory only', async () => {
    addUser({ name: 'Jane', email: 'jane@example.com', password: 'Jane@12345', role: 'admin' });
    renderWithProviders(<Probe />);

    await userEvent.click(screen.getByText('login'));

    await waitFor(() => expect(screen.getByTestId('status')).toHaveTextContent('authenticated'));
    expect(screen.getByTestId('admin')).toHaveTextContent('true');
    expect(getAccessToken()).toMatch(/^mock-access-/);
    expect(JSON.stringify({ ...localStorage })).not.toContain('mock-access');
  });

  it('rejects a login with bad credentials without changing state', async () => {
    addUser({ name: 'Jane', email: 'jane@example.com', password: 'Jane@12345' });
    renderWithProviders(<Probe />);
    await userEvent.click(screen.getByText('bad-login'));
    await new Promise((resolve) => setTimeout(resolve, 20));
    expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated');
  });

  it('logs out: calls the API, drops the token and clears the user even if the call fails', async () => {
    const user = makeUser();
    server.use(http.post('/api/auth/logout', () => HttpResponse.error()));
    renderWithProviders(<Probe />, { user });
    expect(screen.getByTestId('status')).toHaveTextContent('authenticated');

    await userEvent.click(screen.getByText('logout'));

    await waitFor(() => expect(screen.getByTestId('status')).toHaveTextContent('unauthenticated'));
    expect(screen.getByTestId('user')).toHaveTextContent('none');
    expect(getAccessToken()).toBeNull();
  });

  it('useAuth outside a provider is a loud error', () => {
    const spy = vi.spyOn(console, 'error').mockImplementation(() => undefined);
    expect(() => render(<Probe />)).toThrow(/AuthProvider/);
    spy.mockRestore();
  });
});
