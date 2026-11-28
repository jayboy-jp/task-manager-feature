import {
  CalendarClock,
  CalendarX,
  CheckCircle2,
  ChevronDown,
  ChevronsUp,
  ChevronUp,
  Equal,
  ListTodo,
} from 'lucide-react';
import { EmptyState } from '@/components/shared/EmptyState';
import { ErrorState } from '@/components/shared/ErrorState';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { appEvents } from '@/lib/events';
import { cn } from '@/lib/utils';
import type { DashboardScope, TaskStats } from '../api';
import { tasksHref } from '../lib/links';
import {
  openCount,
  percent,
  pluralize,
  PRIORITY_FILL,
  PRIORITY_LABEL,
  PRIORITY_ORDER,
  STATUS_FILL,
  STATUS_LABEL,
  STATUS_ORDER,
  type PriorityKey,
  type StatusKey,
} from '../lib/stats';
import { DailyChart } from './DailyChart';
import { FigureSkeleton, TilesSkeleton } from './DashboardSkeleton';
import { FigureCard } from './FigureCard';
import { RankedBars } from './RankedBars';
import { SegmentedBar } from './SegmentedBar';
import { StatTile } from './StatTile';

const PRIORITY_ICON = { urgent: ChevronsUp, high: ChevronUp, medium: Equal, low: ChevronDown } as const;
const STATUS_INK = { todo: 'dark', 'in-progress': 'light', done: 'dark' } as const;

interface StatsSectionProps {
  scope: DashboardScope;
  stats: TaskStats | undefined;
  /** A refetch is running behind data that is already on screen. */
  refreshing: boolean;
  error: unknown;
  onRetry: () => void;
}

/** The four tiles and the three figures that all come from GET /tasks/stats; the task lists load on their own. */
export function StatsSection({ scope, stats, refreshing, error, onRetry }: StatsSectionProps) {
  if (!stats) {
    if (error) {
      return (
        <div className="rounded-lg bg-surface shadow-sm">
          <ErrorState error={error} title="We couldn't load your numbers" onRetry={onRetry} />
        </div>
      );
    }
    return (
      <>
        <TilesSkeleton />
        <div className="grid gap-4 lg:grid-cols-12">
          <FigureSkeleton className="lg:col-span-7" />
          <FigureSkeleton className="lg:col-span-5" />
        </div>
      </>
    );
  }

  const completion = Math.round(stats.completion_rate * 100);
  const total = stats.total;

  return (
    <div className="flex flex-col gap-4" aria-busy={refreshing}>
      <div
        className={cn('grid grid-cols-2 gap-4 transition-opacity lg:grid-cols-4', refreshing && 'opacity-70')}
      >
        <StatTile
          label="Open"
          value={openCount(stats)}
          sub={`${stats.by_status['in-progress']} in progress`}
          href={tasksHref(scope, { status: 'todo,in-progress' })}
          icon={ListTodo}
        />
        <StatTile
          label="Due today"
          value={stats.due_today}
          sub={`${stats.due_this_week} this week`}
          href={tasksHref(scope, { due: 'today' })}
          icon={CalendarClock}
        />
        <StatTile
          label="Overdue"
          value={stats.overdue}
          sub={stats.overdue > 0 ? 'Needs attention' : 'All caught up'}
          href={tasksHref(scope, { due: 'overdue' })}
          icon={CalendarX}
          tone={stats.overdue > 0 ? 'danger' : 'default'}
        />
        <StatTile
          label="Completion"
          value={`${completion}%`}
          sub={`${stats.by_status.done} of ${total} done`}
          href={tasksHref(scope, { status: 'done' })}
          icon={CheckCircle2}
          footer={<Progress value={completion} aria-hidden="true" className="mt-2" />}
        />
      </div>

      {total === 0 ? (
        <div className="rounded-lg bg-surface shadow-sm">
          <EmptyState
            title="Nothing here yet"
            description="Add a task, or describe it in a sentence with Smart add and let Claude fill in the details."
            action={
              <>
                <Button onClick={() => appEvents.emit('task:new')}>New task</Button>
                <Button variant="outline" onClick={() => appEvents.emit('smart-add:open')}>
                  Smart add
                </Button>
              </>
            }
          />
        </div>
      ) : (
        <Figures scope={scope} stats={stats} refreshing={refreshing} />
      )}
    </div>
  );
}

function Figures({
  scope,
  stats,
  refreshing,
}: {
  scope: DashboardScope;
  stats: TaskStats;
  refreshing: boolean;
}) {
  const total = stats.total;
  const statusRows = STATUS_ORDER.map((key: StatusKey) => ({
    key,
    label: STATUS_LABEL[key],
    value: stats.by_status[key],
  }));
  const priorityRows = PRIORITY_ORDER.map((key: PriorityKey) => ({
    key,
    label: PRIORITY_LABEL[key],
    value: stats.by_priority[key],
  }));
  const completed = stats.completed_per_day.reduce((sum, day) => sum + day.count, 0);

  return (
    <div className="grid gap-4 lg:grid-cols-12">
      <FigureCard
        className="lg:col-span-7"
        title="Status"
        description={pluralize(total, 'task')}
        busy={refreshing}
        table={{
          columns: ['Status', 'Tasks', 'Share'],
          rows: statusRows.map((r) => [r.label, r.value, `${percent(r.value, total)}%`]),
        }}
      >
        <SegmentedBar
          label="Tasks by status"
          segments={statusRows.map((r) => ({
            key: r.key,
            label: r.label,
            value: r.value,
            fill: STATUS_FILL[r.key],
            ink: STATUS_INK[r.key],
            href: tasksHref(scope, { status: r.key }),
          }))}
        />
      </FigureCard>

      <FigureCard
        className="lg:col-span-5"
        title="Priority"
        description="Most important first"
        busy={refreshing}
        table={{ columns: ['Priority', 'Tasks'], rows: priorityRows.map((r) => [r.label, r.value]) }}
      >
        <RankedBars
          rows={priorityRows.map((r) => ({
            key: r.key,
            label: r.label,
            value: r.value,
            fill: PRIORITY_FILL[r.key],
            href: tasksHref(scope, { priority: r.key }),
            icon: PRIORITY_ICON[r.key],
          }))}
        />
      </FigureCard>

      <FigureCard
        className="lg:col-span-12"
        title="Completed per day"
        description={`Last 14 days · ${pluralize(completed, 'task')} completed`}
        busy={refreshing}
        table={{
          columns: ['Date', 'Completed'],
          rows: stats.completed_per_day.map((day) => [day.date, day.count]),
        }}
      >
        <DailyChart days={stats.completed_per_day} />
      </FigureCard>
    </div>
  );
}
