import { pluralize } from '@/lib/format';
import type { AdminUser } from '../api';

/** "12 tasks" over a thin status bar; the words under it carry the numbers, the bar is a glance. */
export function TaskCountsBar({ counts }: { counts: AdminUser['task_counts'] }) {
  const open = counts.todo + counts['in-progress'];
  const parts = [
    { key: 'todo', value: counts.todo, color: 'var(--input)' },
    { key: 'in-progress', value: counts['in-progress'], color: 'var(--primary)' },
    { key: 'done', value: counts.done, color: 'var(--success)' },
  ];
  return (
    <div className="min-w-28">
      <p className="text-sm font-medium tabular-nums">{pluralize(counts.total, 'task')}</p>
      {counts.total > 0 && (
        <>
          <div
            aria-hidden="true"
            className="mt-1 flex h-1.5 gap-px overflow-hidden rounded-full bg-surface-muted"
          >
            {parts
              .filter((part) => part.value > 0)
              .map((part) => (
                <span
                  key={part.key}
                  style={{ flexGrow: part.value, flexBasis: 0, backgroundColor: part.color }}
                />
              ))}
          </div>
          <p className="mt-1 text-xs text-muted-foreground">
            {open} open, {counts.done} done
          </p>
        </>
      )}
    </div>
  );
}
