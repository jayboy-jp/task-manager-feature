import { QueryClientProvider } from '@tanstack/react-query';
import { renderHook, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { addTask, db } from '@/test/mocks/db';
import { createTestQueryClient } from '@/test/test-utils';
import { useCreateTask, useDeleteTask, useTasks, useUpdateTask } from '../api';
import { DEFAULT_FILTERS } from '../filters';
import { makeSignedInUser } from './helpers';

function setup() {
  const queryClient = createTestQueryClient();
  const wrapper = ({ children }: { children: ReactNode }) => (
    <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>
  );
  return { queryClient, wrapper };
}

describe('task api hooks', () => {
  it('useTasks sends the filters, paging and sort as query parameters and returns the envelope', async () => {
    const user = makeSignedInUser();
    addTask({ title: 'Alpha', user_id: user.id, priority: 'high' });
    addTask({ title: 'Beta', user_id: user.id, priority: 'low' });
    const { wrapper } = setup();
    const { result } = renderHook(
      () =>
        useTasks(
          { ...DEFAULT_FILTERS, priority: ['high'], sort: 'title', order: 'asc', perPage: 10 },
          'mine',
        ),
      { wrapper },
    );
    await waitFor(() => expect(result.current.isSuccess).toBe(true));
    expect(result.current.data?.data.map((t) => t.title)).toEqual(['Alpha']);
    expect(result.current.data?.meta).toMatchObject({ page: 1, per_page: 10, total: 1 });
    expect(result.current.data?.meta.status_counts).toEqual({ todo: 1, 'in-progress': 0, done: 0 });
  });

  it('does not fetch while disabled', () => {
    makeSignedInUser();
    const { wrapper } = setup();
    const { result } = renderHook(() => useTasks(DEFAULT_FILTERS, 'mine', false), { wrapper });
    expect(result.current.fetchStatus).toBe('idle');
  });

  it('every write refreshes the task lists and the admin user list (task counts)', async () => {
    const user = makeSignedInUser();
    const { queryClient, wrapper } = setup();
    const invalidate = vi.spyOn(queryClient, 'invalidateQueries');
    const keys = () => invalidate.mock.calls.map(([filters]) => JSON.stringify(filters?.queryKey));

    const create = renderHook(() => useCreateTask(), { wrapper });
    const created = await create.result.current.mutateAsync({ title: 'One' });
    await waitFor(() => expect(keys()).toEqual(expect.arrayContaining(['["tasks"]', '["admin","users"]'])));
    expect(created).toMatchObject({ title: 'One', user_id: user.id });

    invalidate.mockClear();
    const update = renderHook(() => useUpdateTask(), { wrapper });
    await update.result.current.mutateAsync({ id: created.id, patch: { title: 'Two' } });
    await waitFor(() => expect(keys()).toEqual(expect.arrayContaining(['["tasks"]', '["admin","users"]'])));
    expect(db.tasks[0]?.title).toBe('Two');

    invalidate.mockClear();
    const remove = renderHook(() => useDeleteTask(), { wrapper });
    await remove.result.current.mutateAsync(created.id);
    await waitFor(() => expect(keys()).toEqual(expect.arrayContaining(['["tasks"]', '["admin","users"]'])));
    expect(db.tasks).toHaveLength(0);
  });
});
