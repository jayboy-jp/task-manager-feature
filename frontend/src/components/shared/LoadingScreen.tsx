import { Logo } from '@/components/shared/Logo';
import { Skeleton } from '@/components/ui/skeleton';

/** Splash while the session is restored, so protected routes never flash the login page. */
export function LoadingScreen({ label = 'Loading' }: { label?: string }) {
  return (
    <div role="status" aria-live="polite" className="grid min-h-dvh place-items-center bg-background">
      <div className="flex flex-col items-center gap-5">
        <Logo />
        <Skeleton className="h-1.5 w-32 rounded-full" />
        <span className="sr-only">{label}</span>
      </div>
    </div>
  );
}
