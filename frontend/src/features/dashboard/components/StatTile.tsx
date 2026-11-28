import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Link } from 'react-router';
import { cn } from '@/lib/utils';

interface StatTileProps {
  label: string;
  value: ReactNode;
  /** The line under the number ("3 in progress"). */
  sub: string;
  href: string;
  icon: LucideIcon;
  /** `danger` is used for the overdue count while it is above zero; colour is never the only signal (icon + label). */
  tone?: 'default' | 'danger';
  /** Optional element under the sub line, e.g. a completion meter. */
  footer?: ReactNode;
  className?: string;
}

/** A KPI card (pale blue gradient, big number) that links to the filtered task list. */
export function StatTile({
  label,
  value,
  sub,
  href,
  icon: Icon,
  tone = 'default',
  footer,
  className,
}: StatTileProps) {
  const danger = tone === 'danger';
  return (
    <Link
      to={href}
      className={cn(
        'group flex flex-col gap-3 rounded-lg border p-4 shadow-sm sm:p-5 transition-[box-shadow,translate] duration-200 ease-out hover:-translate-y-0.5 hover:shadow-md motion-reduce:hover:translate-y-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
        danger ? 'border-danger/40 bg-danger-soft' : 'border-[var(--highlight-border)] bg-highlight',
        className,
      )}
    >
      <span className="text-base font-medium text-foreground">{label}</span>
      <span className="flex min-w-0 items-center gap-2 sm:gap-3">
        <span
          className={cn(
            'grid size-10 shrink-0 place-items-center rounded-lg bg-surface shadow-xs',
            danger ? 'text-danger-text' : 'text-primary-text',
          )}
        >
          <Icon className="size-5" aria-hidden="true" strokeWidth={1.75} />
        </span>
        <span
          className={cn(
            'min-w-0 text-[32px] font-semibold leading-9 tracking-tight tabular-nums sm:text-[40px] sm:leading-[44px]',
            danger ? 'text-danger-text' : 'text-foreground',
          )}
        >
          {value}
        </span>
      </span>
      <span className="text-sm text-muted-foreground">{sub}</span>
      {footer}
    </Link>
  );
}
