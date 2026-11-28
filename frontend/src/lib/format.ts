import { format, formatDistanceStrict, isValid, parseISO } from 'date-fns';

/** Parses a `YYYY-MM-DD` date as a LOCAL date (new Date('2025-01-05') would be UTC midnight and can show the day before). */
export function parseLocalDate(value: string): Date {
  const [y = 0, m = 1, d = 1] = value.slice(0, 10).split('-').map(Number);
  return new Date(y, m - 1, d);
}

/** Today as `YYYY-MM-DD` in the browser's time zone. */
export function todayIso(now: Date = new Date()): string {
  return format(now, 'yyyy-MM-dd');
}

/** Whole calendar days from `from` to `to` (both `YYYY-MM-DD`), positive when `to` is later. */
export function daysBetween(from: string, to: string): number {
  const a = parseLocalDate(from);
  const b = parseLocalDate(to);
  return Math.round((b.getTime() - a.getTime()) / 86_400_000);
}

export function formatDate(value: string | null | undefined, pattern = 'd MMM yyyy'): string {
  if (!value) return '';
  const date = value.length <= 10 ? parseLocalDate(value) : parseISO(value);
  return isValid(date) ? format(date, pattern) : '';
}

export function formatDateTime(value: string | null | undefined): string {
  return formatDate(value, 'd MMM yyyy, HH:mm');
}

/** "3 minutes ago" / "in 2 days". Timestamps from the API are ISO 8601 with an offset. */
export function formatRelative(value: string | null | undefined, now: Date = new Date()): string {
  if (!value) return '';
  const date = parseISO(value);
  if (!isValid(date)) return '';
  if (Math.abs(now.getTime() - date.getTime()) < 45_000) return 'just now';
  const distance = formatDistanceStrict(date, now, { addSuffix: true });
  return distance;
}

/** "1 task" / "3 tasks". */
export function pluralize(count: number, singular: string, plural = `${singular}s`): string {
  return `${count} ${count === 1 ? singular : plural}`;
}

export function initials(name: string): string {
  const parts = name.trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return '?';
  const first = parts[0]?.[0] ?? '';
  const last = parts.length > 1 ? (parts[parts.length - 1]?.[0] ?? '') : '';
  return (first + last).toUpperCase();
}

export function firstName(name: string): string {
  return name.trim().split(/\s+/)[0] ?? name;
}
