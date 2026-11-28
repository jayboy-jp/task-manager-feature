import { PanelLeftClose, PanelLeftOpen, ShieldCheck } from 'lucide-react';
import { NavLink } from 'react-router';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { useAuth } from '@/lib/auth-context';
import { cn } from '@/lib/utils';
import { NAV_GROUPS, type NavItem } from './nav';

interface NavLinksProps {
  /** Icon rail: labels hidden, shown as tooltips instead. */
  rail?: boolean;
  /** Draw the canvas-coloured "notch" on the active item: only right where the nav sits flush against the page. */
  notch?: boolean;
  onNavigate?: () => void;
}

/** The nav list on the navy gradient, shared by the desktop sidebar and the mobile drawer. */
export function NavLinks({ rail = false, notch = false, onNavigate }: NavLinksProps) {
  const { isAdmin } = useAuth();

  const link = (item: NavItem) => {
    const anchor = (
      <NavLink
        key={item.to}
        to={item.to}
        onClick={onNavigate}
        aria-label={rail ? item.label : undefined}
        className={({ isActive }) =>
          cn(
            'group/nav relative flex h-11 items-center gap-3 rounded-lg px-3 text-base font-medium text-white transition-colors duration-200 hover:bg-white/10',
            rail && 'justify-center px-0',
            isActive && 'bg-white/10',
            isActive && notch && 'nav-notch',
          )
        }
      >
        <item.icon
          className="size-6 shrink-0 transition-transform duration-200 ease-out group-hover/nav:translate-x-0.5 motion-reduce:transition-none"
          strokeWidth={1.5}
          aria-hidden="true"
        />
        {!rail && <span className="truncate">{item.label}</span>}
      </NavLink>
    );
    if (!rail) return <li key={item.to}>{anchor}</li>;
    return (
      <li key={item.to}>
        <Tooltip>
          <TooltipTrigger asChild>{anchor}</TooltipTrigger>
          <TooltipContent side="right">{item.label}</TooltipContent>
        </Tooltip>
      </li>
    );
  };

  return (
    <nav aria-label="Main" className="flex flex-col gap-6">
      {NAV_GROUPS.filter((group) => !group.adminOnly || isAdmin).map((group) => (
        <div key={group.label}>
          {rail ? (
            <div role="presentation" className="mx-3 mb-2 h-px bg-white/20" />
          ) : (
            <p className="mb-2 flex items-center gap-1.5 px-3 text-xs font-semibold uppercase tracking-wider text-white/70">
              {group.adminOnly && <ShieldCheck className="size-3.5" aria-hidden="true" />}
              {group.label}
            </p>
          )}
          <ul className="flex flex-col gap-1">{group.items.map(link)}</ul>
        </div>
      ))}
    </nav>
  );
}

interface SidebarProps {
  /** True on the 768-1279px rail, or when the user collapsed the desktop sidebar. */
  rail: boolean;
  /** Only offered at >= 1280px. */
  canToggle: boolean;
  onToggle: () => void;
}

/** 225px gradient column under the header (a 72px icon rail when collapsed); the active link merges into the page. */
export function Sidebar({ rail, canToggle, onToggle }: SidebarProps) {
  // currentColor tints keep the button readable on every part of the gradient and in both themes (the colour token
  // is navy on the light theme's pale lower half and near-white on the dark theme).
  const toggle = (
    <button
      type="button"
      onClick={onToggle}
      aria-label={rail ? 'Expand sidebar' : 'Collapse sidebar'}
      className={cn(
        'group/toggle flex h-10 w-full items-center gap-2.5 overflow-hidden whitespace-nowrap rounded-lg bg-current/10 px-3 text-sm font-semibold text-[var(--sidebar-foot)] transition-[background-color,scale] duration-200 hover:bg-current/20 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current active:scale-[0.98]',
        rail && 'justify-center px-0',
      )}
    >
      {rail ? (
        <PanelLeftOpen
          className="size-5 shrink-0 transition-transform duration-200 group-hover/toggle:translate-x-0.5 motion-reduce:transition-none"
          aria-hidden="true"
        />
      ) : (
        <>
          <PanelLeftClose
            className="size-5 shrink-0 transition-transform duration-200 group-hover/toggle:-translate-x-0.5 motion-reduce:transition-none"
            aria-hidden="true"
          />
          Collapse sidebar
        </>
      )}
    </button>
  );

  return (
    <aside
      className={cn(
        'sticky top-[var(--header-h)] hidden h-[calc(100dvh-var(--header-h))] shrink-0 flex-col bg-sidebar transition-[width] duration-200 md:flex',
        rail ? 'w-[72px]' : 'w-[225px]',
      )}
    >
      <div className={cn('flex-1 overflow-y-auto py-5 pl-3', rail ? 'pr-0 pl-3' : 'pr-0')}>
        <NavLinks rail={rail} notch />
      </div>
      {canToggle && (
        <div className="p-3">
          {rail ? (
            <Tooltip>
              <TooltipTrigger asChild>{toggle}</TooltipTrigger>
              <TooltipContent side="right">Expand sidebar</TooltipContent>
            </Tooltip>
          ) : (
            toggle
          )}
        </div>
      )}
    </aside>
  );
}
