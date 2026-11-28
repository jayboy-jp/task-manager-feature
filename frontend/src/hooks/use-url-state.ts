import { useCallback, useMemo } from 'react';
import { useSearchParams } from 'react-router';

export type UrlPatch = Record<string, string | number | null | undefined>;

/**
 * State that lives in the query string (filters, tab, sort, page, view), so every screen state is a shareable,
 * reload-safe, back-button-friendly link. `update` merges a patch: `null`, `undefined` and `''` delete the key.
 * Filter changes should `replace` (no history entry per keystroke); navigations like a page change may push.
 */
export function useUrlState() {
  const [params, setParams] = useSearchParams();

  const update = useCallback(
    (patch: UrlPatch, options: { replace?: boolean } = { replace: true }) => {
      setParams(
        (current) => {
          const next = new URLSearchParams(current);
          for (const [key, value] of Object.entries(patch)) {
            if (value === null || value === undefined || value === '') next.delete(key);
            else next.set(key, String(value));
          }
          return next;
        },
        { replace: options.replace ?? true },
      );
    },
    [setParams],
  );

  return useMemo(() => ({ params, update }), [params, update]);
}
