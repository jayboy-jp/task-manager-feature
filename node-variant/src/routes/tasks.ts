import { Router } from 'express';
import type { RequestHandler } from 'express';
import { HttpError } from '../errors.js';
import type { AuthUser } from '../middleware/auth.js';
import { presentTask } from '../presenter.js';
import type { TaskFilter, TaskRepository } from '../repository/taskRepository.js';
import { parseTaskListQuery } from '../schemas/taskQuery.js';
import { addDays, resolveTimeZone, todayIn } from '../timezone.js';

/** Same rule as the PHP TaskPolicy::visibleOwnerId: undefined means every owner. */
function visibleOwnerId(actor: AuthUser, scope: 'mine' | 'all', ownerId: number | undefined): number | undefined {
  if (actor.role !== 'admin') {
    if (scope === 'all' || ownerId !== undefined) throw HttpError.forbidden('Only administrators can list other users\' tasks.');
    return actor.id;
  }
  if (ownerId !== undefined) return ownerId;
  return scope === 'all' ? undefined : actor.id;
}

export function taskRoutes(tasks: TaskRepository, authenticate: RequestHandler, now: () => Date): Router {
  const router = Router();
  router.use(authenticate);

  const viewerToday = (header: string | undefined): string => todayIn(resolveTimeZone(header), now());

  router.get('/', async (req, res) => {
    const actor = req.auth as AuthUser;
    const query = parseTaskListQuery(req.query);
    const today = viewerToday(req.get('X-Timezone'));
    const filter: TaskFilter = {
      ...query,
      ownerId: visibleOwnerId(actor, query.scope, query.ownerId),
      today,
      weekEnd: addDays(today, 6),
    };

    // The counts ignore the status filter, so the total is the sum over the selected statuses (no second COUNT).
    const counts = await tasks.statusCounts(filter);
    const selected = query.statuses ?? (['todo', 'in-progress', 'done'] as const);
    const total = selected.reduce((sum, status) => sum + counts[status], 0);
    // A page beyond the last one is an empty list, not an error.
    const rows = total === 0 || (query.page - 1) * query.perPage >= total ? [] : await tasks.search(filter, query);

    res.json({
      data: rows.map((row) => presentTask(row, actor, today)),
      meta: {
        page: query.page,
        per_page: query.perPage,
        total,
        total_pages: Math.ceil(total / query.perPage),
        status_counts: counts,
      },
    });
  });

  router.get('/:id', async (req, res) => {
    const actor = req.auth as AuthUser;
    const id = /^[1-9]\d{0,15}$/.test(req.params.id) ? Number(req.params.id) : null;
    const row = id === null ? null : await tasks.find(id);
    if (row === null) throw HttpError.notFound();
    if (actor.role !== 'admin' && row.user_id !== actor.id) throw HttpError.forbidden('You do not have access to this task.');
    res.json({ data: presentTask(row, actor, viewerToday(req.get('X-Timezone'))) });
  });

  return router;
}
