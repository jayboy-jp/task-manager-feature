import { Link } from 'react-router';
import { DueDateChip } from '@/components/shared/DueDateChip';
import { StatusIcon } from '@/components/shared/StatusIcon';
import { formatRelative } from '@/lib/format';
import type { Task } from '@/lib/types';
import { cn } from '@/lib/utils';
import type { DashboardScope } from '../api';
import { taskHref } from '../lib/links';

interface TaskListProps {
  tasks: readonly Task[];
  scope: DashboardScope;
  /** What the trailing cell shows: the due-date chip, or when the task last changed. */
  trailing: 'due' | 'updated';
}

/** Compact rows that open the task drawer. In "Everyone" scope the owner is named, because the list is not yours. */
export function TaskList({ tasks, scope, trailing }: TaskListProps) {
  return (
    <ul className="-mx-2 flex flex-col">
      {tasks.map((task) => {
        const overdue = trailing === 'due' && task.is_overdue;
        return (
          <li key={task.id} className="animate-rise-in">
            <Link
              to={taskHref(scope, task.id)}
              className={cn(
                'flex items-center gap-3 rounded-md px-2 py-2 transition-colors duration-150 hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring',
                overdue && 'bg-danger-soft/50 hover:bg-danger-soft',
              )}
            >
              <StatusIcon status={task.status} />
              <span className="min-w-0 flex-1">
                <span className="block truncate text-sm font-medium text-foreground">{task.title}</span>
                {scope === 'all' && (
                  <span className="block truncate text-xs text-muted-foreground">{task.owner.name}</span>
                )}
              </span>
              {trailing === 'due' ? (
                <DueDateChip dueDate={task.due_date} status={task.status} className="shrink-0" />
              ) : (
                <time dateTime={task.updated_at} className="shrink-0 text-xs text-muted-foreground">
                  {formatRelative(task.updated_at)}
                </time>
              )}
            </Link>
          </li>
        );
      })}
    </ul>
  );
}
