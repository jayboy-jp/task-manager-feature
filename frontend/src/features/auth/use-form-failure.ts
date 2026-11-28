import { useCallback, useState } from 'react';
import type { FieldValues, Path, UseFormReturn } from 'react-hook-form';
import { ApiError } from '@/lib/api-client';
import { errorMessage } from '@/lib/errors';
import { useCountdown } from './use-countdown';

/** Seconds to wait when a 429 arrives without a usable Retry-After header. */
const DEFAULT_WAIT = 60;

/**
 * Turns a failed submit into UI state, the same way on every auth form: a 422 is mapped onto the inputs (server field
 * names to form field names through `fieldMap`) and the first one is focused, a 429 starts a live countdown, and
 * anything else becomes a banner message. Codes a screen handles itself are passed through `onCode`.
 */
export function useFormFailure<T extends FieldValues>(
  form: UseFormReturn<T>,
  fieldMap: Record<string, Path<T>>,
) {
  const [message, setMessage] = useState<string | null>(null);
  const countdown = useCountdown();
  const { setError, setFocus } = form;
  const { start, reset } = countdown;

  const clear = useCallback(() => {
    setMessage(null);
    reset();
  }, [reset]);

  const handle = useCallback(
    (error: unknown): ApiError | null => {
      setMessage(null);
      if (!(error instanceof ApiError)) {
        setMessage(errorMessage(error));
        return null;
      }
      if (error.status === 429) {
        start(error.retryAfter ?? DEFAULT_WAIT);
        return error;
      }
      if (error.status === 422 && error.fields) {
        const targets = Object.entries(error.fields)
          .map(([field, messages]) => [fieldMap[field], messages[0]] as const)
          .filter(
            (entry): entry is readonly [Path<T>, string] => entry[0] !== undefined && entry[1] !== undefined,
          );
        targets.forEach(([name, text]) => setError(name, { type: 'server', message: text }));
        const first = targets[0];
        if (first) setFocus(first[0]);
        else setMessage(error.message);
        return error;
      }
      // 400, 401, 403, 409 and 5xx: the screen decides via the returned error, otherwise show the generic copy.
      setMessage(errorMessage(error));
      return error;
    },
    [fieldMap, setError, setFocus, start],
  );

  return { message, setMessage, countdown, handle, clear };
}
