import { http } from 'msw';
import type { Task } from '@/lib/types';
import { currentUser, db, envelope, problem } from '../db';

const localDate = (date: Date): string =>
  `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;

const shift = (days: number): string => {
  const date = new Date();
  date.setDate(date.getDate() + days);
  return localDate(date);
};

/** GET /api/tasks/stats: counts computed from the shared mock db with the real visibility rules. */
export const dashboardHandlers = [
  http.get('/api/tasks/stats', ({ request }) => {
    const user = currentUser(request);
    if (!user) return problem(401, 'token_missing', 'Authentication required.');
    const url = new URL(request.url);
    const scope = url.searchParams.get('scope') ?? 'mine';
    const ownerId = Number(url.searchParams.get('owner_id')) || null;
    if ((scope === 'all' || ownerId !== null) && user.role !== 'admin') {
      return problem(403, 'forbidden', 'Only administrators can see other people’s tasks.');
    }

    let tasks: Task[] = scope === 'all' ? db.tasks : db.tasks.filter((t) => t.user_id === user.id);
    if (ownerId !== null) tasks = tasks.filter((t) => t.user_id === ownerId);

    const today = shift(0);
    const weekEnd = shift(6);
    const open = tasks.filter((t) => t.status !== 'done');
    const count = (predicate: (task: Task) => boolean) => tasks.filter(predicate).length;
    const done = count((t) => t.status === 'done');

    const completed_per_day = Array.from({ length: 14 }, (_, index) => {
      const date = shift(index - 13);
      return {
        date,
        count: tasks.filter((t) => t.completed_at !== null && localDate(new Date(t.completed_at)) === date)
          .length,
      };
    });

    return envelope({
      total: tasks.length,
      by_status: {
        todo: count((t) => t.status === 'todo'),
        'in-progress': count((t) => t.status === 'in-progress'),
        done,
      },
      by_priority: {
        low: count((t) => t.priority === 'low'),
        medium: count((t) => t.priority === 'medium'),
        high: count((t) => t.priority === 'high'),
        urgent: count((t) => t.priority === 'urgent'),
      },
      overdue: open.filter((t) => t.due_date !== null && t.due_date < today).length,
      due_today: open.filter((t) => t.due_date === today).length,
      due_this_week: open.filter((t) => t.due_date !== null && t.due_date >= today && t.due_date <= weekEnd)
        .length,
      completed_per_day,
      completion_rate: tasks.length === 0 ? 0 : done / tasks.length,
    });
  }),
];
