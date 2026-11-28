import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Route, Routes } from 'react-router';
import { toast } from 'sonner';
import { RequireAuth } from '@/app/guards';
import { getAccessToken, setAccessToken } from '@/lib/api-client';
import { db, seedDemo } from '@/test/mocks/db';
import { makeUser, renderWithProviders } from '@/test/test-utils';
import ProfilePage from '../pages/ProfilePage';

vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));

function renderProfile() {
  seedDemo();
  const user = db.users.find((u) => u.email === 'user@example.com')!;
  const { password: _password, ...publicUser } = user;
  setAccessToken(`mock-access-${user.id}`); // what a real sign-in would have stored
  renderWithProviders(
    <Routes>
      <Route element={<RequireAuth />}>
        <Route path="/profile" element={<ProfilePage />} />
      </Route>
      <Route path="/login" element={<h1>Login page</h1>} />
    </Routes>,
    { route: '/profile', user: publicUser },
  );
  return user;
}

beforeEach(() => vi.clearAllMocks());

describe('ProfilePage', () => {
  it('shows read-only email and role, and the session facts', () => {
    renderProfile();
    expect(screen.getByRole('heading', { level: 1, name: 'Profile' })).toBeInTheDocument();
    expect(screen.getByLabelText('Email')).toHaveAttribute('readonly');
    expect(screen.getByLabelText('Email')).toHaveValue('user@example.com');
    expect(screen.getByRole('region', { name: 'Sessions' })).toHaveTextContent('Last sign-in');
  });

  it('saves a new name and keeps Save disabled until something changed', async () => {
    const user = userEvent.setup();
    const stored = renderProfile();
    const account = within(screen.getByRole('region', { name: 'Account' }));
    expect(account.getByRole('button', { name: 'Save changes' })).toBeDisabled();
    const name = account.getByLabelText('Name');
    await user.clear(name);
    await user.type(name, 'Demo Renamed');
    await user.click(account.getByRole('button', { name: 'Save changes' }));
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Profile updated'));
    expect(stored.name).toBe('Demo Renamed');
  });

  it('validates the name before calling the API', async () => {
    const user = userEvent.setup();
    renderProfile();
    const account = within(screen.getByRole('region', { name: 'Account' }));
    const name = account.getByLabelText('Name');
    await user.clear(name);
    await user.type(name, 'x');
    await user.click(account.getByRole('button', { name: 'Save changes' }));
    expect(await account.findByText('Use at least 2 characters')).toBeInTheDocument();
  });

  it('maps a wrong current password onto that field (422, not a sign-out)', async () => {
    const user = userEvent.setup();
    renderProfile();
    const card = within(screen.getByRole('region', { name: 'Password' }));
    await user.type(card.getByLabelText('Current password'), 'not-my-password1');
    await user.type(card.getByLabelText('New password'), 'A-better-passw0rd');
    await user.click(card.getByRole('button', { name: 'Change password' }));
    expect(await card.findByText('Current password is incorrect.')).toBeInTheDocument();
    expect(card.getByLabelText('Current password')).toHaveFocus();
  });

  it('changes the password, adopts the fresh session and resets the form', async () => {
    const user = userEvent.setup();
    const stored = renderProfile();
    const card = within(screen.getByRole('region', { name: 'Password' }));
    await user.type(card.getByLabelText('Current password'), 'User@12345');
    await user.type(card.getByLabelText('New password'), 'A-better-passw0rd');
    await user.click(card.getByRole('button', { name: 'Change password' }));
    await waitFor(() =>
      expect(toast.success).toHaveBeenCalledWith('Password changed. Other devices were signed out.'),
    );
    expect(stored.password).toBe('A-better-passw0rd');
    expect(getAccessToken()).toBe(`mock-access-${stored.id}`);
    expect(card.getByLabelText('Current password')).toHaveValue('');
  });

  it('refuses a new password that equals the current one', async () => {
    const user = userEvent.setup();
    renderProfile();
    const card = within(screen.getByRole('region', { name: 'Password' }));
    await user.type(card.getByLabelText('Current password'), 'User@12345');
    await user.type(card.getByLabelText('New password'), 'User@12345');
    await user.click(card.getByRole('button', { name: 'Change password' }));
    expect(await card.findByText(/Choose a password you have not used/)).toBeInTheDocument();
  });

  it('has no theme controls or theme wording', () => {
    renderProfile();
    expect(screen.queryByText(/dark|light|theme|appearance/i)).not.toBeInTheDocument();
    expect(screen.getByRole('region', { name: 'Preferences' })).toBeInTheDocument();
  });

  it('turns single-key shortcuts off and on', async () => {
    const user = userEvent.setup();
    renderProfile();
    const toggle = screen.getByRole('switch', { name: 'Keyboard shortcuts' });
    expect(toggle).toBeChecked();
    await user.click(toggle);
    expect(toggle).not.toBeChecked();
    await user.click(toggle);
  });

  it('signs out everywhere only after confirmation', async () => {
    const user = userEvent.setup();
    renderProfile();
    await user.click(screen.getByRole('button', { name: 'Sign out everywhere' }));
    const dialog = await screen.findByRole('alertdialog');
    await user.click(within(dialog).getByRole('button', { name: 'Cancel' }));
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument();
    expect(screen.queryByText('Login page')).not.toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Sign out everywhere' }));
    await user.click(
      within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Sign out everywhere' }),
    );
    expect(await screen.findByText('Login page')).toBeInTheDocument();
    expect(toast.success).toHaveBeenCalledWith('You were signed out on all devices.');
  });
});

describe('ProfilePage without a stored user', () => {
  it('renders nothing instead of crashing', () => {
    makeUser();
    renderWithProviders(<ProfilePage />);
    expect(screen.queryByRole('heading')).not.toBeInTheDocument();
  });
});
