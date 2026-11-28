import { Alert } from '@/components/ui/alert';
import { formatWait } from '../use-countdown';

/**
 * "Too many attempts" with a live countdown. The assertive announcement carries the stable sentence only: the ticking
 * time is visual (aria-hidden) so a screen reader is not interrupted every second.
 */
export function RateLimitAlert({ remaining }: { remaining: number }) {
  return (
    <Alert tone="warning" title="Too many attempts">
      <span className="sr-only">Wait a moment before trying again.</span>
      <span aria-hidden="true">Try again in {formatWait(remaining)}.</span>
    </Alert>
  );
}
