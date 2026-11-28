import { useQueryClient } from '@tanstack/react-query';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Alert } from '@/components/ui/alert';
import { API_BASE } from '@/lib/constants';
import { appEvents } from '@/lib/events';

type Connection = 'ok' | 'offline' | 'unreachable' | 'recovered';

const BACKOFF = [3000, 6000, 12000, 30000];

/**
 * Offline and server-down banner (docs/ux-spec.md 5.14). "Unreachable" needs two consecutive network failures so
 * one dropped request does not flash a banner; while it shows, /api/health is polled with back-off (3 s up to 30 s).
 * On recovery it turns green for 3 s and every active query refetches.
 */
export function ConnectionBanner() {
  const queryClient = useQueryClient();
  const [state, setState] = useState<Connection>(() => (navigator.onLine ? 'ok' : 'offline'));
  const failures = useRef(0);
  const attempt = useRef(0);
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

  const recover = useCallback(() => {
    failures.current = 0;
    attempt.current = 0;
    clearTimeout(timer.current);
    setState((current) => {
      if (current === 'ok' || current === 'recovered') return current;
      void queryClient.refetchQueries({ type: 'active' });
      return 'recovered';
    });
  }, [queryClient]);

  const poll = useCallback(async () => {
    try {
      const response = await fetch(`${API_BASE}/health`, { cache: 'no-store' });
      if (response.ok) return recover();
    } catch {
      // still down: back off and try again
    }
    const delay = BACKOFF[Math.min(attempt.current, BACKOFF.length - 1)];
    attempt.current += 1;
    timer.current = setTimeout(() => void poll(), delay);
  }, [recover]);

  useEffect(() => {
    const off = appEvents.on('api:reachable', (reachable) => {
      if (reachable) return recover();
      failures.current += 1;
      if (failures.current >= 2 && navigator.onLine) {
        setState('unreachable');
        clearTimeout(timer.current);
        timer.current = setTimeout(() => void poll(), BACKOFF[0]);
      }
    });
    const goOffline = () => setState('offline');
    const goOnline = () => recover();
    window.addEventListener('offline', goOffline);
    window.addEventListener('online', goOnline);
    return () => {
      off();
      window.removeEventListener('offline', goOffline);
      window.removeEventListener('online', goOnline);
      clearTimeout(timer.current);
    };
  }, [poll, recover]);

  useEffect(() => {
    if (state !== 'recovered') return;
    const hide = setTimeout(() => setState('ok'), 3000);
    return () => clearTimeout(hide);
  }, [state]);

  if (state === 'ok') return null;
  return (
    <div className="px-4 pt-3 md:px-6 lg:px-8">
      {state === 'offline' && (
        <Alert tone="warning">You&apos;re offline. We&apos;ll reconnect automatically.</Alert>
      )}
      {state === 'unreachable' && (
        <Alert
          tone="warning"
          action={
            <Button size="sm" variant="outline" onClick={() => void poll()}>
              Retry now
            </Button>
          }
        >
          Can&apos;t reach the server. Retrying...
        </Alert>
      )}
      {state === 'recovered' && <Alert tone="success">Back online</Alert>}
    </div>
  );
}
