import { Outlet } from 'react-router';
import { Logo } from '@/components/shared/Logo';
import { ThemeToggle } from '@/components/shared/ThemeToggle';
import { AuthHero } from './AuthHero';

/** Full-screen navy gradient: an original hero on the left (large screens), a glass card with the form on the right. */
export default function AuthLayout() {
  return (
    <div className="bg-auth relative flex min-h-dvh flex-col overflow-x-hidden text-white">
      <header className="flex items-center justify-between px-6 py-6 lg:px-10">
        <Logo />
        <ThemeToggle className="text-white hover:bg-white/15 active:bg-white/20" />
      </header>
      <div className="mx-auto grid w-full max-w-[1200px] flex-1 items-center gap-8 px-4 pb-12 lg:grid-cols-2 lg:px-10">
        <div className="hidden lg:block">
          <AuthHero />
        </div>
        <main
          id="main-content"
          tabIndex={-1}
          className="auth-card bg-glass mx-auto w-full max-w-[440px] rounded-[24px] p-6 shadow-lg outline-none sm:p-8 lg:mx-0 lg:justify-self-center"
        >
          <Outlet />
        </main>
      </div>
    </div>
  );
}
