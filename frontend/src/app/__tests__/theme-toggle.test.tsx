import { act, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Route, Routes } from 'react-router';
import { toast } from 'sonner';
import AppLayout from '@/app/layouts/AppLayout';
import AuthLayout from '@/app/layouts/AuthLayout';
import { ConfirmProvider } from '@/components/shared/ConfirmDialog';
import { ThemeToggle } from '@/components/shared/ThemeToggle';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { makeUser, renderWithProviders } from '@/test/test-utils';

const root = document.documentElement;

describe('ThemeToggle', () => {
  it('is one icon button with no visible text or tooltip that flips dark and light', async () => {
    renderWithProviders(
      <TooltipProvider>
        <ThemeToggle />
      </TooltipProvider>,
    );
    const toggle = screen.getByRole('button', { name: 'Theme: Dark. Click to switch to light.' });
    expect(root).toHaveClass('dark');
    expect(toggle).toHaveTextContent('');
    expect(toggle).not.toHaveAttribute('title');
    await userEvent.hover(toggle);
    expect(screen.queryByRole('tooltip')).not.toBeInTheDocument();
    await userEvent.click(toggle);
    expect(root).not.toHaveClass('dark');
    expect(localStorage.getItem('tf-theme')).toBe('light');
    expect(
      screen.getByRole('button', { name: 'Theme: Light. Click to switch to dark.' }),
    ).toBeInTheDocument();
    await userEvent.click(screen.getByRole('button', { name: /Theme: Light/ }));
    expect(root).toHaveClass('dark');
  });
});

describe('theme controls in the layouts', () => {
  it('the signed-in header toggles the theme', async () => {
    renderWithProviders(
      <TooltipProvider>
        <ConfirmProvider>
          <Routes>
            <Route element={<AppLayout />}>
              <Route path="/dashboard" element={<h1>Dashboard</h1>} />
            </Route>
          </Routes>
        </ConfirmProvider>
      </TooltipProvider>,
      { user: makeUser(), route: '/dashboard' },
    );
    await userEvent.click(screen.getByRole('button', { name: /Theme: Dark/ }));
    expect(root).not.toHaveClass('dark');
  });

  it('the account menu has no theme item', async () => {
    renderWithProviders(
      <TooltipProvider>
        <ConfirmProvider>
          <Routes>
            <Route element={<AppLayout />}>
              <Route path="/dashboard" element={<h1>Dashboard</h1>} />
            </Route>
          </Routes>
        </ConfirmProvider>
      </TooltipProvider>,
      { user: makeUser({ name: 'Ada Admin' }), route: '/dashboard' },
    );
    await userEvent.click(screen.getByRole('button', { name: 'Account menu for Ada Admin' }));
    expect(screen.getAllByRole('menuitem').map((item) => item.textContent?.trim())).toEqual([
      'Profile',
      'Keyboard shortcuts',
      'Sign out',
    ]);
  });

  it('the sign-in screen has the toggle too', async () => {
    renderWithProviders(
      <TooltipProvider>
        <Routes>
          <Route element={<AuthLayout />}>
            <Route path="/login" element={<p>form</p>} />
          </Route>
        </Routes>
      </TooltipProvider>,
      { route: '/login' },
    );
    await userEvent.click(screen.getByRole('button', { name: /Theme: Dark/ }));
    expect(root).not.toHaveClass('dark');
  });

  it('toasts follow the theme', async () => {
    renderWithProviders(
      <TooltipProvider>
        <ThemeToggle />
        <Toaster />
      </TooltipProvider>,
    );
    act(() => {
      toast('Saved');
    });
    const toaster = () => document.querySelector('[data-sonner-toaster]');
    await waitFor(() => expect(toaster()).toHaveAttribute('data-sonner-theme', 'dark'));
    await userEvent.click(screen.getByRole('button', { name: /Theme: Dark/ }));
    await waitFor(() => expect(toaster()).toHaveAttribute('data-sonner-theme', 'light'));
  });
});
