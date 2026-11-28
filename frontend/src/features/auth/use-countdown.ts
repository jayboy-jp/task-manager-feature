import { useCallback, useEffect, useState } from 'react';

export interface Countdown {
  /** Whole seconds left, 0 when idle or finished. */
  remaining: number;
  active: boolean;
  start: (seconds: number) => void;
  reset: () => void;
}

/**
 * Counts down once per second from a `Retry-After` value. Based on a wall-clock deadline rather
 * than decrementing a counter, so a throttled background tab catches up the moment it wakes.
 */
export function useCountdown(): Countdown {
  const [deadline, setDeadline] = useState<number | null>(null);
  const [remaining, setRemaining] = useState(0);

  useEffect(() => {
    if (deadline === null) return undefined;
    const tick = (): void => {
      const left = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
      setRemaining(left);
      if (left === 0) setDeadline(null);
    };
    tick();
    const id = window.setInterval(tick, 1000);
    return () => window.clearInterval(id);
  }, [deadline]);

  const start = useCallback((seconds: number) => {
    setDeadline(Date.now() + Math.max(1, Math.round(seconds)) * 1000);
  }, []);
  const reset = useCallback(() => {
    setDeadline(null);
    setRemaining(0);
  }, []);

  return { remaining, active: remaining > 0, start, reset };
}

/** "4 min" while there is a minute or more to go (rounded up), otherwise "42 s". */
export function formatWait(seconds: number): string {
  return seconds >= 60 ? `${Math.ceil(seconds / 60)} min` : `${Math.max(1, seconds)} s`;
}
