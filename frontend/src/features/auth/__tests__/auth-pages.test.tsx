import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Route, Routes, useLocation } from 'react-router';
import { toast } from 'sonner';
import { PublicOnly } from '@/app/guards';
import { db } from '@/test/mocks/db';
import { resetLoginThrottle } from '@/test/mocks/handlers/auth';
import { seedDemo } from '@/test/mocks/db';
import { renderWithProviders } from '@/test/test-utils';
import ForgotPasswordPage from '../pages/ForgotPasswordPage';
import LoginPage from '../pages/LoginPage';
import RegisterPage from '../pages/RegisterPage';
import ResetPasswordPage from '../pages/ResetPasswordPage';

vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));

function Where() {
  const { pathname, search } = useLocation();
  return <p data-testid="where">{pathname + search}</p>;
}

function renderAuth(route: string) {
  return renderWithProviders(
    <>
      <Routes>
        <Route element={<PublicOnly />}>
          <Route path="/login" element={<LoginPage />} />
          <Route path="/register" element={<RegisterPage />} />
          <Route path="/forgot-password" element={<ForgotPasswordPage />} />
        </Route>
        <Route path="/reset-password" element={<ResetPasswordPage />} />
        <Route path="/dashboard" element={<h1>Dashboard page</h1>} />
        <Route path="/tasks" element={<h1>Tasks page</h1>} />
      </Routes>
      <Where />
    </>,
    { route },
  );
}

beforeEach(() => {
  seedDemo();
  resetLoginThrottle();
  vi.clearAllMocks();
});

describe('LoginPage', () => {
  it('labels every control and focuses the email field', async () => {
    renderAuth('/login');
    expect(screen.getByRole('heading', { level: 1, name: 'Sign in' })).toBeInTheDocument();
    const email = screen.getByLabelText('Email');
    expect(email).toHaveAttribute('autocomplete', 'username');
    expect(screen.getByLabelText('Password')).toHaveAttribute('autocomplete', 'current-password');
    await waitFor(() => expect(email).toHaveFocus());
  });

  it('shows inline validation messages on submit', async () => {
    const user = userEvent.setup();
    renderAuth('/login');
    await user.click(screen.getByRole('button', { name: 'Sign in' }));
    expect(await screen.findByText('Enter your email address')).toBeInTheDocument();
    expect(screen.getByText('Enter your password')).toBeInTheDocument();
  });

  it('does not show an error just because a field lost focus, so nothing moves under the links below it', async () => {
    const user = userEvent.setup();
    renderAuth('/login');
    await waitFor(() => expect(screen.getByLabelText('Email')).toHaveFocus());
    await user.tab(); // leaves the empty e-mail field
    expect(screen.queryByText('Enter your email address')).not.toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Sign in' }));
    expect(await screen.findByText('Enter your email address')).toBeInTheDocument();
  });

  it('signs in and follows ?next', async () => {
    const user = userEvent.setup();
    renderAuth('/login?next=%2Ftasks');
    await user.type(screen.getByLabelText('Email'), 'user@example.com');
    await user.type(screen.getByLabelText('Password'), 'User@12345');
    await user.click(screen.getByRole('button', { name: 'Sign in' }));
    expect(await screen.findByText('Tasks page')).toBeInTheDocument();
  });

  it('ignores an off-site ?next', async () => {
    const user = userEvent.setup();
    renderAuth('/login?next=https%3A%2F%2Fevil.example');
    await user.type(screen.getByLabelText('Email'), 'user@example.com');
    await user.type(screen.getByLabelText('Password'), 'User@12345');
    await user.click(screen.getByRole('button', { name: 'Sign in' }));
    expect(await screen.findByText('Dashboard page')).toBeInTheDocument();
  });

  it('answers a wrong password with one generic message and returns focus to the email', async () => {
    const user = userEvent.setup();
    renderAuth('/login');
    await user.type(screen.getByLabelText('Email'), 'user@example.com');
    await user.type(screen.getByLabelText('Password'), 'wrong-password-1');
    await user.click(screen.getByRole('button', { name: 'Sign in' }));
    expect(await screen.findByRole('alert')).toHaveTextContent("That email and password don't match.");
    await waitFor(() => expect(screen.getByLabelText('Email')).toHaveFocus());
    expect(screen.getByLabelText('Password')).toHaveValue('');
  });

  it('explains a deactivated account', async () => {
    const user = userEvent.setup();
    db.users.find((u) => u.email === 'jane@example.com')!.is_active = false;
    renderAuth('/login');
    await user.type(screen.getByLabelText('Email'), 'jane@example.com');
    await user.type(screen.getByLabelText('Password'), 'Jane@12345');
    await user.click(screen.getByRole('button', { name: 'Sign in' }));
    expect(await screen.findByRole('alert')).toHaveTextContent(/has been deactivated.*administrator/i);
  });

  it('locks the form with a countdown after repeated failures (429 + Retry-After)', async () => {
    const user = userEvent.setup();
    renderAuth('/login');
    await user.type(screen.getByLabelText('Email'), 'user@example.com');
    await user.type(screen.getByLabelText('Password'), 'wrong-password-1');
    for (let attempt = 0; attempt < 6; attempt += 1) {
      await user.click(screen.getByRole('button', { name: 'Sign in' }));
      await waitFor(() =>
        expect(screen.getByRole('button', { name: 'Sign in' })).not.toHaveAttribute('aria-busy'),
      );
      if (attempt < 5) await user.type(screen.getByLabelText('Password'), 'wrong-password-1');
    }
    expect(await screen.findByText('Too many attempts')).toBeInTheDocument();
    expect(screen.getByText(/Try again in 1 min/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Sign in' })).toBeDisabled();
  });

  it('offers demo accounts that fill the form (dev and demo builds only)', async () => {
    const user = userEvent.setup();
    renderAuth('/login');
    await user.click(screen.getByRole('button', { name: 'Admin' }));
    expect(screen.getByLabelText('Email')).toHaveValue('admin@example.com');
    expect(screen.getByLabelText('Password')).toHaveValue('Admin@12345');
  });

  it('hides the demo accounts in a production build', () => {
    vi.stubEnv('DEV', false);
    vi.stubEnv('VITE_DEMO_MODE', 'false');
    renderAuth('/login');
    expect(screen.queryByText('Demo accounts')).not.toBeInTheDocument();
    vi.unstubAllEnvs();
  });

  it('shows why the user is here after a session ended', () => {
    renderAuth('/login?reason=session_expired');
    expect(screen.getByRole('status')).toHaveTextContent(/session ended/i);
  });
});

describe('RegisterPage', () => {
  it('ticks the password checklist live and rates the strength', async () => {
    const user = userEvent.setup();
    renderAuth('/register');
    const checklist = screen.getByRole('list', { name: 'Password requirements' });
    expect(checklist).toHaveTextContent('10-128 characters, not met yet');
    await user.type(screen.getByLabelText('Password'), 'Tr1cky-Orange-Elephant');
    expect(checklist).toHaveTextContent('10-128 characters, met');
    expect(checklist).toHaveTextContent('A number, met');
    expect(screen.getByTestId('strength-label')).toHaveTextContent('Strong');
  });

  it('validates the form and checks the confirmation', async () => {
    const user = userEvent.setup();
    renderAuth('/register');
    await user.type(screen.getByLabelText('Full name'), 'J');
    await user.type(screen.getByLabelText('Email'), 'not-an-email');
    await user.type(screen.getByLabelText('Password'), 'short1');
    await user.type(screen.getByLabelText('Confirm password'), 'other');
    await user.click(screen.getByRole('button', { name: 'Create account' }));
    expect(await screen.findByText('Use at least 2 characters')).toBeInTheDocument();
    expect(screen.getByText('Enter a valid email address')).toBeInTheDocument();
    expect(screen.getByText('Use at least 10 characters')).toBeInTheDocument();
    expect(screen.getByText("Passwords don't match")).toBeInTheDocument();
  });

  it('creates the account, welcomes the user and lands inside the app', async () => {
    const user = userEvent.setup();
    renderAuth('/register');
    await user.type(screen.getByLabelText('Full name'), 'New Person');
    await user.type(screen.getByLabelText('Email'), 'new@example.com');
    await user.type(screen.getByLabelText('Password'), 'Brand-new-pass1');
    await user.type(screen.getByLabelText('Confirm password'), 'Brand-new-pass1');
    await user.click(screen.getByRole('button', { name: 'Create account' }));
    expect(await screen.findByText('Dashboard page')).toBeInTheDocument();
    expect(toast.success).toHaveBeenCalledWith('Welcome to TaskFlow');
    expect(db.users.some((u) => u.email === 'new@example.com')).toBe(true);
  });

  it('maps 409 email_taken to a message with a sign-in link', async () => {
    const user = userEvent.setup();
    renderAuth('/register');
    await user.type(screen.getByLabelText('Full name'), 'Someone');
    await user.type(screen.getByLabelText('Email'), 'user@example.com');
    await user.type(screen.getByLabelText('Password'), 'Brand-new-pass1');
    await user.type(screen.getByLabelText('Confirm password'), 'Brand-new-pass1');
    await user.click(screen.getByRole('button', { name: 'Create account' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('An account with this email already exists.');
    expect(screen.getByRole('link', { name: 'Sign in instead' })).toHaveAttribute('href', '/login');
  });
});

describe('ForgotPasswordPage', () => {
  it('shows the same confirmation for any address, and the inbox hint in demo mode', async () => {
    const user = userEvent.setup();
    vi.stubEnv('VITE_DEV_MAIL_URL', 'http://localhost:8025');
    renderAuth('/forgot-password');
    await user.type(screen.getByLabelText('Email'), 'nobody@example.com');
    await user.click(screen.getByRole('button', { name: 'Send reset link' }));
    expect(await screen.findByRole('status')).toHaveTextContent(
      'If an account exists for nobody@example.com, a reset link is on its way.',
    );
    expect(screen.getByRole('link', { name: 'open the test inbox' })).toHaveAttribute(
      'href',
      'http://localhost:8025',
    );
    expect(screen.getByRole('link', { name: 'Back to sign in' })).toBeInTheDocument();
    vi.unstubAllEnvs();
  });

  it('rejects a malformed address before calling the API', async () => {
    const user = userEvent.setup();
    renderAuth('/forgot-password');
    await user.type(screen.getByLabelText('Email'), 'nope');
    await user.click(screen.getByRole('button', { name: 'Send reset link' }));
    expect(await screen.findByText('Enter a valid email address')).toBeInTheDocument();
  });
});

describe('ResetPasswordPage', () => {
  const token = 'valid-token-0123456789abcdef';

  it('shows the error state at once for a missing or short token', () => {
    renderAuth('/reset-password?token=abc');
    expect(screen.getByText('This reset link has expired or was already used.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Request a new link' })).toHaveAttribute(
      'href',
      '/forgot-password',
    );
  });

  it('sets the new password, then sends the user to sign in with a toast', async () => {
    const user = userEvent.setup();
    renderAuth(`/reset-password?token=${token}`);
    await user.type(screen.getByLabelText('New password'), 'Another-good-pass2');
    await user.type(screen.getByLabelText('Confirm new password'), 'Another-good-pass2');
    await user.click(screen.getByRole('button', { name: 'Update password' }));
    await waitFor(() => expect(screen.getByTestId('where')).toHaveTextContent('/login'));
    expect(toast.success).toHaveBeenCalledWith('Password updated. Sign in with your new password.');
  });

  it('switches to the expired state when the API answers 400 invalid_reset_token', async () => {
    const user = userEvent.setup();
    renderAuth('/reset-password?token=some-used-token-0123456789');
    await user.type(screen.getByLabelText('New password'), 'Another-good-pass2');
    await user.type(screen.getByLabelText('Confirm new password'), 'Another-good-pass2');
    await user.click(screen.getByRole('button', { name: 'Update password' }));
    expect(await screen.findByText('This reset link has expired or was already used.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Request a new link' })).toBeInTheDocument();
  });
});
