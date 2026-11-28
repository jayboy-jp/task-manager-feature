import { Link } from 'react-router';
import { cn } from '@/lib/utils';
import { percent } from '../lib/stats';

export interface Segment {
  key: string;
  label: string;
  value: number;
  /** CSS colour, a design token such as `var(--success)`. */
  fill: string;
  /** Label colour that keeps >= 4.5:1 on the fill in both themes. */
  ink: 'light' | 'dark';
  /** Deep link to the filtered task list. */
  href: string;
}

const INK = { light: 'text-white', dark: 'text-[#0b1030]' } as const;

/** A block narrower than this share of the bar prints no number (it stays in the tooltip, legend and table). */
const MIN_LABEL_SHARE = 10;

/**
 * Tall segmented bar: one whole split into parts. Widths are proportional, a part at zero draws nothing, a 2px
 * surface gap (not a border) separates the blocks, and a block prints its count only when the text fits.
 */
export function SegmentedBar({ segments, label }: { segments: readonly Segment[]; label: string }) {
  const total = segments.reduce((sum, s) => sum + s.value, 0);
  const visible = segments.filter((s) => s.value > 0);

  return (
    <div>
      <div role="group" aria-label={label} className="flex h-7 gap-0.5">
        {visible.map((s) => {
          const share = percent(s.value, total);
          const showLabel = share >= MIN_LABEL_SHARE;
          return (
            <Link
              key={s.key}
              to={s.href}
              aria-label={`${s.label}: ${s.value} (${share}%). Show these tasks`}
              style={{ flexGrow: s.value, flexBasis: 0, backgroundColor: s.fill }}
              className={cn(
                'group relative flex min-w-1 animate-reveal-x items-center rounded px-2 text-xs font-semibold transition-[filter] hover:brightness-110 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
                INK[s.ink],
              )}
            >
              {showLabel ? <span aria-hidden="true">{s.value}</span> : null}
              <span
                role="presentation"
                className="pointer-events-none absolute bottom-full left-0 z-10 mb-1.5 hidden whitespace-nowrap rounded-md border border-border bg-surface-raised px-2 py-1 text-xs font-medium text-foreground shadow-md group-hover:block group-focus-visible:block"
              >
                <strong className="font-semibold">{s.value}</strong> {s.label.toLowerCase()} · {share}%
              </span>
            </Link>
          );
        })}
      </div>
      <ul className="mt-3 flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-muted-foreground">
        {segments.map((s) => (
          <li key={s.key} className="inline-flex items-center gap-1.5">
            <span aria-hidden="true" className="size-2.5 rounded-sm" style={{ backgroundColor: s.fill }} />
            {s.label}
          </li>
        ))}
      </ul>
    </div>
  );
}
