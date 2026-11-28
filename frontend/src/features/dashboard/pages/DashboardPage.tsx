import { useMemo } from 'react';
import { ErrorState } from '@/components/shared/ErrorState';
import { PageHeader } from '@/components/shared/PageHeader';
import { SegmentedControl } from '@/components/ui/segmented-control';
import { useUrlState } from '@/hooks/use-url-state';
import { useAuth } from '@/lib/auth-context';
import { useDueSoonTasks, useRecentTasks, useTaskStats, type DashboardScope } from '../api';
import { InsightBanner } from '../components/InsightBanner';
import { ListSkeleton } from '../components/DashboardSkeleton';
import { ListCard } from '../components/ListCard';
import { StatsSection } from '../components/StatsSection';
import { TaskList } from '../components/TaskList';
import { firstName, formatLongDate, greetingFor } from '../lib/dates';
import { tasksHref } from '../lib/links';

/** A short line for a list with nothing in it (the big illustrated empty state is for the whole page). */
function QuietMessage({ children }: { children: string }) {
  return <p className="py-6 text-center text-sm text-muted-foreground">{children}</p>;
}

export default function DashboardPage() {
  const { user, isAdmin } = useAuth();
  const { params, update } = useUrlState();
  // A non-admin who edits the URL to ?scope=all would only get a 403 from the API, so it is ignored for them.
  const scope: DashboardScope = isAdmin && params.get('scope') === 'all' ? 'all' : 'mine';
  const today = useMemo(() => new Date(), []);

  const stats = useTaskStats(scope);
  const dueSoon = useDueSoonTasks(scope);
  const recent = useRecentTasks(scope);

  const title = `${greetingFor(today)}${user ? `, ${firstName(user.name)}` : ''}`;
  const everythingEmpty = stats.data?.total === 0;

  return (
    <div className="mx-auto flex w-full max-w-6xl flex-col gap-6">
      <PageHeader
        title={title}
        description={<time dateTime={today.toISOString()}>{formatLongDate(today)}</time>}
        actions={
          isAdmin && (
            <SegmentedControl<DashboardScope>
              aria-label="Whose tasks"
              value={scope}
              onValueChange={(next) => update({ scope: next === 'all' ? 'all' : null })}
              options={[
                { value: 'mine', label: 'Mine' },
                { value: 'all', label: 'Everyone' },
              ]}
            />
          )
        }
      />

      <InsightBanner stats={stats.data} scope={scope} />

      <StatsSection
        scope={scope}
        stats={stats.data}
        refreshing={stats.isFetching && stats.data !== undefined}
        error={stats.error}
        onRetry={() => void stats.refetch()}
      />

      {!everythingEmpty && (
        <div className="grid gap-4 lg:grid-cols-2">
          <ListCard title="Due soon" viewAll={{ href: tasksHref(scope, { due: 'week' }), label: 'View all' }}>
            {dueSoon.data ? (
              dueSoon.data.length > 0 ? (
                <TaskList tasks={dueSoon.data} scope={scope} trailing="due" />
              ) : (
                <QuietMessage>
                  Nothing due this week. Open tasks due in the next 7 days, and anything overdue, show up
                  here.
                </QuietMessage>
              )
            ) : dueSoon.isError ? (
              <ErrorState error={dueSoon.error} onRetry={() => void dueSoon.refetch()} className="py-6" />
            ) : (
              <ListSkeleton />
            )}
          </ListCard>

          <ListCard
            title="Recently updated"
            viewAll={{ href: tasksHref(scope, { sort: 'updated_at' }), label: 'View all' }}
          >
            {recent.data ? (
              recent.data.length > 0 ? (
                <TaskList tasks={recent.data} scope={scope} trailing="updated" />
              ) : (
                <QuietMessage>No activity yet.</QuietMessage>
              )
            ) : recent.isError ? (
              <ErrorState error={recent.error} onRetry={() => void recent.refetch()} className="py-6" />
            ) : (
              <ListSkeleton />
            )}
          </ListCard>
        </div>
      )}
    </div>
  );
}
