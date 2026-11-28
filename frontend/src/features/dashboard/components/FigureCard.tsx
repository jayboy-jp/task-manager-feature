import { useId, useState, type ReactNode } from 'react';
import { Table2, BarChart3 } from 'lucide-react';
import { cn } from '@/lib/utils';

export interface FigureTable {
  /** Column headers; the first column names the row. */
  columns: readonly string[];
  rows: readonly (readonly (string | number)[])[];
}

interface FigureCardProps {
  title: string;
  description?: string;
  table: FigureTable;
  /** Dims the figure while a refetch runs (the previous render stays on screen). */
  busy?: boolean;
  className?: string;
  children: ReactNode;
}

/**
 * Card around one figure. Every figure has a "View as table" twin: the WCAG-clean equivalent of the graphic,
 * so no value is only reachable through colour, hover or a tooltip.
 */
export function FigureCard({
  title,
  description,
  table,
  busy = false,
  className,
  children,
}: FigureCardProps) {
  const [asTable, setAsTable] = useState(false);
  const bodyId = useId();
  const headingId = useId();
  const ToggleIcon = asTable ? BarChart3 : Table2;

  return (
    <section
      aria-labelledby={headingId}
      className={cn('flex flex-col rounded-lg bg-surface shadow-sm p-5', className)}
    >
      <header className="mb-4 flex items-start justify-between gap-3">
        <div className="min-w-0">
          <h2 id={headingId} className="text-xl font-medium text-foreground">
            {title}
          </h2>
          {description ? (
            <p className="mt-0.5 text-xs font-medium text-muted-foreground">{description}</p>
          ) : null}
        </div>
        <button
          type="button"
          aria-pressed={asTable}
          aria-controls={bodyId}
          onClick={() => setAsTable((v) => !v)}
          className="-mr-1.5 inline-flex h-7 shrink-0 items-center gap-1.5 rounded-md px-2 text-xs font-medium text-muted-foreground transition-colors hover:bg-surface-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
        >
          <ToggleIcon className="size-4" aria-hidden="true" />
          {asTable ? 'View as chart' : 'View as table'}
        </button>
      </header>
      <div
        id={bodyId}
        className={cn('min-w-0 flex-1 transition-opacity', busy && 'opacity-70')}
        aria-busy={busy}
      >
        {asTable ? <DataTable caption={title} table={table} /> : children}
      </div>
    </section>
  );
}

function DataTable({ caption, table }: { caption: string; table: FigureTable }) {
  return (
    <table className="w-full text-left text-sm">
      <caption className="sr-only">{caption}</caption>
      <thead>
        <tr className="border-b border-border text-xs font-medium text-muted-foreground">
          {table.columns.map((column, index) => (
            <th key={column} scope="col" className={cn('pb-2 font-medium', index > 0 && 'text-right')}>
              {column}
            </th>
          ))}
        </tr>
      </thead>
      <tbody className="tabular-nums">
        {table.rows.map((row) => (
          <tr key={String(row[0])} className="border-b border-border last:border-0">
            {row.map((cell, index) =>
              index === 0 ? (
                <th key={index} scope="row" className="py-1.5 pr-3 font-normal text-foreground">
                  {cell}
                </th>
              ) : (
                <td key={index} className="py-1.5 text-right text-foreground">
                  {cell}
                </td>
              ),
            )}
          </tr>
        ))}
      </tbody>
    </table>
  );
}
