import { screen } from '@testing-library/react';
import { ownerOptionsKey, useOwnerOptions } from '@/features/tasks/api';
import { setAccessToken } from '@/lib/api-client';
import { db, seedDemo, toPublicUser } from '@/test/mocks/db';
import { renderWithProviders } from '@/test/test-utils';
import { adminKeys, useUserOptions } from '../api';

/**
 * Regression: the task owner picker and the audit-log actor picker call the same endpoint but map the response
 * to different shapes. When they shared a query key, the screen opened second read the other's cached shape
 * (`items` of `{ users }`) and crashed with the generic error page. Each hook must own its cache entry.
 */
function Probe() {
  const owners = useOwnerOptions(true);
  const options = useUserOptions();
  return (
    <p data-testid="probe">
      {owners.data ? `owners:${owners.data.users.length}` : 'owners:loading'}|
      {options.data ? `options:${options.data.items.length}` : 'options:loading'}
    </p>
  );
}

describe('admin user options cache', () => {
  beforeEach(() => {
    seedDemo();
  });

  it('uses different cache keys for the two shapes', () => {
    expect(ownerOptionsKey('')).not.toEqual(adminKeys.options(''));
    expect(ownerOptionsKey('ann')).not.toEqual(adminKeys.options('ann'));
    // Both stay under ['admin', 'users'] so a user change invalidates them together.
    expect(ownerOptionsKey('').slice(0, 2)).toEqual(['admin', 'users']);
    expect(adminKeys.options('').slice(0, 2)).toEqual(['admin', 'users']);
  });

  it('lets both screens read their own shape from the same query client', async () => {
    const admin = db.users.find((u) => u.email === 'admin@example.com')!;
    setAccessToken(`mock-access-${admin.id}`);
    renderWithProviders(<Probe />, { user: toPublicUser(admin) });

    const probe = await screen.findByText(/^owners:\d+\|options:\d+$/);
    expect(probe).toBeInTheDocument();
  });
});
