import type { TaskCategory, TaskPriority, TaskStatus } from '@/lib/types';

export const STATUSES = ['todo', 'in-progress', 'done'] as const satisfies readonly TaskStatus[];
export const PRIORITIES = ['low', 'medium', 'high', 'urgent'] as const satisfies readonly TaskPriority[];
export const CATEGORIES = [
  'work',
  'personal',
  'study',
  'health',
  'finance',
  'home',
  'other',
] as const satisfies readonly TaskCategory[];

export const STATUS_LABELS: Record<TaskStatus, string> = {
  todo: 'To do',
  'in-progress': 'In progress',
  done: 'Done',
};

export const PRIORITY_LABELS: Record<TaskPriority, string> = {
  low: 'Low',
  medium: 'Medium',
  high: 'High',
  urgent: 'Urgent',
};

export const CATEGORY_LABELS: Record<TaskCategory | 'none', string> = {
  work: 'Work',
  personal: 'Personal',
  study: 'Study',
  health: 'Health',
  finance: 'Finance',
  home: 'Home',
  other: 'Other',
  none: 'None',
};

export const DUE_VALUES = ['overdue', 'today', 'week', 'none'] as const;
export type DueFilter = (typeof DUE_VALUES)[number];

export const DUE_LABELS: Record<DueFilter, string> = {
  overdue: 'Overdue',
  today: 'Today',
  week: 'Next 7 days',
  none: 'No date',
};

export const SORT_VALUES = ['created_at', 'updated_at', 'due_date', 'priority', 'title', 'status'] as const;
export type SortKey = (typeof SORT_VALUES)[number];

export const SORT_LABELS: Record<SortKey, string> = {
  created_at: 'Newest',
  updated_at: 'Recently updated',
  due_date: 'Due date',
  priority: 'Priority',
  title: 'Title',
  status: 'Status',
};

export const PAGE_SIZES = [10, 20, 50, 100] as const;
export const DEFAULT_PAGE_SIZE = 20;
export const BOARD_PAGE_SIZE = 20;
export const SEARCH_MAX_LENGTH = 100;
export const TITLE_MAX = 200;
export const TITLE_COUNTER_FROM = 160;
export const DESCRIPTION_MAX = 5000;
export const DESCRIPTION_COUNTER_FROM = 4000;
