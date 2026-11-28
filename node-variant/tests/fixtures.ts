import { SignJWT } from 'jose';
import pg from 'pg';
import { createApp } from '../src/app.js';
import { createPool } from '../src/db/pool.js';
import { createLogger } from '../src/logger.js';
import { JWT_AUDIENCE, JWT_ISSUER, JWT_SECRET, NOW, TEST_URL } from './testEnv.js';

export const config = { JWT_SECRET, JWT_ISSUER, JWT_AUDIENCE };
const key = new TextEncoder().encode(JWT_SECRET);

export async function token(sub: number, role: 'admin' | 'user', overrides: { aud?: string; iss?: string; exp?: number | string; alg?: string; secret?: string } = {}): Promise<string> {
  const jwt = new SignJWT({ role })
    .setProtectedHeader({ alg: overrides.alg ?? 'HS256' })
    .setSubject(String(sub))
    .setIssuer(overrides.iss ?? JWT_ISSUER)
    .setAudience(overrides.aud ?? JWT_AUDIENCE)
    .setIssuedAt(Math.floor(NOW.getTime() / 1000) - 60)
    .setExpirationTime(overrides.exp ?? Math.floor(Date.now() / 1000) + 900);
  return jwt.sign(overrides.secret ? new TextEncoder().encode(overrides.secret) : key);
}

export const bearer = async (sub: number, role: 'admin' | 'user'): Promise<string> => `Bearer ${await token(sub, role)}`;

export function makePool(): pg.Pool {
  // The production factory, so the tests run with the same type parsers (numeric ids, 'YYYY-MM-DD' dates).
  return createPool({ DATABASE_URL: TEST_URL, PG_POOL_MAX: 3 });
}

export function makeApp(db: pg.Pool) {
  return createApp({ config, db, logger: createLogger('silent'), now: () => NOW });
}

/**
 * Users: 1 admin, 2 Demo, 3 Jane. Tasks (id, owner): chosen so every filter, sort and page case has a known answer.
 * "Today" is 2026-11-27 (see NOW), so the week window is 2026-11-27 to 2026-12-03.
 */
export async function loadFixtures(db: pg.Pool): Promise<void> {
  await db.query('TRUNCATE tasks, users RESTART IDENTITY CASCADE');
  await db.query(`INSERT INTO users (role_id, name, email, password_hash) VALUES
    (1, 'Admin User', 'admin@example.com', 'x'), (2, 'Demo User', 'user@example.com', 'x'), (2, 'Jane Doe', 'jane@example.com', 'x')`);
  await db.query(`INSERT INTO tasks (user_id, title, description, status, priority, category, due_date, completed_at, created_at) VALUES
    (2, 'Pay electricity bill', 'Use the savings account', 'todo', 'urgent', 'finance', '2026-11-27', NULL, '2026-11-20T10:00:00Z'),
    (2, 'Renew car insurance', NULL, 'todo', 'high', 'finance', '2026-11-24', NULL, '2026-11-19T10:00:00Z'),
    (2, 'Go for a run', NULL, 'done', 'low', 'health', NULL, '2026-11-26T08:00:00Z', '2026-11-18T10:00:00Z'),
    (2, 'Finish React course', 'module 5', 'in-progress', 'medium', 'study', '2026-12-01', NULL, '2026-11-17T10:00:00Z'),
    (2, 'Reach 100% coverage', 'literal percent sign', 'todo', 'medium', NULL, NULL, NULL, '2026-11-16T10:00:00Z'),
    (2, 'snake_case cleanup', NULL, 'todo', 'low', 'work', '2026-12-20', NULL, '2026-11-15T10:00:00Z'),
    (2, 'Old finished task', NULL, 'done', 'medium', 'work', '2026-11-10', '2026-11-12T08:00:00Z', '2026-11-14T10:00:00Z'),
    (3, 'Prepare board deck', 'Quarterly', 'in-progress', 'high', 'work', '2026-12-02', NULL, '2026-11-21T10:00:00Z'),
    (3, 'Renew passport', NULL, 'todo', 'medium', 'personal', NULL, NULL, '2026-11-13T10:00:00Z'),
    (1, 'Rotate API keys', NULL, 'todo', 'urgent', 'work', '2026-11-25', NULL, '2026-11-22T10:00:00Z')`);
}
