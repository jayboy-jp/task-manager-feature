import {
  DndContext,
  DragOverlay,
  KeyboardSensor,
  MouseSensor,
  pointerWithin,
  rectIntersection,
  TouchSensor,
  useDraggable,
  useDroppable,
  useSensor,
  useSensors,
  type Announcements,
  type CollisionDetection,
  type DragEndEvent,
  type DragStartEvent,
  type KeyboardCoordinateGetter,
} from '@dnd-kit/core';
import { GripVertical, Plus } from 'lucide-react';
import { useState, type KeyboardEventHandler } from 'react';
import { Link } from 'react-router';
import { CategoryBadge } from '@/components/shared/CategoryBadge';
import { DueDateChip } from '@/components/shared/DueDateChip';
import { ErrorState } from '@/components/shared/ErrorState';
import { PriorityBadge } from '@/components/shared/PriorityBadge';
import { StatusIcon } from '@/components/shared/StatusIcon';
import { UserAvatar } from '@/components/shared/UserAvatar';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import type { Task, TaskStatus } from '@/lib/types';
import { cn } from '@/lib/utils';
import { useBoardColumn, type TaskScope } from '../api';
import { STATUS_LABELS, STATUSES } from '../constants';
import type { TaskFilters } from '../filters';
import { useFlashedTask } from '../flash';
import { HighlightedText } from './HighlightedText';
import { TaskActionsMenu } from './TaskActionsMenu';

interface BoardHandlers {
  onStatusChange: (task: Task, status: TaskStatus) => void;
  onEdit: (task: Task) => void;
  onDelete: (task: Task) => void;
  onAdd: (status: TaskStatus) => void;
  taskHref: (id: number) => string;
}

interface TaskBoardProps extends BoardHandlers {
  filters: TaskFilters;
  scope: TaskScope;
  showOwner: boolean;
}

/** Pointer position decides when it can (drop where the finger is); the keyboard uses the column the card overlaps most. */
const collisions: CollisionDetection = (args) => {
  const within = pointerWithin(args);
  return within.length > 0 ? within : rectIntersection(args);
};

/**
 * Keyboard dragging: Left and Right jump the lifted card to the neighbouring column. (dnd-kit's own
 * `sortableKeyboardCoordinates` expects sortable items, but cards here are plain draggables and columns the drop targets.)
 */
const moveBetweenColumns: KeyboardCoordinateGetter = (
  event,
  { context: { active, collisionRect, droppableRects } },
) => {
  if (!active || !collisionRect || (event.code !== 'ArrowLeft' && event.code !== 'ArrowRight'))
    return undefined;
  event.preventDefault();
  const columns = STATUSES.flatMap((status) => {
    const rect = droppableRects.get(status);
    return rect ? [rect] : [];
  }).sort((a, b) => a.left - b.left);
  const centre = collisionRect.left + collisionRect.width / 2;
  const current = columns.findIndex((rect) => centre >= rect.left && centre <= rect.left + rect.width);
  const target = columns[current + (event.code === 'ArrowRight' ? 1 : -1)];
  // Land just under the column header, inside the target column.
  return target ? { x: target.left + 12, y: target.top + 56 } : undefined;
};

const taskOf = (data: { current?: Record<string, unknown> } | undefined): Task | undefined =>
  data?.current?.task as Task | undefined;
const columnLabel = (id: unknown): string => STATUS_LABELS[id as TaskStatus] ?? 'a column';

/** Spoken feedback for keyboard and screen-reader users (dnd-kit's live region). */
const announcements: Announcements = {
  onDragStart: ({ active }) => `Picked up ${taskOf(active.data)?.title ?? 'task'}.`,
  onDragOver: ({ active, over }) =>
    over
      ? `${taskOf(active.data)?.title ?? 'Task'} is over ${columnLabel(over.id)}.`
      : `${taskOf(active.data)?.title ?? 'Task'} is not over a column.`,
  onDragEnd: ({ active, over }) =>
    over
      ? `${taskOf(active.data)?.title ?? 'Task'} was dropped on ${columnLabel(over.id)}.`
      : `${taskOf(active.data)?.title ?? 'Task'} was dropped outside a column.`,
  onDragCancel: ({ active }) =>
    `Dragging cancelled. ${taskOf(active.data)?.title ?? 'Task'} stays where it was.`,
};

const screenReaderInstructions = {
  draggable:
    'To pick up a task, press space or enter. Use the left and right arrow keys to move it between columns, then press space or enter to drop it, or escape to cancel. The Actions menu on each card also offers Move to.',
};

function CardBody({
  task,
  query,
  showOwner,
  href,
}: {
  task: Task;
  query: string;
  showOwner: boolean;
  href?: string;
}) {
  const done = task.status === 'done';
  const title = <HighlightedText text={task.title} query={query} />;
  return (
    <>
      <p className={cn('line-clamp-2 text-sm font-medium', done && 'text-muted-foreground line-through')}>
        {href ? (
          <Link to={href} className="rounded-sm hover:underline">
            {title}
          </Link>
        ) : (
          title
        )}
      </p>
      <div className="flex flex-wrap items-center gap-1.5">
        <PriorityBadge priority={task.priority} />
        <DueDateChip dueDate={task.due_date} status={task.status} />
        <CategoryBadge category={task.category} />
      </div>
      {showOwner && (
        <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
          <UserAvatar name={task.owner.name} size={20} />
          {task.owner.name}
        </p>
      )}
    </>
  );
}

function BoardCard({
  task,
  query,
  showOwner,
  handlers,
}: {
  task: Task;
  query: string;
  showOwner: boolean;
  handlers: BoardHandlers;
}) {
  const flashed = useFlashedTask() === task.id;
  const { attributes, listeners, setNodeRef, setActivatorNodeRef, isDragging } = useDraggable({
    id: `task-${task.id}`,
    data: { task },
  });
  // Pointer and touch drag the whole card; the keyboard drags through the handle, so no interactive control
  // is nested inside another (a card is not itself a button).
  const { onKeyDown, ...pointerListeners } = listeners ?? {};
  return (
    <li
      ref={setNodeRef}
      {...pointerListeners}
      className={cn(
        'group flex animate-rise-in flex-col gap-2 rounded-lg bg-surface p-3 shadow-sm transition-[box-shadow,translate,background-color,border-color,opacity] duration-300 ease-out hover:-translate-y-px hover:shadow-md motion-reduce:hover:translate-y-0',
        isDragging && 'opacity-40',
        flashed && 'border-primary/50 bg-primary-soft',
      )}
    >
      <div className="flex items-start gap-1">
        <button
          type="button"
          ref={setActivatorNodeRef}
          {...attributes}
          onKeyDown={onKeyDown as KeyboardEventHandler<HTMLButtonElement> | undefined}
          aria-label={`Drag ${task.title}`}
          className="-ml-1 grid size-7 shrink-0 cursor-grab place-items-center rounded-md text-subtle-foreground hover:bg-surface-muted hover:text-foreground"
        >
          <GripVertical className="size-4" aria-hidden="true" />
        </button>
        <div className="flex min-w-0 flex-1 flex-col gap-2">
          <CardBody task={task} query={query} showOwner={showOwner} href={handlers.taskHref(task.id)} />
        </div>
        <TaskActionsMenu
          task={task}
          onEdit={handlers.onEdit}
          onDelete={handlers.onDelete}
          onMove={handlers.onStatusChange}
        />
      </div>
    </li>
  );
}

function BoardColumn({
  status,
  filters,
  scope,
  showOwner,
  handlers,
}: {
  status: TaskStatus;
  filters: TaskFilters;
  scope: TaskScope;
  showOwner: boolean;
  handlers: BoardHandlers;
}) {
  const query = useBoardColumn(status, filters, scope);
  const { setNodeRef, isOver } = useDroppable({ id: status });
  const tasks = query.data?.pages.flatMap((page) => page.data) ?? [];
  const total = query.data?.pages[0]?.meta.total;
  const label = STATUS_LABELS[status];

  return (
    <section
      ref={setNodeRef}
      aria-label={`${label}, ${total ?? 'loading'} tasks`}
      className={cn(
        'flex min-h-60 min-w-0 flex-col gap-3 rounded-lg bg-surface/60 p-3 transition-colors',
        isOver && 'border-primary/60 bg-primary-soft/60',
      )}
    >
      <header className="flex items-center gap-2">
        <StatusIcon status={status} />
        <h2 className="text-sm font-semibold">{label}</h2>
        <span className="tabular-nums text-xs text-muted-foreground">{total ?? ''}</span>
        <Button
          variant="ghost"
          size="sm"
          className="ml-auto size-7 px-0"
          aria-label={`Add a task to ${label}`}
          onClick={() => handlers.onAdd(status)}
        >
          <Plus aria-hidden="true" />
        </Button>
      </header>

      {query.isPending ? (
        <div role="status" aria-label={`Loading ${label}`} className="flex flex-col gap-2">
          {[0, 1, 2].map((index) => (
            <Skeleton key={index} className="h-20 rounded-lg" />
          ))}
        </div>
      ) : query.isError ? (
        <ErrorState error={query.error} onRetry={() => void query.refetch()} className="py-6" />
      ) : tasks.length === 0 ? (
        <p className="px-2 py-6 text-center text-sm text-muted-foreground">No tasks here</p>
      ) : (
        <ul className={cn('flex flex-col gap-2', query.isPlaceholderData && 'opacity-60')}>
          {tasks.map((task) => (
            <BoardCard
              key={task.id}
              task={task}
              query={filters.q}
              showOwner={showOwner}
              handlers={handlers}
            />
          ))}
        </ul>
      )}

      {query.hasNextPage && (
        <Button
          variant="ghost"
          size="sm"
          loading={query.isFetchingNextPage}
          onClick={() => void query.fetchNextPage()}
        >
          Show more
        </Button>
      )}
    </section>
  );
}

/** Three status columns. Dropping a card (or "Move to" in its menu) is an optimistic `PATCH {status}`. */
export function TaskBoard({ filters, scope, showOwner, ...handlers }: TaskBoardProps) {
  const [dragging, setDragging] = useState<Task | null>(null);
  const sensors = useSensors(
    useSensor(MouseSensor, { activationConstraint: { distance: 6 } }),
    // A short press-and-hold on touch, so scrolling the page is not mistaken for a drag.
    useSensor(TouchSensor, { activationConstraint: { delay: 200, tolerance: 8 } }),
    useSensor(KeyboardSensor, { coordinateGetter: moveBetweenColumns }),
  );

  function handleDragStart(event: DragStartEvent) {
    setDragging(taskOf(event.active.data) ?? null);
  }

  function handleDragEnd(event: DragEndEvent) {
    setDragging(null);
    const task = taskOf(event.active.data);
    const target = event.over?.id;
    if (task && typeof target === 'string' && (STATUSES as readonly string[]).includes(target)) {
      handlers.onStatusChange(task, target as TaskStatus);
    }
  }

  return (
    <DndContext
      sensors={sensors}
      collisionDetection={collisions}
      accessibility={{ announcements, screenReaderInstructions }}
      onDragStart={handleDragStart}
      onDragEnd={handleDragEnd}
      onDragCancel={() => setDragging(null)}
    >
      <div className="grid grid-cols-3 gap-3 lg:gap-4">
        {STATUSES.map((status) => (
          <BoardColumn
            key={status}
            status={status}
            filters={filters}
            scope={scope}
            showOwner={showOwner}
            handlers={handlers}
          />
        ))}
      </div>
      <DragOverlay dropAnimation={{ duration: 250, easing: 'cubic-bezier(0.22, 1, 0.36, 1)' }}>
        {dragging ? (
          <div className="flex scale-[1.02] cursor-grabbing flex-col gap-2 rounded-lg border border-primary/60 bg-surface p-3 shadow-lg">
            <CardBody task={dragging} query="" showOwner={showOwner} />
          </div>
        ) : null}
      </DragOverlay>
    </DndContext>
  );
}
