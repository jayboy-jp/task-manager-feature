# Task Manager (TaskFlow)

A full-stack task manager: a **PHP 8.3 / Slim 4 / MySQL 8.4** REST API and a **React 19 / TypeScript** single-page app,
with JWT authentication (rotating refresh tokens), role-based access, an admin console with an audit log, a kanban
board, and an **AI "Smart add"** that turns a sentence into a task (Claude when an API key is set, an offline rule-based
parser otherwise). One command starts everything in Docker.

[![Dashboard, dark theme. Click to watch the walkthrough.](docs/screenshots/dashboard-dark.png)](docs/media/demo.mp4)

**Can't run it? These three recordings show the whole app working**, captured from the real Docker stack with the demo data (nothing is mocked):

| Video | Length | What it shows |
|---|---|---|
| [1. The app](docs/media/demo.mp4) | 1:43 | Sign in, search and filters, validation, Smart add, drag and drop on the board, the dark/light wipe, a refused admin page, deactivating a user |
| [2. The admin console](docs/media/demo-admin.mp4) | 1:18 | Everyone's dashboard, all tasks by owner, roles with the safeguard dialog, the audit log with before/after, profile and preferences |
| [3. Accounts, e-mail, API and database](docs/media/demo-accounts-and-tools.mp4) | 1:25 | Register with validation, password reset through Mailpit, the 404 page, Swagger UI, phpMyAdmin and its indexes, the Node and PostgreSQL variant |

| | |
|---|---|
| ![Task list](docs/screenshots/tasks-list-dark.png) | ![Kanban board](docs/screenshots/tasks-board-dark.png) |
| ![Smart add preview](docs/screenshots/smart-add-dark.png) | ![Audit log](docs/screenshots/admin-audit-log-dark.png) |
| ![Dashboard, light theme](docs/screenshots/dashboard-light.png) | ![Sign in](docs/screenshots/login-dark.png) |

More in the **[gallery](docs/gallery.md)**: validation, the edit drawer, admin screens, the 403 and 404 pages, register and
password-reset screens, the light theme, the phone layout, Swagger UI, phpMyAdmin and the reset e-mail in Mailpit.

## Quick start

Prerequisites: **Docker Desktop** (or Docker Engine) with **Compose v2**. Nothing else; no `.env` file is needed.

```bash
git clone https://github.com/jayboy-jp/task-manager-feature.git
cd task-manager-feature
docker compose up --build
```

The first build takes about 2-3 minutes (images, PHP dependencies, the SPA build); later starts take well under a
minute. The stack is ready when `docker compose ps` shows `db`, `api`, `web` and `mailpit` as healthy. The API creates
the schema (versioned migrations) and the demo data by itself on first start. Then open **http://localhost:8080**.

| URL | What |
|---|---|
| http://localhost:8080 | The app (SPA and API on one origin; API under `/api`) |
| http://localhost:8080/api/health | Health check |
| http://localhost:8081 | phpMyAdmin (user `taskmanager`, password `taskmanager_dev_password`) |
| http://localhost:8025 | Mailpit, the catch-all inbox for password-reset e-mails |
| http://localhost:8082 | Swagger UI of `docs/openapi.yaml`, only with `docker compose --profile tools up` |
| http://localhost:3001 | Node/PostgreSQL variant, only with `docker compose --profile node up` |

Demo accounts (development only; the API refuses demo seeding when `APP_ENV=production`). The login page also has
one-click buttons for them.

| Role | E-mail | Password |
|---|---|---|
| Admin | `admin@example.com` | `Admin@12345` |
| User | `user@example.com` | `User@12345` |
| User | `jane@example.com` | `Jane@12345` |

### What to try (5 minutes)

1. **Sign in** as `user@example.com` (or click the demo button). The **dashboard** shows stat tiles that link to filtered
   lists, a 14-day completion chart and what is due next.
2. **Tasks**: press `N` (or "New task"), create one with a due date, then edit it from the drawer. Try the status tabs,
   priority/category filters, search (matches are highlighted), sorting and pagination; every filter lives in the URL.
   Press `?` for the keyboard shortcuts.
3. **Board**: press `V` (or use the view switch) and drag a card to another column; the move is optimistic with an
   "Undo" toast.
4. **Smart add**: press `Q` and type `Pay electricity bill tomorrow, urgent`. It works offline; set `ANTHROPIC_API_KEY`
   (see [docs/ai-feature.md](docs/ai-feature.md)) to let Claude parse it instead. The result is a preview you confirm.
5. **Admin**: sign in as `admin@example.com`. The sidebar adds **Users** (roles, deactivate, per-user task counts),
   **All tasks** and the **Audit log** (filter by actor/action, expand a row to see before/after).
6. **Password reset**: "Forgot password?", enter any demo e-mail, open Mailpit at http://localhost:8025, follow the link.
   Finally, flip the **dark/light** toggle in the top bar.

### Stop, reset, logs

```bash
docker compose down        # stop and remove the containers, KEEP the database
docker compose down -v     # also DELETE the database volume: data is wiped and re-seeded on the next up
docker compose logs -f api # follow one service (api, web, db, mailpit)
```

Optional: `docker compose --profile tools up` adds Swagger UI, `--profile node up` adds the Node variant. `make help`
lists shortcuts for the same commands (make is optional). Everything about the containers is in [docs/docker.md](docs/docker.md).

## Troubleshooting

| Symptom | Fix |
|---|---|
| `port is already allocated` | Copy `.env.example` to `.env` and change `WEB_PORT`, `PMA_PORT` or `MAILPIT_UI_PORT` (also `APP_URL`, `VITE_DEV_MAIL_URL` if you changed those ports) |
| Windows | Use Docker Desktop with the WSL2 backend. `.gitattributes` forces LF line endings, so shell scripts and configs survive any `core.autocrlf` |
| Apple silicon / ARM | Works: every image is multi-arch |
| Low memory | Services are capped (MySQL 640 MB, API 256 MB, web 64 MB; about 1.3 GB in total with phpMyAdmin and Mailpit). Stop the optional ones: `docker compose up --build db api web` |
| First build is slow | Docker is downloading base images and compiling the SPA; it is cached afterwards |
| Something is unhealthy | `docker compose ps`, then `docker compose logs api` (the API waits for MySQL, migrates, seeds, then reports healthy) |
| Too many login attempts (HTTP 429) | Login is limited to 5 failed attempts per 15 minutes per IP and e-mail, and 30 attempts of any kind per 15 minutes per IP. Wait for the `Retry-After`, or start with `RATE_LIMIT_ENABLED=false` |

## Run without Docker (optional)

Needs PHP 8.3 (`pdo_mysql`), Composer, a MySQL 8 server and Node 22. Backend (details in [backend/README.md](backend/README.md)):

```bash
cd backend
cp .env.example .env              # set DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD for your MySQL
composer install
php bin/console migrate
php bin/console seed              # optional demo data
php -S 127.0.0.1:8080 -t public public/index.php
```

Frontend (details in [frontend/README.md](frontend/README.md)):

```bash
cd frontend
npm ci
npm run dev                       # http://localhost:5173, /api is proxied to http://localhost:8080
npm run dev:mock                  # alternative: no backend at all, a fake in-browser API with demo data
```

## Assessment checklist

| # | Task | Status | Where to look |
|---|---|---|---|
| 1 | **Full-stack CRUD app: Task Manager** (core) | Done. PHP REST API on MySQL (create, list, update, delete; status filter and pagination; client and server validation; REST status codes) and a React app (list, add/edit, status change, delete, with loading and error states). Extras: kanban board, dashboard, search, sorting and filters, Smart add | [openapi.yaml](docs/openapi.yaml), [backend/src](backend/src), [frontend/](frontend/README.md) |
| 2 | **Authentication and authorization** (core) | Done. Register and login (Argon2id), JWT access token with expiry, logout, `admin` and `user` roles (403 for foreign tasks), protected routes, admin-only UI hidden from users. **Bonuses done: refresh tokens (rotation and reuse detection), password-reset flow by e-mail, audit log of admin actions**, plus rate limiting | [architecture.md](docs/architecture.md) (sec. 6), [ux-spec.md](docs/ux-spec.md) |
| 3 | **Database design and query optimisation** (core) | Done. Schema for users, roles and tasks with relationships, constraints and indexes (6 migrations); the queries the app runs; every index justified with real `EXPLAIN` output on 200,000 tasks | [database.md](docs/database.md), [migrations](backend/migrations), [queries.sql](docs/queries.sql) |
| 4 | Containerisation with Docker (optional) | Done: one-command stack, healthchecks, memory caps, CI smoke test | [docs/docker.md](docs/docker.md), [docker-compose.yml](docker-compose.yml) |
| 5 | Node.js / PostgreSQL variant (optional) | Done: Express 5 + PostgreSQL implementation of the task list, same tokens, same contract | [node-variant/](node-variant/README.md), [node-postgres-port.md](docs/node-postgres-port.md) |
| 6 | Cloud deployment: AWS / GCP (optional) | **Described and templated, not deployed**: AWS and GCP reference designs, prod compose file, CI and a manual deploy workflow template that has never been run | [deployment.md](docs/deployment.md), [deploy/](deploy/README.md), [ci.yml](.github/workflows/ci.yml) |
| 7 | AI agent feature: Claude / Gemini (optional) | Done: Smart add and priority/category suggestions. Claude through the official PHP SDK with an offline rule-based fallback. The live Claude path is verified against a **fake API server**, not a real API call (no key was available) | [ai-feature.md](docs/ai-feature.md), [backend/src/Ai](backend/src/Ai) |

## Features

- **Tasks**: CRUD with title, description, status, priority, category and due date; filters, search, sort, pagination;
  overdue / due-soon logic in the viewer's time zone; list and **kanban board** with drag and drop and optimistic undo.
- **Dashboard**: stat tiles, 14-day completion chart, due-next list; admins can switch between "mine" and "everyone".
- **Admin console**: user list with role changes and deactivation (the last active admin is protected), all tasks, and a
  filterable **audit log** with before/after diffs.
- **Auth**: register, login, logout, logout everywhere, change password, **password reset by e-mail**, refresh-token rotation.
- **Smart add** (AI), **keyboard shortcuts** (`N`, `Q`, `/`, `G D`, `G T`, `V`, `?`), dark/light toggle.
- **Quality**: responsive down to phones, keyboard and screen-reader support (labelled controls, focus management,
  reduced-motion), strict TypeScript, PHPStan level 8, PSR-12, about 800 backend tests, about 260 frontend tests, 12 end-to-end tests (including a navigation matrix over every screen pair).

## Architecture

```mermaid
flowchart LR
    B[Browser: React SPA] -->|":8080"| N[nginx: static SPA, CSP, /api proxy]
    N -->|FastCGI| P[PHP-FPM: Slim 4 API]
    P -->|PDO, prepared statements| M[(MySQL 8.4)]
    P -->|SMTP| MP[Mailpit]
    PMA[phpMyAdmin] --> M
    B -. profile node .-> NA[Node API: Express 5] --> PG[(PostgreSQL 17)]
```

Layers in the API: **Controller** (HTTP only) -> **Service** (rules, transactions, audit) -> **Repository** (hand-written SQL),
with `TaskPolicy` for authorisation and a middleware pipeline for request ids, security headers, CORS, CSRF, body limit
and rate limits. Design record: [docs/architecture.md](docs/architecture.md).

```
backend/            PHP API: src/ (layers above), migrations/, tests/ (Unit, Integration, Feature), Dockerfile
frontend/           React SPA: src/features/<name>, src/components/ui, e2e/ (Playwright), Dockerfile
node-variant/       Express + PostgreSQL variant (Task 5)
docker/             nginx, php-fpm and MySQL configuration, container entrypoint
deploy/             production compose file and notes (template, Task 6)
docs/               architecture, database, openapi, ai-feature, docker, deployment, ux-spec, screenshots
.github/workflows/  ci.yml (tests, lint, OpenAPI lint, compose smoke + e2e), deploy.yml (manual template)
docker-compose.yml  the local stack
```

## Security

- **Tokens**: a 15-minute JWT access token kept **in memory only** (never in storage), and a 7-day refresh token in an
  **HttpOnly, SameSite=Strict** cookie scoped to the refresh route. Refresh tokens **rotate** on every use, are stored
  hashed, and presenting a rotated one outside a short concurrency window (10 seconds, so two browser tabs refreshing
  together are not logged out) revokes the whole family (**reuse detection**).
- **Per-request user lookup**: the API loads the user on every authenticated request, so a role change, deactivation,
  password change or "log out everywhere" takes effect immediately, not when the JWT expires (revocation is compared at
  one-second granularity).
- **Authorisation**: role checks plus `TaskPolicy` (owner or admin); someone else's task answers **403**. Request bodies
  are whitelisted per field (no mass assignment).
- **Passwords**: Argon2id; policy enforced; generic login errors; reset tokens are single-use, hashed and expire.
- **Abuse limits**: fixed-window **rate limits** kept in MySQL (login per IP and e-mail, register, forgot password, AI, global).
- **CSRF**: cookie endpoints require `X-Requested-With` and a matching `Origin`; bearer endpoints are immune by design.
- **Transport and browser**: strict **CSP** and security headers (nginx for the SPA, the API sends its own), request size
  limit, CORS allow-list, **prepared statements** only, no stack traces in responses, secrets only from the environment
  (the API refuses weak secrets when `APP_ENV=production`).
- **Audit log**: login lockouts, refresh-token reuse, role and account changes, task create/update/delete and password resets are recorded with actor, IP and request id.

## Database

- MySQL 8.4, InnoDB, utf8mb4; foreign keys with explicit `ON DELETE`; CHECK constraints for state rules; ENUMs for status/priority/category.
- Six versioned migrations applied by `php bin/console migrate` under an advisory lock (safe with several containers).
- Composite indexes put equality columns first, then the sort column, then `id`, so list queries are ordered index range
  scans. Each index is justified with `EXPLAIN ANALYZE` output measured on **200,000 tasks**, and rejected indexes are documented too.
- Full write-up: [docs/database.md](docs/database.md); the query catalogue: [docs/queries.sql](docs/queries.sql).

## Testing

```bash
# Backend: PHPUnit (Unit, Integration against real MySQL, Feature through the real Slim app), PHPCS, PHPStan level 8
docker compose up -d db
docker compose run --rm api-dev sh -c "composer install --quiet && composer ci"

# Frontend: Vitest + Testing Library + MSW, ESLint, tsc
cd frontend && npm ci && npm run lint && npm run typecheck && npm test

# End to end: Playwright (system Chrome) against the running stack, about 2 minutes. Includes a navigation matrix
# that opens every screen from every other screen. Needs the demo accounts, so run it on a freshly seeded stack.
docker compose up --build -d --wait
cd frontend && E2E_BASE_URL=http://localhost:8080 npm run test:e2e

# Node variant
cd node-variant && npm ci && npm test       # needs PostgreSQL, see node-variant/README.md
```

`make test` and `make lint` run the first two. The end-to-end suite signs in about 15 times per run and the API allows
30 sign-in attempts per IP every 15 minutes, so wait between back-to-back runs or start the stack with `RATE_LIMIT_ENABLED=false`. **CI** ([ci.yml](.github/workflows/ci.yml)) runs on every push and pull
request: backend (`composer audit`, PHPCS, PHPStan, PHPUnit on MySQL), frontend (lint, typecheck, tests, build), the Node
variant on PostgreSQL, an OpenAPI lint, and finally a Docker Compose smoke test that builds the stack, checks health and
headers, and runs the Playwright suite against it.

## Design decisions and trade-offs

Full lists: [architecture.md section 2](docs/architecture.md#2-decision-log) and [section 17](docs/architecture.md#17-known-limitations-and-trade-offs).

- **Slim 4 + plain PDO**, no ORM: SQL is visible, indexed and tested; services own transactions.
- **Access JWT in memory + rotating HttpOnly refresh cookie**: no token in `localStorage`, short-lived blast radius.
- **403 (not 404) for a foreign task**, as the brief requires; the cost (task ids are enumerable) is documented.
- **Rate limiting and migrations lock in MySQL**: no Redis to operate; fine for this scale, documented upgrade path.
- **SPA and API on one origin** behind nginx: no CORS in production, cookies stay SameSite=Strict.

## Known limitations

- Concurrent edits are last-write-wins (no ETag); offset pagination and `LIKE` search degrade on huge admin lists
  (measured, with the upgrade paths, in [database.md section 8](docs/database.md)).
- No e-mail verification or MFA; HS256 with one shared secret; access tokens outlive a single-device logout by up to 15 minutes.
- Deployment (Task 6) is documented and templated but was never executed against a cloud account.
- The Claude call is tested against a fake server only; the real model's answers have not been observed.
- Task deletion is permanent (the admin audit log keeps a snapshot).

**Time spent:** about 6 hours.

## License

MIT, see [LICENSE](LICENSE).
