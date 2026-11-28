import type { AuditLog } from '../api';
import { diffEntries, formatValue, humanizeKey, type DiffRow } from '../lib/audit';
import { cn } from '@/lib/utils';

function Value({ row, side }: { row: DiffRow; side: 'before' | 'after' }) {
  const present = side === 'before' ? row.kind !== 'added' : row.kind !== 'removed';
  if (!present) return <span className="text-subtle-foreground">&mdash;</span>;
  const raw = side === 'before' ? row.before : row.after;
  const marker = side === 'before' ? '-' : '+';
  return (
    <span
      className={cn(
        'inline-flex items-start gap-1.5 rounded-sm px-1.5 py-0.5 font-mono text-xs',
        side === 'before' ? 'bg-danger-soft text-danger-text' : 'bg-success-soft text-success-text',
      )}
    >
      {/* The marker is text, so a changed value never relies on colour alone. */}
      <span aria-hidden="true" className="select-none font-semibold">
        {marker}
      </span>
      <span className="break-all">{raw === null ? 'null' : formatValue(raw)}</span>
    </span>
  );
}

/**
 * Before and after side by side for the keys that changed. The API stores only the changed fields for updates and a
 * full snapshot for deletions, so a key on one side only reads as added (creation) or removed (deletion).
 */
export function AuditDiff({ entry }: { entry: AuditLog }) {
  const rows = diffEntries(entry.before, entry.after);
  if (rows.length === 0) {
    return <p className="text-sm text-muted-foreground">No field changes were recorded for this entry.</p>;
  }
  return (
    <table className="w-full text-left text-sm">
      <caption className="sr-only">Changed fields</caption>
      <thead>
        <tr className="text-xs font-medium text-muted-foreground">
          <th scope="col" className="w-1/4 pb-1.5 pr-3 font-medium">
            Field
          </th>
          <th scope="col" className="w-[37.5%] pb-1.5 pr-3 font-medium">
            Before
          </th>
          <th scope="col" className="pb-1.5 font-medium">
            After
          </th>
        </tr>
      </thead>
      <tbody>
        {rows.map((row) => (
          <tr key={row.key} className="border-t border-border align-top">
            <th scope="row" className="py-1.5 pr-3 text-xs font-medium text-foreground">
              {humanizeKey(row.key)}
            </th>
            <td className="py-1.5 pr-3">
              <Value row={row} side="before" />
            </td>
            <td className="py-1.5">
              <Value row={row} side="after" />
            </td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}
