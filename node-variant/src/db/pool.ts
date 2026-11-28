import pg from 'pg';
import type { Config } from '../config.js';

const { Pool, types } = pg;

const BIGINT = 20;
const DATE = 1082;

/**
 * Result type parsing, applied to this pool only (not globally):
 *  - BIGINT (ids, COUNT(*)) arrives as a string by default because it can exceed 2^53. Ids and counts here
 *    never will, and the API contract wants JSON numbers.
 *  - DATE stays the 'YYYY-MM-DD' string. The default parser builds a JS Date at local midnight, which shifts
 *    the day as soon as the server time zone is not UTC. `due_date` is a calendar day with no time zone.
 * timestamptz keeps the default parser (a Date at the correct instant), formatted to ISO-8601 UTC on output.
 */
const parsers = {
  getTypeParser: ((oid: number) => {
    if (oid === BIGINT) return (value: string) => Number(value);
    if (oid === DATE) return (value: string) => value;
    // pg-types declares the oid as an enum and returns `any`; an oid is a plain number at runtime.
    // eslint-disable-next-line @typescript-eslint/no-unsafe-assignment, @typescript-eslint/no-unsafe-enum-assignment
    const parse: (text: string) => unknown = types.getTypeParser(oid);
    return parse;
  }) as typeof types.getTypeParser,
};

/** Minimal contract the rest of the code needs, so tests can point it at any pool. */
export type Db = pg.Pool;

/**
 * One pool per process, shared by every request (the PHP API opens a connection per request instead).
 *  - max: upper bound of simultaneous connections, so a traffic spike queues here instead of exhausting Postgres.
 *  - connectionTimeoutMillis: how long a request waits for a free connection (or for the database to answer)
 *    before failing with a 503, rather than hanging forever.
 *  - idleTimeoutMillis: idle connections are closed after 30 s, so the pool shrinks when quiet.
 *  - statement_timeout: Postgres cancels any query running longer than 10 s.
 */
export function createPool(config: Pick<Config, 'DATABASE_URL' | 'PG_POOL_MAX'>): Db {
  const pool = new Pool({
    connectionString: config.DATABASE_URL,
    max: config.PG_POOL_MAX,
    idleTimeoutMillis: 30_000,
    connectionTimeoutMillis: 5_000,
    statement_timeout: 10_000,
    application_name: 'task-manager-node',
    types: parsers,
  });
  // An idle client can fail (database restart). Without a listener Node would crash on the unhandled 'error' event.
  // The pool discards the broken client and the next request gets a fresh connection.
  pool.on('error', () => undefined);
  return pool;
}

/** True when the database answers a trivial query. Never throws. */
export async function pingDatabase(db: Db): Promise<boolean> {
  try {
    await db.query('SELECT 1');
    return true;
  } catch {
    return false;
  }
}

/** Connection-level failures (database down, refused, timed out waiting for a connection) become 503, not 500. */
export function isUnavailable(error: unknown): boolean {
  if (!(error instanceof Error)) return false;
  const code = (error as { code?: unknown }).code;
  if (typeof code === 'string' && (/^(08|57P0|53)/.test(code) || ['ECONNREFUSED', 'ECONNRESET', 'ENOTFOUND', 'ETIMEDOUT', 'EAI_AGAIN'].includes(code))) {
    return true;
  }
  return /timeout exceeded when trying to connect|Connection terminated|pool is draining|Client has encountered a connection error/i.test(error.message);
}
