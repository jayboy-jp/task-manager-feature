import { readFileSync } from 'node:fs';
import pg from 'pg';
import { ADMIN_URL, TEST_DB, TEST_URL } from './testEnv.js';

const sql = (name: string): string => readFileSync(new URL(`../db/${name}`, import.meta.url), 'utf8');

/**
 * Creates the scratch database on first use and (re)loads the real schema.sql on a clean slate, so the tests also
 * prove that the schema file runs. The fixture rows are written per test file by tests/fixtures.ts.
 */
export default async function setup(): Promise<void> {
  const admin = new pg.Client({ connectionString: ADMIN_URL });
  await admin.connect();
  const exists = await admin.query('SELECT 1 FROM pg_database WHERE datname = $1', [TEST_DB]);
  if (exists.rowCount === 0) await admin.query(`CREATE DATABASE ${TEST_DB}`);
  await admin.end();

  const client = new pg.Client({ connectionString: TEST_URL });
  await client.connect();
  await client.query('DROP SCHEMA public CASCADE; CREATE SCHEMA public;');
  await client.query(sql('schema.sql'));
  await client.end();
}
