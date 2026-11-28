import type { TaskStats } from '../api';

export type StatusKey = 'todo' | 'in-progress' | 'done';
export type PriorityKey = 'urgent' | 'high' | 'medium' | 'low';

export const STATUS_ORDER: readonly StatusKey[] = ['todo', 'in-progress', 'done'];
/** Natural order for the priority breakdown: most important first. */
export const PRIORITY_ORDER: readonly PriorityKey[] = ['urgent', 'high', 'medium', 'low'];

export const STATUS_LABEL: Record<StatusKey, string> = {
  todo: 'To do',
  'in-progress': 'In progress',
  done: 'Done',
};

export const PRIORITY_LABEL: Record<PriorityKey, string> = {
  urgent: 'Urgent',
  high: 'High',
  medium: 'Medium',
  low: 'Low',
};

/** Chart fills are the design tokens, so the dashboard matches status and priority chips in both themes. */
export const STATUS_FILL: Record<StatusKey, string> = {
  todo: 'var(--input)',
  'in-progress': 'var(--primary)',
  done: 'var(--success)',
};

export const PRIORITY_FILL: Record<PriorityKey, string> = {
  urgent: 'var(--danger)',
  high: 'var(--warning)',
  medium: 'var(--info)',
  low: 'var(--input)',
};

export const openCount = (stats: TaskStats): number => stats.by_status.todo + stats.by_status['in-progress'];

export const percent = (value: number, total: number): number =>
  total > 0 ? Math.round((value / total) * 100) : 0;

export const pluralize = (count: number, singular: string, plural = `${singular}s`): string =>
  `${count} ${count === 1 ? singular : plural}`;
