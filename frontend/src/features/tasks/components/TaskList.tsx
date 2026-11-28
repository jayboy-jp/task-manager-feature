import { Link } from 'react-router';
import { CategoryBadge } from '@/components/shared/CategoryBadge';
import { DueDateChip } from '@/components/shared/DueDateChip';
import { PriorityBadge } from '@/components/shared/PriorityBadge';
import { UserAvatar } from '@/components/shared/UserAvatar';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDate, formatRelative } from '@/lib/format';
import type { Task, TaskStatus } from '@/lib/types';
import { cn } from '@/lib/utils';
import { useFlashedTask } from '../flash';
import { snippet } from '../search-highlight';
import { HighlightedText } from './HighlightedText';
import { StatusMenu } from './StatusMenu';
import { TaskActionsMenu } from './TaskActionsMenu';

export interface TaskListProps {
  tasks: Task[];
  /** The active search, highlighted in titles and descriptions. */
  query: string;
  /** Admin "all tasks" scope: adds the owner column. */
  showOwner: boolean;
  /** Table (>= 768 px) or card list. */
  layout: 'table' | 'cards';
  /** A refetch is replacing the rows: keep them on screen, dimmed. */
  stale: boolean;
  taskHref: (id: number) => string;
  onStatusChange: (task: Task, status: TaskStatus) => void;
  onEdit: (task: Task) => void;
  onDelete: (task: Task) => void;
  onOwnerClick: (ownerId: number) => void;
}

function TitleBlock({ task, query, href }: { task: Task; query: string; href: string }) {
  const done = task.status === 'done';
  return (
    <div className="min-w-0">
      <Link
        to={href}
        className={cn(
          'block truncate rounded-sm text-sm font-medium hover:underline',
          done && 'text-muted-foreground line-through decoration-1',
        )}
      >
        <HighlightedText text={task.title} query={query} />
      </Link>
      {task.description && (
        <p className="truncate text-xs text-muted-foreground">
          <HighlightedText text={snippet(task.description, query)} query={query} />
        </p>
      )}
    </div>
  );
}

function OwnerButton({ task, onClick }: { task: Task; onClick: (ownerId: number) => void }) {
  return (
    <button
      type="button"
      onClick={() => onClick(task.user_id)}
      aria-label={`Show only tasks owned by ${task.owner.name}`}
      className="flex max-w-full items-center gap-2 rounded-sm text-sm hover:underline"
    >
      <UserAvatar name={task.owner.name} size={24} />
      <span className="truncate">{task.owner.name}</span>
    </button>
  );
}

const completedHint = (task: Task) =>
  task.completed_at ? `Completed ${formatDate(task.completed_at)}` : undefined;

export function TaskList(props: TaskListProps) {
  const { tasks, query, showOwner, layout, stale, taskHref, onStatusChange, onEdit, onDelete, onOwnerClick } =
    props;
  const flashed = useFlashedTask();

  if (layout === 'cards') {
    return (
      <ul className={cn('flex flex-col gap-2 transition-opacity', stale && 'opacity-60')} aria-busy={stale}>
        {tasks.map((task) => (
          <li
            key={task.id}
            className={cn(
              'flex animate-rise-in flex-col gap-2 rounded-lg bg-surface p-3 shadow-sm transition-colors duration-300',
              flashed === task.id && 'border-primary/50 bg-primary-soft',
            )}
          >
            <div className="flex items-start gap-1">
              <div className="min-w-0 flex-1">
                <TitleBlock task={task} query={query} href={taskHref(task.id)} />
              </div>
              <TaskActionsMenu task={task} onEdit={onEdit} onDelete={onDelete} />
            </div>
            <div className="flex flex-wrap items-center gap-1.5">
              <StatusMenu task={task} onChange={onStatusChange} />
              <PriorityBadge priority={task.priority} />
              <CategoryBadge category={task.category} />
              <span title={completedHint(task)}>
                <DueDateChip dueDate={task.due_date} status={task.status} />
              </span>
            </div>
            {showOwner && <OwnerButton task={task} onClick={onOwnerClick} />}
          </li>
        ))}
      </ul>
    );
  }

  return (
    <div
      className={cn('rounded-lg bg-surface p-3 shadow-sm transition-opacity', stale && 'opacity-60')}
      aria-busy={stale}
    >
      <Table>
        <TableHeader>
          <TableRow className="hover:bg-transparent">
            <TableHead className="w-[1%] whitespace-nowrap">Status</TableHead>
            <TableHead>Title</TableHead>
            <TableHead className="w-[1%]">Priority</TableHead>
            <TableHead className="hidden w-[1%] xl:table-cell">Category</TableHead>
            <TableHead className="w-[1%]">Due</TableHead>
            {showOwner && <TableHead className="hidden w-[18%] lg:table-cell">Owner</TableHead>}
            <TableHead className="hidden w-[1%] whitespace-nowrap xl:table-cell">Updated</TableHead>
            <TableHead className="w-[1%]">
              <span className="sr-only">Actions</span>
            </TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {tasks.map((task) => (
            <TableRow
              key={task.id}
              className={cn('duration-500', flashed === task.id && 'bg-primary-soft hover:bg-primary-soft')}
            >
              <TableCell className="whitespace-nowrap">
                <StatusMenu task={task} onChange={onStatusChange} />
              </TableCell>
              <TableCell className="max-w-0 min-w-48">
                <TitleBlock task={task} query={query} href={taskHref(task.id)} />
              </TableCell>
              <TableCell className="whitespace-nowrap">
                <PriorityBadge priority={task.priority} />
              </TableCell>
              <TableCell className="hidden whitespace-nowrap xl:table-cell">
                <CategoryBadge category={task.category} />
              </TableCell>
              <TableCell className="whitespace-nowrap" title={completedHint(task)}>
                <DueDateChip dueDate={task.due_date} status={task.status} />
              </TableCell>
              {showOwner && (
                <TableCell className="hidden max-w-0 lg:table-cell">
                  <OwnerButton task={task} onClick={onOwnerClick} />
                </TableCell>
              )}
              <TableCell className="hidden whitespace-nowrap text-xs text-muted-foreground xl:table-cell">
                {formatRelative(task.updated_at)}
              </TableCell>
              <TableCell>
                <TaskActionsMenu task={task} onEdit={onEdit} onDelete={onDelete} />
              </TableCell>
            </TableRow>
          ))}
        </TableBody>
      </Table>
    </div>
  );
}

/** Placeholder rows shaped like the final layout, so nothing jumps when the data arrives. */
export function TaskListSkeleton({ layout }: { layout: 'table' | 'cards' }) {
  return (
    <div role="status" aria-label="Loading tasks" className="flex flex-col gap-2">
      {Array.from({ length: 8 }, (_, index) =>
        layout === 'cards' ? (
          <div key={index} className="flex flex-col gap-2 rounded-lg bg-surface shadow-sm p-3">
            <Skeleton className="h-4 w-3/4" />
            <div className="flex gap-1.5">
              <Skeleton className="h-6 w-20 rounded-full" />
              <Skeleton className="h-5 w-16" />
              <Skeleton className="h-5 w-14" />
            </div>
          </div>
        ) : (
          <div
            key={index}
            className="flex h-[var(--row-h)] items-center gap-4 rounded-md border-b border-border px-3"
          >
            <Skeleton className="size-5 rounded-full" />
            <Skeleton className="h-4 flex-1" />
            <Skeleton className="h-5 w-16" />
            <Skeleton className="h-5 w-14" />
            <Skeleton className="size-6 rounded-md" />
          </div>
        ),
      )}
    </div>
  );
}
