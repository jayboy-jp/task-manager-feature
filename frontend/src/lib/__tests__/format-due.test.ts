import { describeDue } from '@/lib/due';
import { daysBetween, formatRelative, initials, parseLocalDate, pluralize } from '@/lib/format';

describe('describeDue', () => {
  const today = '2026-03-10';
  it.each([
    ['2026-03-07', 'todo', 'danger', 'Overdue - 3 d'],
    ['2026-03-10', 'todo', 'warning', 'Today'],
    ['2026-03-11', 'in-progress', 'info', 'Tomorrow'],
    ['2026-03-13', 'todo', 'info', 'Fri'],
    ['2026-03-20', 'todo', 'neutral', '20 Mar'],
    ['2026-03-07', 'done', 'neutral', '7 Mar'],
  ] as const)('%s (%s) is %s "%s"', (date, status, tone, label) => {
    expect(describeDue(date, status, today)).toMatchObject({ tone, label });
  });

  it('has a plain muted label without a date', () => {
    expect(describeDue(null, 'todo', today)).toEqual({ kind: 'none', tone: 'none', label: 'No due date' });
  });
});

describe('format helpers', () => {
  it('parses YYYY-MM-DD as a local date (no UTC day shift)', () => {
    const date = parseLocalDate('2026-01-05');
    expect([date.getFullYear(), date.getMonth(), date.getDate()]).toEqual([2026, 0, 5]);
  });
  it('counts calendar days across a month boundary', () => {
    expect(daysBetween('2026-02-27', '2026-03-02')).toBe(3);
  });
  it('pluralises, builds initials and relative times', () => {
    expect(pluralize(1, 'task')).toBe('1 task');
    expect(pluralize(3, 'task')).toBe('3 tasks');
    expect(initials('Jane  Doe Smith')).toBe('JS');
    expect(initials('  ')).toBe('?');
    const now = new Date('2026-03-10T12:00:00Z');
    expect(formatRelative('2026-03-10T11:59:50Z', now)).toBe('just now');
    expect(formatRelative('2026-03-09T12:00:00Z', now)).toBe('1 day ago');
  });
});
