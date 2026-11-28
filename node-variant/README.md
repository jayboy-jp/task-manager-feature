# Task Manager, Node.js / PostgreSQL variant

A small second implementation of the authenticated task list (`GET /api/tasks`, `GET /api/tasks/:id`) and
`GET /api/health` with **Express 5, `pg` and zod** on **PostgreSQL 17**. It has the same HTTP contract as the PHP API
and accepts the **same access tokens**: log in on the PHP API and use that token here. It is a variant to compare the
two stacks, not a second product: it is read-only and has no login. What differs, and what a full port would
change, is in [docs/node-postgres-port.md](../docs/node-postgres-port.md).

```
src/app.ts                  Express app factory (middleware chain, routes)
src/server.ts               config, pool, listen, graceful shutdown
src/middleware/             requestId, accessLog, securityHeaders, auth (JWT), errorHandler
src/routes/tasks.ts         the two task endpoints, scope rules
src/repository/             SQL ($1 placeholders), the WHERE builder, status counts
src/schemas/taskQuery.ts    zod validation of the query string (400 invalid_query with `fields`)
src/db/pool.ts              pg.Pool, type parsers, 503 mapping
db/schema.sql, db/seed.sql  Postgres schema and the demo data (same ids as the PHP seed)
tests/                      vitest + supertest against a real Postgres
```

## Run with Docker Compose (from the repository root)

```bash
docker compose --profile node up --build
```

This starts Postgres 17 (the init directory loads `db/schema.sql`, then `db/seed.sql`: 5 users and 37 tasks with the
same ids as the PHP demo data) and this service on <http://localhost:3001>. Start the default stack as well (or
instead: `docker compose --profile node up --build` includes it) so the PHP API on port 8080 can issue tokens.

```bash
# 1. a token from the PHP API (demo user)
TOKEN=$(curl -s localhost:8080/api/auth/login -H 'Content-Type: application/json' \
  -d '{"email":"user@example.com","password":"User@12345"}' | jq -r .data.access_token)

# 2. the same token against the Node service
curl -s localhost:3001/api/health
curl -s "localhost:3001/api/tasks?status=todo,in-progress&sort=due_date&order=asc&per_page=5" -H "Authorization: Bearer $TOKEN"
curl -s "localhost:3001/api/tasks?q=bill&due=overdue" -H "Authorization: Bearer $TOKEN" -H 'X-Timezone: Asia/Kolkata'
curl -s localhost:3001/api/tasks/1 -H "Authorization: Bearer $TOKEN"
curl -si "localhost:3001/api/tasks?scope=all" -H "Authorization: Bearer $TOKEN"   # 403 forbidden for a non-admin
```

The user ids match across both stacks (1 admin, 2 user, 3 jane), so a PHP token shows the same person's tasks here.
`JWT_SECRET`, `JWT_ISSUER` and `JWT_AUDIENCE` come from the same `.env` as the PHP API, which is what makes the token
portable.

## Run standalone

Needs Node 22 and a Postgres you can reach.

```bash
cd node-variant
cp .env.example .env            # set DATABASE_URL and the JWT_* values of your PHP API
psql "$DATABASE_URL" -f db/schema.sql -f db/seed.sql
npm ci
npm run dev                     # tsx watch, or: npm run build && npm start
```

Environment variables: `PORT` (3001), `DATABASE_URL`, `JWT_SECRET` (at least 32 characters), `JWT_ISSUER`,
`JWT_AUDIENCE`, `PG_POOL_MAX` (10), `LOG_LEVEL`, `NODE_ENV`. The service refuses to start with an invalid
configuration and says which variable is wrong.

## Tests and lint

The tests need a Postgres server; they create their own `tm_node_test` database and load `db/schema.sql` into it.

```bash
PGHOST=localhost PGUSER=postgres PGPASSWORD=... npm test
npm run lint                    # eslint (strict, type-checked) + tsc
```

They cover authentication (missing, malformed, expired, forged, wrong algorithm including `none`, wrong issuer and
audience), scoping and 403/404, every filter, sort and pagination case, search wildcards, SQL-injection attempts, the
time-zone dependent filters, and `/api/health` with the database down (503).

## Trade-off to know

Authentication here is stateless: the user id and the role come from the signed token and the database is not
consulted. A user who is demoted, deactivated or logged out everywhere on the PHP side keeps access to this service
until the access token expires (at most 15 minutes). The PHP API re-reads the user on every request instead.
