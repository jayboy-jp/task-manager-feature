import { useCallback, useMemo } from 'react';
import { useLocation, useNavigate, useParams, useSearchParams } from 'react-router';
import type { TaskStatus } from '@/lib/types';
import type { TaskFormValues } from './schemas';
import { clearedFilters, parseFilters, writeFilters, type TaskFilters, type TaskView } from './filters';

export type OpenTask = { kind: 'new' } | { kind: 'edit'; id: number } | null;

/** State carried by `navigate('/tasks/new', { state })`: a column's "+" and the `task:new` event preselect a status. */
export interface DrawerState {
  status?: TaskStatus;
  /** Smart add's "Open in editor" hands over what it parsed. */
  prefill?: Partial<TaskFormValues>;
}

/**
 * The URL is the single source of truth: filters and view live in the query string, the open task in the path
 * (`<base>/new`, `<base>/<id>`), so every state is a link and the back button closes the drawer.
 */
export function useTaskFilters(base: string) {
  const [params, setParams] = useSearchParams();
  const navigate = useNavigate();
  const location = useLocation();
  const { '*': splat = '' } = useParams();

  const filters = useMemo(() => parseFilters(params), [params]);
  const view: TaskView = params.get('view') === 'board' ? 'board' : 'list';

  const openTask: OpenTask = useMemo(() => {
    if (splat === 'new') return { kind: 'new' };
    if (/^[1-9]\d*$/.test(splat)) return { kind: 'edit', id: Number(splat) };
    return null;
  }, [splat]);
  const drawerState = (location.state ?? null) as DrawerState | null;

  /** Any filter change returns to page 1 unless the patch sets the page itself. */
  const setFilters = useCallback(
    (patch: Partial<TaskFilters>, options: { replace?: boolean } = {}) => {
      setParams(
        (prev) => {
          const merged = { ...parseFilters(prev), ...patch };
          if (patch.page === undefined) merged.page = 1;
          return writeFilters(prev, merged);
        },
        { replace: options.replace ?? false },
      );
    },
    [setParams],
  );

  const clearFilters = useCallback(() => {
    setParams((prev) => writeFilters(prev, clearedFilters(parseFilters(prev))));
  }, [setParams]);

  const setView = useCallback(
    (next: TaskView) => {
      setParams(
        (prev) => {
          const out = new URLSearchParams(prev);
          if (next === 'board') {
            out.set('view', 'board');
            out.delete('page');
          } else {
            out.delete('view');
          }
          return out;
        },
        { replace: true },
      );
    },
    [setParams],
  );

  const openDrawer = useCallback(
    (target: 'new' | number, state?: DrawerState) =>
      navigate({ pathname: `${base}/${target}`, search: location.search }, { state }),
    [navigate, base, location.search],
  );

  /** Replaces the drawer entry, so the back button never re-opens a drawer that was just closed or saved. */
  const closeDrawer = useCallback(
    () => navigate({ pathname: base, search: location.search }, { replace: true }),
    [navigate, base, location.search],
  );

  /** Path of a task's drawer that keeps the current filters, for the title links. */
  const taskHref = useCallback((id: number) => `${base}/${id}${location.search}`, [base, location.search]);

  return {
    filters,
    view,
    openTask,
    drawerState,
    setFilters,
    clearFilters,
    setView,
    openDrawer,
    closeDrawer,
    taskHref,
  };
}
