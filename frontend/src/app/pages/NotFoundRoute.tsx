import AppLayout from '@/app/layouts/AppLayout';
import NotFoundPage from '@/app/pages/NotFoundPage';
import { useAuth } from '@/lib/auth-context';

/** The 404 for unknown URLs: inside the shell when signed in, bare (no sidebar) when signed out. */
export default function NotFoundRoute() {
  const { status } = useAuth();
  if (status === 'loading') return null;
  return status === 'authenticated' ? (
    <AppLayout>
      <NotFoundPage />
    </AppLayout>
  ) : (
    <NotFoundPage />
  );
}
