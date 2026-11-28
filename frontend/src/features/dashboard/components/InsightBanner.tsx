import { AlertTriangle, Rocket } from 'lucide-react';
import { Link } from 'react-router';
import type { DashboardScope, TaskStats } from '../api';
import { tasksHref } from '../lib/links';

const plural = (count: number, noun: string) => `${count} ${noun}${count === 1 ? '' : 's'}`;

/** One helper line under the greeting: overdue work first, then today's. Nothing to say means nothing rendered. */
export function InsightBanner({ stats, scope }: { stats: TaskStats | undefined; scope: DashboardScope }) {
  if (!stats) return null;
  const overdue = stats.overdue > 0;
  if (!overdue && stats.due_today === 0) return null;

  const Icon = overdue ? AlertTriangle : Rocket;
  const message = overdue
    ? `${plural(stats.overdue, 'task')} overdue. Clear ${stats.overdue === 1 ? 'it' : 'them'} first, or move the due ${stats.overdue === 1 ? 'date' : 'dates'}.`
    : `${plural(stats.due_today, 'task')} due today. Start with the most urgent.`;

  return (
    <div className="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border-l-4 border-warning bg-surface p-4 shadow-sm">
      <Icon className="size-5 shrink-0 text-warning-text" aria-hidden="true" />
      <p className="min-w-0 flex-1 text-base text-foreground">{message}</p>
      <Link
        to={tasksHref(scope, { due: overdue ? 'overdue' : 'today' })}
        className="rounded-sm text-sm font-medium text-primary-text hover:underline"
      >
        {overdue ? 'Review overdue' : 'Open today'}
      </Link>
    </div>
  );
}
