import { Navigate, Outlet, useLocation, useSearchParams } from 'react-router';
import { LoadingScreen } from '@/components/shared/LoadingScreen';
import { useAuth } from '@/lib/auth-context';
import { safeNextPath } from '@/features/auth/redirect';
import ForbiddenPage from '@/app/pages/ForbiddenPage';

/** Signed-in users only. While the session is being restored a splash shows, so the login page never flashes. */
export function RequireAuth() {
  const { status, sessionExpired } = useAuth();
  const location = useLocation();

  if (status === 'loading') return <LoadingScreen />;
  if (status === 'unauthenticated') {
    // After a mid-session expiry the "Your session has ended" dialog (RootLayout) owns the redirect.
    if (sessionExpired) return <LoadingScreen label="Signing out" />;
    const next = encodeURIComponent(`${location.pathname}${location.search}`);
    return <Navigate to={`/login?next=${next}`} replace />;
  }
  return <Outlet />;
}

/** Admin-only routes. A regular user sees the 403 page in place (the URL is kept); the API enforces it anyway. */
export function RequireAdmin() {
  const { isAdmin } = useAuth();
  return isAdmin ? <Outlet /> : <ForbiddenPage />;
}

/** Auth screens: signed-in users are sent on to `next` (same-origin paths only) or the dashboard. */
export function PublicOnly() {
  const { status } = useAuth();
  const [params] = useSearchParams();

  if (status === 'loading') return <LoadingScreen />;
  if (status === 'authenticated') return <Navigate to={safeNextPath(params.get('next'))} replace />;
  return <Outlet />;
}
