import { useLocation, useNavigate } from 'react-router';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { useAuth } from '@/lib/auth-context';

/** Non-dismissable: shown when the refresh token is rejected mid-session (docs/ux-spec.md 5.14). */
export function SessionExpiredDialog() {
  const { sessionExpired, dismissSessionExpired } = useAuth();
  const location = useLocation();
  const navigate = useNavigate();

  const signIn = () => {
    const next = encodeURIComponent(`${location.pathname}${location.search}`);
    dismissSessionExpired();
    navigate(`/login?reason=session_expired&next=${next}`, { replace: true });
  };

  return (
    <AlertDialog open={sessionExpired}>
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Your session has ended</AlertDialogTitle>
          <AlertDialogDescription>
            For your security you&apos;ve been signed out. Sign in again to pick up where you left off.
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogAction onClick={signIn}>Sign in</AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  );
}
