import { useRef, useState, type KeyboardEvent } from 'react';
import { dayOfMonth, formatShortIsoDate, monthOfIsoDate } from '../lib/dates';

export interface DayCount {
  date: string;
  count: number;
}

const PLOT_HEIGHT = 148;
const MAX_COLUMN = 24;

/** Rounds the maximum up to a clean tick (1, 2, 4, 5, 10, 20, 40, 50 ...) so the axis reads in whole numbers. */
// eslint-disable-next-line react-refresh/only-export-components -- a pure helper kept next to its only consumer
export function niceMax(max: number): number {
  if (max <= 4) return 4;
  const magnitude = 10 ** Math.floor(Math.log10(max));
  for (const step of [1, 2, 4, 5, 10]) {
    if (step * magnitude >= max) return step * magnitude;
  }
  return 10 * magnitude;
}

/**
 * Completed per day: thin columns of one colour (the done token), hairline solid grid, 2px gaps instead of strokes.
 * Plain HTML/CSS so it scales with the card and needs no chart library. Each column is a roving-tabindex button:
 * the tooltip shows on hover and on keyboard focus, and the figure's table twin carries every value anyway.
 */
export function DailyChart({ days }: { days: readonly DayCount[] }) {
  const [active, setActive] = useState<number | null>(null);
  const [focusIndex, setFocusIndex] = useState(days.length - 1);
  const buttons = useRef<(HTMLButtonElement | null)[]>([]);

  const top = niceMax(Math.max(0, ...days.map((d) => d.count)));
  const ticks = [top, top / 2, 0];
  const total = days.reduce((sum, d) => sum + d.count, 0);

  const move = (event: KeyboardEvent, index: number) => {
    const next =
      event.key === 'ArrowRight'
        ? Math.min(days.length - 1, index + 1)
        : event.key === 'ArrowLeft'
          ? Math.max(0, index - 1)
          : event.key === 'Home'
            ? 0
            : event.key === 'End'
              ? days.length - 1
              : null;
    if (next === null) return;
    event.preventDefault();
    setFocusIndex(next);
    buttons.current[next]?.focus();
  };

  return (
    <div>
      <div className="grid grid-cols-[1.5rem_1fr] gap-x-2">
        {/* Y axis: tick labels line up with the hairlines. */}
        <div
          aria-hidden="true"
          className="relative text-right text-xs tabular-nums text-muted-foreground"
          style={{ height: PLOT_HEIGHT }}
        >
          {ticks.map((tick, i) => (
            <span
              key={tick}
              className="absolute right-0 -translate-y-1/2 leading-none"
              style={{ top: `${(i / 2) * 100}%` }}
            >
              {tick}
            </span>
          ))}
        </div>

        <div className="relative" style={{ height: PLOT_HEIGHT }}>
          {ticks.map((tick, i) => (
            <div
              key={tick}
              aria-hidden="true"
              className={
                i === 2
                  ? 'absolute inset-x-0 border-t border-border-strong'
                  : 'absolute inset-x-0 border-t border-border'
              }
              style={{ top: `${(i / 2) * 100}%` }}
            />
          ))}
          <div
            role="group"
            aria-label={`Tasks completed per day, last ${days.length} days, ${total} in total`}
            className="absolute inset-0 flex items-end gap-0.5"
          >
            {days.map((day, index) => {
              const height = day.count === 0 ? 0 : Math.max(4, (day.count / top) * PLOT_HEIGHT);
              const shown = active === index;
              return (
                <div key={day.date} className="relative flex h-full flex-1 items-end justify-center">
                  <button
                    type="button"
                    ref={(el) => {
                      buttons.current[index] = el;
                    }}
                    tabIndex={index === focusIndex ? 0 : -1}
                    aria-label={`${formatShortIsoDate(day.date)}: ${day.count} completed`}
                    onPointerEnter={() => setActive(index)}
                    onPointerLeave={() => setActive((a) => (a === index ? null : a))}
                    onFocus={() => {
                      setActive(index);
                      setFocusIndex(index);
                    }}
                    onBlur={() => setActive((a) => (a === index ? null : a))}
                    onKeyDown={(event) => move(event, index)}
                    className="group flex h-full w-full items-end justify-center rounded-sm focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring"
                  >
                    <span
                      aria-hidden="true"
                      className="block w-full origin-bottom animate-grow-y rounded-t-[4px] transition-[height,filter] duration-200 group-hover:brightness-110"
                      style={{
                        height,
                        maxWidth: MAX_COLUMN,
                        backgroundColor: 'var(--success)',
                        filter: shown ? 'brightness(1.1)' : undefined,
                      }}
                    />
                  </button>
                  {shown ? (
                    <div
                      role="presentation"
                      className="pointer-events-none absolute z-10 -translate-x-1/2 whitespace-nowrap rounded-md border border-border bg-surface-raised px-2 py-1 text-xs text-muted-foreground shadow-md"
                      style={{ left: '50%', bottom: height + 8 }}
                    >
                      <strong className="block text-sm font-semibold text-foreground">
                        {day.count} {day.count === 1 ? 'task' : 'tasks'}
                      </strong>
                      {formatShortIsoDate(day.date)}
                    </div>
                  ) : null}
                </div>
              );
            })}
          </div>
        </div>
      </div>

      {/* X axis: day of month, with the month under the first column and under every 1st. */}
      <div aria-hidden="true" className="mt-1.5 grid grid-cols-[1.5rem_1fr] gap-x-2">
        <span />
        <div className="flex gap-0.5 text-xs tabular-nums text-muted-foreground">
          {days.map((day, index) => {
            const dom = dayOfMonth(day.date);
            const showMonth = index === 0 || dom === 1;
            return (
              <span
                key={day.date}
                className={`flex-1 text-center leading-4 ${index % 2 === 0 ? '' : 'max-sm:invisible'}`}
              >
                {dom}
                <span className="block h-4 truncate">{showMonth ? monthOfIsoDate(day.date) : ''}</span>
              </span>
            );
          })}
        </div>
      </div>
    </div>
  );
}
