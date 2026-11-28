import { QueryClientProvider } from '@tanstack/react-query';
import { act, render, waitFor } from '@testing-library/react';
import { createMemoryRouter, RouterProvider } from 'react-router';
import { TopProgress } from '@/components/shared/TopProgress';
import { createTestQueryClient } from '@/test/test-utils';

function mount() {
  const client = createTestQueryClient();
  const router = createMemoryRouter([{ path: '/', element: <TopProgress /> }]);
  render(
    <QueryClientProvider client={client}>
      <RouterProvider router={router} />
    </QueryClientProvider>,
  );
  return client;
}

const bar = () => document.querySelector('.top-progress');

describe('TopProgress', () => {
  it('stays hidden for work that finishes quickly', async () => {
    const client = mount();
    await act(() => client.fetchQuery({ queryKey: ['tasks', 'fast'], queryFn: () => 'ok' }));
    await new Promise((resolve) => setTimeout(resolve, 300));
    expect(bar()).toBeNull();
  });

  it('shows while a query is slow, then finishes and disappears', async () => {
    const client = mount();
    let release: (value: string) => void = () => undefined;
    const pending = client.fetchQuery({
      queryKey: ['tasks', 'slow'],
      queryFn: () => new Promise<string>((resolve) => (release = resolve)),
    });
    await waitFor(() => expect(bar()).toHaveAttribute('data-phase', 'running'), { timeout: 1000 });
    expect(bar()).toHaveAttribute('aria-hidden', 'true');

    release('done');
    await act(() => pending);
    await waitFor(() => expect(bar()).toHaveAttribute('data-phase', 'finishing'));
    await waitFor(() => expect(bar()).toBeNull(), { timeout: 1000 });
  });
});
