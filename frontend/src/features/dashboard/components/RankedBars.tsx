import type { ComponentType } from 'react';
import { Link } from 'react-router';

export interface RankedRow {
  key: string;
  label: string;
  value: number;
  fill: string;
  href: string;
  icon: ComponentType<{ className?: string; 'aria-hidden'?: boolean | 'true' | 'false' }>;
}

/**
 * Ranked horizontal bars in a fixed natural order (not sorted by size: urgent to low reads as a scale). One
 * baseline for every bar, so close values compare exactly. The value sits at the tip of each bar.
 */
export function RankedBars({ rows }: { rows: readonly RankedRow[] }) {
  const max = Math.max(1, ...rows.map((r) => r.value));
  return (
    <ul className="space-y-1">
      {rows.map((row) => {
        const Icon = row.icon;
        return (
          <li key={row.key}>
            <Link
              to={row.href}
              className="group grid grid-cols-[5.5rem_1fr] items-center gap-3 rounded-md px-1 py-1.5 transition-colors hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:grid-cols-[6rem_1fr]"
            >
              <span className="flex items-center gap-1.5 text-sm text-foreground">
                <Icon className="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                {row.label}
              </span>
              <span className="flex items-center gap-2">
                <span
                  aria-hidden="true"
                  className="h-2.5 origin-left animate-grow-x rounded-l-none rounded-r-[4px] transition-[width] duration-200"
                  style={{
                    width: `${(row.value / max) * 100}%`,
                    minWidth: row.value > 0 ? 6 : 0,
                    maxWidth: 'calc(100% - 2rem)',
                    backgroundColor: row.fill,
                  }}
                />
                <span className="text-sm font-medium tabular-nums text-foreground">{row.value}</span>
              </span>
              {/* The name comes from the visible text ("Urgent 1"), so it always contains what is on screen. */}
              <span className="sr-only">tasks. Show these tasks</span>
            </Link>
          </li>
        );
      })}
    </ul>
  );
}
