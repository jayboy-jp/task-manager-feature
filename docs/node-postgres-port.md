# Node.js / PostgreSQL port: what changes

`node-variant/` re-implements the task list (`GET /api/tasks`, `GET /api/tasks/:id`) and `GET /api/health` on Express
and PostgreSQL. This page lists what is different from the PHP / MySQL implementation, what a full port would have to
change, and what was left out on purpose. How to run it: [node-variant/README.md](../node-variant/README.md).

## Differences, side by side

| Topic | PHP 8.3 + Slim + MySQL 8.4 | Node 22 + Express 5 + PostgreSQL 17 |
|---|---|---|
| Placeholders | `:name` / `?`, PDO with native prepared statements | `$1, $2, ...` numbered, one array of values; the WHERE builder numbers them as it goes |
| `IN (...)` lists | one placeholder per value | one array parameter: `status = ANY($1::task_status[])` |
| Text search | `LIKE ... ESCAPE '!'`; case and accent insensitive from the `utf8mb4_0900_ai_ci` collation | `ILIKE ... ESCAPE '!'`; case-insensitive only, accents are significant (`unaccent` or a nondeterministic ICU collation would add them) |
| Case-insensitive unique e-mail | the collation makes `uq_users_email` case-insensitive | Postgres compares bytes, so `CREATE UNIQUE INDEX ... ON users (lower(email))` (or `citext`) |
| Paging | `LIMIT :n OFFSET :m` | `LIMIT $n OFFSET $m`. The total is the sum of the status counts in both, so there is no `COUNT(*) OVER()` and no second count query |
| Status counts | `SELECT status, COUNT(*) ... GROUP BY status`, zero-filled in PHP | one row with `COUNT(*) FILTER (WHERE status = 'todo') AS "todo"`, ... so absent statuses are already `0` |
| Inserted ids | `PDO::lastInsertId()` | `INSERT ... RETURNING id` (no write endpoints in the variant; a full port needs it) |
| Enums | `ENUM(...)` column, sorts by declaration order | `CREATE TYPE ... AS ENUM` in the same order (same sort), a separate DDL object that `ALTER TYPE ... ADD VALUE` extends |
| Booleans | `TINYINT(1)` with `CHECK (is_active IN (0, 1))` | `boolean` |
| Identity | `BIGINT UNSIGNED AUTO_INCREMENT` | `bigint GENERATED ALWAYS AS IDENTITY` (no unsigned type; seed with `OVERRIDING SYSTEM VALUE`, then `setval`) |
| Dates | `DATE` is a `'Y-m-d'` string in PDO | `DATE` becomes a JS `Date` at local midnight by default, which shifts days outside UTC. The pool installs a parser that keeps the `'YYYY-MM-DD'` string |
| Timestamps | `DATETIME` in UTC, the connection runs `SET time_zone = '+00:00'`, converted in PHP | `timestamptz` (an instant, session zone does not matter); node-postgres returns a `Date`, formatted as ISO-8601 UTC without milliseconds |
| `updated_at` | `ON UPDATE CURRENT_TIMESTAMP` | a `BEFORE UPDATE` trigger (`set_updated_at`) |
| `BIGINT` results | PDO returns ints | `int8` arrives as a string; the pool parses it to a number (ids and counts stay far below 2^53) |
| NULL ordering | `due_date IS NULL, due_date ASC` | `due_date ASC NULLS LAST` (Postgres sorts NULL as largest, so descending needs `NULLS LAST` as well) |
| Indexes | composite B-trees on `(user_id, status, created_at, id)` etc. | the same, plus a partial index `(user_id, due_date) WHERE status <> 'done'` for the overdue and due-soon filters, which only touch open tasks |
| Identifier quoting | backticks; names come from fixed maps | double quotes; names come from fixed maps (`ORDER` in `taskRepository.ts`), request text never reaches SQL text |
| Today / time zone | `X-Timezone` resolved in PHP, bound as a date | the same rule in `timezone.ts` (`Intl.DateTimeFormat`), bound as a date; unknown zones mean UTC |

## Runtime model

| Topic | PHP | Node |
|---|---|---|
| Connections | PHP-FPM: one process per request, one PDO connection per request, nothing shared | one process, one shared `pg.Pool` (`max` = `PG_POOL_MAX`, default 10, `idleTimeoutMillis` 30 s, `connectionTimeoutMillis` 5 s so an exhausted pool or dead database fails with 503 instead of hanging, `statement_timeout` 10 s). Total connections = pool size x number of Node processes |
| Concurrency | blocking calls; parallelism comes from the FPM worker count | `async`/`await` on one event loop; a slow query holds a pool slot, not the process. CPU-heavy work (none here) would block every request |
| Failure of idle connections | the process ends with the request | the pool needs an `'error'` listener, otherwise a database restart crashes the process |
| Shutdown | FPM handles it | `SIGTERM`: stop listening, let in-flight requests finish, `pool.end()` |

## Request handling

| Topic | PHP | Node |
|---|---|---|
| Pipeline | PSR-15 middleware (request id, security headers, CORS, rate limit, auth, ...) | an Express middleware chain with the same order of concerns (request id, access log, security headers, auth on the router, error handler last) |
| Authentication | loads the user row on every request; checks `is_active` and `tokens_valid_after`, so deactivation and logout-all act at once | **verifies the token only** (`jose`: HS256 pinned, `iss`, `aud`, `exp` required, `sub` and `role` shape) and trusts the signed `role` for up to 15 minutes. Cheaper (no query) and stateless, less strict: see the README trade-off |
| Validation | `Validator::forQuery` collects every problem per field | a zod schema, issues grouped by field into the same `400 invalid_query` body |
| Errors | exceptions mapped by an error middleware to `{error: {code, message, fields?, request_id}}` | `HttpError` thrown in handlers (Express 5 forwards async rejections), the last middleware writes the same envelope; unknown errors are logged with the request id and answered with a generic 500, connection failures with 503 |
| Authorization | `TaskPolicy` | `visibleOwnerId` in `routes/tasks.ts`, same rules: non-admin `scope=all` or `owner_id` is 403, admin defaults to their own tasks |
| Rate limiting, CORS, request logging to the audit table | implemented | not ported |

## Testing

| | PHP | Node |
|---|---|---|
| Runner | PHPUnit, the real app in-process, a MySQL database truncated before every test | vitest + supertest, the real app in-process (`createApp`), a real Postgres (`tm_node_test`, schema loaded from `db/schema.sql` once per run) |
| Time | `FrozenClock` | `createApp({ now })` |
| Auth fixtures | token factory | tokens signed with `jose`, including forged and wrong-algorithm ones |

## Deployment

The Dockerfile is a two-stage build on `node:22-alpine` (compile with `tsc`, then `npm ci --omit=dev`), runs as the
unprivileged `node` user and has a `HEALTHCHECK` on `/api/health`. The Compose profile `node` adds `postgres` and
`node-api`; the schema and the seed are mounted into `/docker-entrypoint-initdb.d`, so they run once, on an empty data
volume. The PHP image carries php-fpm and nginx config; here Node serves HTTP itself and a reverse proxy only adds TLS.

## What a full port would change

* **Write endpoints.** `INSERT ... RETURNING`, transactions with a checked-out client (`pool.connect()`, `BEGIN`, `COMMIT`,
  always `release()` in `finally`), `completed_at` kept consistent with the status (the CHECK already enforces it), and
  the audit log written in the same transaction.
* **Authentication.** Argon2id (`argon2` package), refresh tokens and `tokens_valid_after`, which means loading the user
  per request again (or a short-lived cache) if immediate revocation is required.
* **Migrations.** A tool (node-pg-migrate, Flyway, Atlas) instead of the two init scripts, which only run on an empty volume.
* **Other tables.** `auth_tokens`, `audit_logs`, `rate_limits`; the rate limiter would move to a shared store (Redis or a table)
  because the PHP version already is database backed but Node runs many requests per process.
* **Search at scale.** `pg_trgm` GIN indexes make `ILIKE '%term%'` indexable; MySQL has no equivalent for the leading wildcard.
* **Cross-cutting.** CORS, request size limits, rate limiting, metrics.

## Deliberately not ported

Registration, login, refresh tokens, task writes, the admin area, statistics, the Claude smart-add, the audit log and rate
limiting. The task was a read-only listing with the same contract; adding the rest would only duplicate the PHP API.
