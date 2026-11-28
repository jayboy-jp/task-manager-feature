import type { Db } from '../db/pool.js';
import type { SortField, TaskCategory, TaskListQuery, TaskPriority, TaskStatus } from '../schemas/taskQuery.js';
import { STATUSES } from '../schemas/taskQuery.js';

export interface TaskRow {
  id: number;
  user_id: number;
  title: string;
  description: string | null;
  status: TaskStatus;
  priority: TaskPriority;
  category: TaskCategory | null;
  due_date: string | null;
  completed_at: Date | null;
  created_at: Date;
  updated_at: Date;
  owner_name: string;
  owner_email: string;
}

export type StatusCounts = Record<TaskStatus, number>;

/** What the list needs beyond the parsed query: the resolved owner and the viewer's calendar days. */
export interface TaskFilter extends Pick<TaskListQuery, 'statuses' | 'priorities' | 'categories' | 'q' | 'due'> {
  /** undefined means every owner (admin, scope=all). */
  ownerId: number | undefined;
  today: string;
  weekEnd: string;
}

const COLUMNS = `t.id, t.user_id, t.title, t.description, t.status, t.priority, t.category, t.due_date,
  t.completed_at, t.created_at, t.updated_at, u.name AS owner_name, u.email AS owner_email`;

// Identifiers come from this fixed map, request text never reaches the SQL string. `id` is always the final
// tie-break so pages never overlap. Tasks without a due date sort last in both directions, like the PHP API.
const ORDER: Record<SortField, (dir: string) => string> = {
  created_at: (d) => `t.created_at ${d}`,
  updated_at: (d) => `t.updated_at ${d}`,
  due_date: (d) => `t.due_date ${d} NULLS LAST`,
  priority: (d) => `t.priority ${d}`, // native ENUM: sorts by declaration order, low < urgent
  title: (d) => `t.title ${d}`,
  status: (d) => `t.status ${d}`,
};

/** Escapes LIKE wildcards with '!' so a search for "100%" matches the literal text (see the ESCAPE clause). */
export function likeContains(term: string): string {
  return `%${term.replace(/[!%_]/g, (c) => `!${c}`)}%`;
}

/** Builds the WHERE clause with $n placeholders; every value is bound, none is interpolated. */
function where(filter: TaskFilter, withStatus: boolean): { sql: string; params: unknown[] } {
  const params: unknown[] = [];
  const bind = (value: unknown): string => {
    params.push(value);
    return `$${params.length}`;
  };
  const predicates: string[] = [];

  if (filter.ownerId !== undefined) predicates.push(`t.user_id = ${bind(filter.ownerId)}`);
  if (withStatus && filter.statuses) predicates.push(`t.status = ANY(${bind(filter.statuses)}::task_status[])`);
  if (filter.priorities) predicates.push(`t.priority = ANY(${bind(filter.priorities)}::task_priority[])`);
  if (filter.categories) {
    const named = filter.categories.filter((c): c is TaskCategory => c !== 'none');
    const uncategorised = filter.categories.includes('none');
    const parts: string[] = [];
    if (named.length > 0) parts.push(`t.category = ANY(${bind(named)}::task_category[])`);
    if (uncategorised) parts.push('t.category IS NULL');
    predicates.push(`(${parts.join(' OR ')})`);
  }
  if (filter.q !== undefined) {
    const pattern = bind(likeContains(filter.q));
    predicates.push(`(t.title ILIKE ${pattern} ESCAPE '!' OR t.description ILIKE ${pattern} ESCAPE '!')`);
  }
  switch (filter.due) {
    case 'overdue':
      predicates.push(`t.status <> 'done' AND t.due_date < ${bind(filter.today)}::date`);
      break;
    case 'today':
      predicates.push(`t.status <> 'done' AND t.due_date = ${bind(filter.today)}::date`);
      break;
    case 'week':
      predicates.push(`t.status <> 'done' AND t.due_date BETWEEN ${bind(filter.today)}::date AND ${bind(filter.weekEnd)}::date`);
      break;
    case 'none':
      predicates.push('t.due_date IS NULL');
      break;
    case undefined:
      break;
  }
  return { sql: predicates.length === 0 ? '' : `WHERE ${predicates.join(' AND ')}`, params };
}

export class TaskRepository {
  constructor(private readonly db: Db) {}

  async find(id: number): Promise<TaskRow | null> {
    const { rows } = await this.db.query<TaskRow>(
      `SELECT ${COLUMNS} FROM tasks t JOIN users u ON u.id = t.user_id WHERE t.id = $1`,
      [id],
    );
    return rows[0] ?? null;
  }

  /**
   * Counts per status under every filter EXCEPT the status one. One round trip, three counters with
   * COUNT(*) FILTER (the MySQL version groups by status). The list total is the sum over the selected statuses.
   */
  async statusCounts(filter: TaskFilter): Promise<StatusCounts> {
    const { sql, params } = where(filter, false);
    const { rows } = await this.db.query<Record<TaskStatus, number>>(
      `SELECT ${STATUSES.map((s) => `COUNT(*) FILTER (WHERE t.status = '${s}') AS "${s}"`).join(', ')} FROM tasks t ${sql}`,
      params,
    );
    const row = rows[0];
    return { todo: row?.todo ?? 0, 'in-progress': row?.['in-progress'] ?? 0, done: row?.done ?? 0 };
  }

  async search(filter: TaskFilter, query: Pick<TaskListQuery, 'sort' | 'order' | 'perPage' | 'page'>): Promise<TaskRow[]> {
    const { sql, params } = where(filter, true);
    const dir = query.order === 'asc' ? 'ASC' : 'DESC';
    const limit = params.length + 1;
    const { rows } = await this.db.query<TaskRow>(
      `SELECT ${COLUMNS} FROM tasks t JOIN users u ON u.id = t.user_id ${sql}
       ORDER BY ${ORDER[query.sort](dir)}, t.id ${dir} LIMIT $${limit} OFFSET $${limit + 1}`,
      [...params, query.perPage, (query.page - 1) * query.perPage],
    );
    return rows;
  }
}
