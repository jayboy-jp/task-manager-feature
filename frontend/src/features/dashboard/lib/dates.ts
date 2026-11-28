/** Date helpers for the dashboard. All "days" are calendar days in the viewer's local time zone. */

const MS_PER_DAY = 86_400_000;

/** `YYYY-MM-DD` of a Date in local time (toISOString would shift to UTC). */
export function toLocalIsoDate(date: Date): string {
  const y = date.getFullYear();
  const m = String(date.getMonth() + 1).padStart(2, '0');
  const d = String(date.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

/** Parses a `YYYY-MM-DD` string as a local calendar day (noon, so DST shifts never change the day). */
export function parseIsoDate(iso: string): Date {
  const [y, m, d] = iso.split('-').map(Number);
  return new Date(y ?? 1970, (m ?? 1) - 1, d ?? 1, 12);
}

/** Whole days from `from` to `to` (negative when `to` is earlier). */
export function daysBetween(from: string, to: string): number {
  return Math.round((parseIsoDate(to).getTime() - parseIsoDate(from).getTime()) / MS_PER_DAY);
}

export function addDays(iso: string, days: number): string {
  const date = parseIsoDate(iso);
  date.setDate(date.getDate() + days);
  return toLocalIsoDate(date);
}

export function greetingFor(date: Date): string {
  const hour = date.getHours();
  if (hour < 5) return 'Good evening';
  if (hour < 12) return 'Good morning';
  if (hour < 18) return 'Good afternoon';
  return 'Good evening';
}

export function firstName(fullName: string): string {
  return fullName.trim().split(/\s+/)[0] ?? fullName;
}

const longDate = new Intl.DateTimeFormat('en', { weekday: 'long', day: 'numeric', month: 'long' });
const shortDate = new Intl.DateTimeFormat('en', { weekday: 'short', day: 'numeric', month: 'short' });
const monthShort = new Intl.DateTimeFormat('en', { month: 'short' });

export const formatLongDate = (date: Date): string => longDate.format(date);
export const formatShortIsoDate = (iso: string): string => shortDate.format(parseIsoDate(iso));
export const monthOfIsoDate = (iso: string): string => monthShort.format(parseIsoDate(iso));
export const dayOfMonth = (iso: string): number => parseIsoDate(iso).getDate();
