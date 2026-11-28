import { useIsFetching, useIsMutating } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { useNavigation } from 'react-router';

/** Work shorter than this never shows the bar, so quick cache hits do not flicker. */
const SHOW_AFTER_MS = 200;
const FINISH_MS = 250;

type Phase = 'hidden' | 'running' | 'finishing';

/**
 * Slim gradient bar across the top of the viewport while a navigation, a query or a mutation is in flight for
 * more than 200ms. It trickles towards 90% and snaps to 100% before fading out. Purely decorative (the pages
 * have their own skeletons and live regions), hence `aria-hidden`. Must render inside a data router.
 */
export function TopProgress() {
  const navigation = useNavigation();
  const busy = useIsFetching() + useIsMutating() > 0 || navigation.state !== 'idle';
  const [phase, setPhase] = useState<Phase>('hidden');

  useEffect(() => {
    if (busy) {
      if (phase === 'running') return;
      if (phase === 'finishing') {
        setPhase('running'); // new work arrived while the bar was fading out
        return;
      }
      const timer = setTimeout(() => setPhase('running'), SHOW_AFTER_MS);
      return () => clearTimeout(timer);
    }
    if (phase === 'running') {
      setPhase('finishing'); // a bar that actually appeared gets to finish
      return;
    }
    if (phase === 'finishing') {
      const timer = setTimeout(() => setPhase('hidden'), FINISH_MS);
      return () => clearTimeout(timer);
    }
  }, [busy, phase]);

  if (phase === 'hidden') return null;
  return (
    <div aria-hidden="true" data-phase={phase} className="top-progress">
      <div className="top-progress-bar" />
    </div>
  );
}
