import { format } from 'date-fns';
import { daysBetween, parseLocalDate, todayIso } from '@/lib/format';
import type { TaskStatus } from '@/lib/types';

export type DueTone = 'danger' | 'warning' | 'info' | 'neutral' | 'none';
export type DueKind = 'overdue' | 'today' | 'soon' | 'later' | 'none';

export interface DueInfo {
  kind: DueKind;
  tone: DueTone;
  label: string;
}

/**
 * Plain-language due date (docs/ux-spec.md 3.2). Done tasks are always neutral: the date is history, not a warning.
 * Open tasks: "Overdue - 3 d" (danger), "Today" (warning), "Tomorrow" or a weekday within 3 days (info), then "5 Dec".
 */
export function describeDue(dueDate: string | null, status: TaskStatus, today: string = todayIso()): DueInfo {
  if (!dueDate) return { kind: 'none', tone: 'none', label: 'No due date' };
  const date = parseLocalDate(dueDate);
  const absolute = format(date, 'd MMM');
  if (status === 'done') return { kind: 'later', tone: 'neutral', label: absolute };

  const diff = daysBetween(today, dueDate);
  if (diff < 0) return { kind: 'overdue', tone: 'danger', label: `Overdue - ${-diff} d` };
  if (diff === 0) return { kind: 'today', tone: 'warning', label: 'Today' };
  if (diff === 1) return { kind: 'soon', tone: 'info', label: 'Tomorrow' };
  if (diff <= 3) return { kind: 'soon', tone: 'info', label: format(date, 'EEE') };
  return { kind: 'later', tone: 'neutral', label: absolute };
}
