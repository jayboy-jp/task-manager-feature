import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Outlet, useLocation, useNavigate } from 'react-router';
import { SmartAddDialog } from '@/features/ai/SmartAddDialog';
import { useHotkeys } from '@/hooks/use-hotkeys';
import { useMediaQuery } from '@/hooks/use-media-query';
import { useAuth } from '@/lib/auth-context';
import { STORAGE_KEYS } from '@/lib/constants';
import { appEvents } from '@/lib/events';
import { ConnectionBanner } from './ConnectionBanner';
import { ShortcutsDialog } from './ShortcutsDialog';
import { Sidebar } from './Sidebar';
import { Topbar } from './Topbar';

function readCollapsed(): boolean {
  try {
    return localStorage.getItem(STORAGE_KEYS.sidebarCollapsed) === '1';
  } catch {
    return false;
  }
}

/** One key per page: `/admin/*` pages are told apart by their second segment, everything else by its first. */
function pageKey(pathname: string): string {
  const [first, second] = pathname.split('/').filter(Boolean);
  return first === 'admin' ? `admin/${second ?? ''}` : (first ?? '');
}

/** Global commands: the `task:new` event opens the drawer route, and the keyboard shortcuts of docs/ux-spec.md 6. */
function useAppCommands() {
  const navigate = useNavigate();
  const { pathname, search } = useLocation();
  const { isAdmin } = useAuth();
  const here = useRef({ pathname, search });
  here.current = { pathname, search };

  useEffect(
    () =>
      appEvents.on('task:new', (options) => {
        const { pathname: path, search: query } = here.current;
        const admin = path.startsWith('/admin/tasks');
        const inTasks = admin || path.startsWith('/tasks');
        // Keep the current filters when already on a task list, so closing the drawer returns to the same view.
        navigate(
          { pathname: `${admin ? '/admin/tasks' : '/tasks'}/new`, search: inTasks ? query : '' },
          { state: options },
        );
      }),
    [navigate],
  );

  useHotkeys({
    n: () => appEvents.emit('task:new'),
    q: () => appEvents.emit('smart-add:open'),
    '/': () => appEvents.emit('search:focus'),
    '?': () => appEvents.emit('shortcuts:help'),
    'g d': () => navigate('/dashboard'),
    'g t': () => navigate('/tasks'),
    ...(isAdmin ? { 'g u': () => navigate('/admin/users'), 'g l': () => navigate('/admin/audit-log') } : {}),
  });
}

/**
 * The signed-in shell: a full-width gradient header, then the sidebar (225px, icon rail on tablets or when
 * collapsed, drawer on phones) beside the page. Pages render in the `<Outlet />` (or in `children`, used by the
 * 404 page).
 */
export default function AppLayout({ children }: { children?: ReactNode }) {
  const wide = useMediaQuery('(min-width: 1280px)');
  const [collapsed, setCollapsed] = useState(readCollapsed);
  const { pathname } = useLocation();
  useAppCommands();

  const toggle = () =>
    setCollapsed((current) => {
      try {
        localStorage.setItem(STORAGE_KEYS.sidebarCollapsed, current ? '0' : '1');
      } catch {
        // not persisted: fine
      }
      return !current;
    });

  return (
    <div className="flex min-h-dvh flex-col">
      <ConnectionBanner />
      <Topbar />
      <div className="flex min-w-0 flex-1">
        <Sidebar rail={!wide || collapsed} canToggle={wide} onToggle={toggle} />
        <main
          id="main-content"
          tabIndex={-1}
          className="mx-auto w-full min-w-0 max-w-[1280px] flex-1 px-4 py-5 outline-none md:px-5 lg:px-5"
        >
          {/* Keyed per page, not per URL, so opening the task drawer (/tasks/:id) does not replay the entrance. */}
          <div key={pageKey(pathname)} className="animate-page-in">
            {children ?? <Outlet />}
          </div>
        </main>
      </div>
      <ShortcutsDialog />
      <SmartAddDialog />
    </div>
  );
}
