// Shared by the global setup and the tests. The database host comes from the usual PG* variables.
const host = process.env['PGHOST'] ?? 'localhost';
const user = process.env['PGUSER'] ?? 'postgres';
const password = encodeURIComponent(process.env['PGPASSWORD'] ?? 'postgres');
const port = process.env['PGPORT'] ?? '5432';

export const TEST_DB = 'tm_node_test';
export const ADMIN_URL = `postgres://${user}:${password}@${host}:${port}/postgres`;
export const TEST_URL = `postgres://${user}:${password}@${host}:${port}/${TEST_DB}`;
export const JWT_SECRET = 'test-secret-test-secret-test-secret-1234';
export const JWT_ISSUER = 'task-manager-api';
export const JWT_AUDIENCE = 'task-manager-web';
/** The instant the tests pretend it is: 2026-11-27 10:00 UTC, a Friday. */
export const NOW = new Date('2026-11-27T10:00:00Z');
