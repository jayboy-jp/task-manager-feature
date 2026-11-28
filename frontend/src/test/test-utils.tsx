import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, type RenderOptions } from '@testing-library/react';
import type { ReactElement, ReactNode } from 'react';
import { MemoryRouter } from 'react-router';
import { ThemeProvider } from '@/hooks/use-theme';
import { AuthProvider } from '@/lib/auth-context';
import type { User } from '@/lib/types';
import { addUser, toPublicUser } from './mocks/db';

interface ProvidersOptions {
  /** `undefined` restores the session through the (mocked) API; `null` is signed out; a User is signed in. */
  user?: User | null;
  route?: string;
  queryClient?: QueryClient;
}

/** A fresh client per test: no retries, no cache shared between cases. */
export function createTestQueryClient(): QueryClient {
  return new QueryClient({
    defaultOptions: { queries: { retry: false, gcTime: Infinity }, mutations: { retry: false } },
  });
}

/** A signed-in user for tests that do not care who. Also stored in the mock db so API handlers know it. */
export function makeUser(overrides: Partial<User> & { password?: string } = {}): User {
  const row = addUser({
    name: 'Test User',
    email: `test${Math.random().toString(36).slice(2, 7)}@example.com`,
    ...overrides,
  });
  return toPublicUser(row);
}

export function renderWithProviders(
  ui: ReactElement,
  {
    route = '/',
    queryClient = createTestQueryClient(),
    ...rest
  }: ProvidersOptions & Omit<RenderOptions, 'wrapper'> = {},
) {
  // Signed out unless a `user` key is present; an explicit `user: undefined` exercises the session restore.
  const { user: given, ...options } = rest;
  const user = 'user' in rest ? given : null;
  function Wrapper({ children }: { children: ReactNode }) {
    return (
      <QueryClientProvider client={queryClient}>
        <ThemeProvider>
          <AuthProvider initialUser={user}>
            <MemoryRouter initialEntries={[route]}>{children}</MemoryRouter>
          </AuthProvider>
        </ThemeProvider>
      </QueryClientProvider>
    );
  }
  return { queryClient, ...render(ui, { wrapper: Wrapper, ...options }) };
}
