# Docker

The whole project runs from [`docker-compose.yml`](../docker-compose.yml) (Compose project name `tm`). No `.env` file is
needed: every variable is written `${NAME:-default}` with the same default as [`.env.example`](../.env.example).

```bash
docker compose up --build                 # db, api, web, phpmyadmin, mailpit
docker compose --profile tools up         # + swagger-ui
docker compose --profile node up --build  # + postgres, node-api
```

## Services

| Service | Image / build | Host port (variable) | Memory cap | Profile | Notes |
|---|---|---|---|---|---|
| `db` | `mysql:8.4` | none (use phpMyAdmin) | 640 MB | default | volume `mysql_data`; config in `docker/mysql/conf.d`; init script creates the `<DB_DATABASE>_test` database for the test suite |
| `api` | `backend/Dockerfile`, target `prod` (PHP 8.3 FPM, Alpine) | none | 256 MB | default | runs `db:wait`, `migrate`, `seed` (if `SEED_DEMO_DATA=true`), then PHP-FPM |
| `web` | `frontend/Dockerfile` (Node build, then nginx) | 8080 (`WEB_PORT`) | 64 MB | default | serves the SPA, proxies `/api/` to `api:9000` over FastCGI, sets the CSP |
| `phpmyadmin` | `phpmyadmin:5` | 8081 (`PMA_PORT`) | 128 MB | default | log in with `DB_USERNAME` / `DB_PASSWORD` |
| `mailpit` | `axllent/mailpit` | 8025 (`MAILPIT_UI_PORT`) | 64 MB | default | SMTP sink on `mailpit:1025` inside the network |
| `swagger-ui` | `swaggerapi/swagger-ui` | 8082 (`SWAGGER_PORT`) | 64 MB | `tools` | serves `docs/openapi.yaml` |
| `postgres` | `postgres:17-alpine` | none | 256 MB | `node` | volume `pg_data`; loads `node-variant/db/schema.sql` and `seed.sql` on an empty data directory |
| `node-api` | `node-variant/Dockerfile` | 3001 (`NODE_API_PORT`) | 128 MB | `node` | accepts the tokens of the PHP API (same `JWT_*` values) |
| `api-dev` | `backend/Dockerfile`, target `dev` | none | 768 MB | `dev` | tooling container for tests and static analysis, code bind-mounted; never started by `up` |

Volumes: `mysql_data` (the demo database) and `pg_data` (Node variant). Only `web`, `phpmyadmin`, `mailpit` (and the
optional profiles) publish a port; MySQL and PHP-FPM are reachable only inside the Compose network.

## Start-up order and health

`db` (healthcheck `mysqladmin ping` over TCP) -> `api` (healthy once `/tmp/tm-ready` exists, written by the entrypoint after
migrations and seeding, and PHP-FPM accepts connections) -> `web` (healthy when `/healthz` answers). `docker compose up --wait`
therefore returns only when the application is usable. Migrations run under a MySQL advisory lock, so starting several
API containers together is safe.

## Configuration

Override anything by copying `.env.example` to `.env` (git-ignored) or by exporting the variable:

```bash
WEB_PORT=9090 APP_URL=http://localhost:9090 docker compose up --build    # another host port
RATE_LIMIT_ENABLED=false docker compose up -d                              # e.g. before a long e2e session
ANTHROPIC_API_KEY=sk-... docker compose up -d api                          # enable Claude for Smart add
```

If you change `WEB_PORT`, also set `APP_URL` (cookies, the CSRF origin check and reset links use it). The two `VITE_*`
variables are baked into the SPA when the `web` image is built, so changing them needs `--build`.
The container wiring (`DB_HOST`, `DB_PORT`, `DATABASE_URL`) is fixed by Compose.

## Why the memory caps

The demo must run on a laptop next to a browser and an editor. MySQL gets 640 MB with a 128 MB InnoDB buffer pool and
`performance_schema` off; PHP-FPM runs at most 10 workers with a 128 MB PHP limit each; nginx needs 64 MB. The whole default
stack stays around 1.3 GB. The caps are limits, not reservations, and can be raised in `docker-compose.yml`.

## Everyday commands

```bash
docker compose ps                                   # status and health
docker compose logs -f api                          # API log (access log + errors, one line per request)
docker compose exec api php bin/console migrate:status
docker compose exec api php bin/console user:create --email=me@example.com --name="Me" --role=admin
docker compose exec api php bin/console tokens:purge
docker compose exec db mysql -uroot -p"$DB_ROOT_PASSWORD" taskmanager      # default root password: root_dev_password
docker compose run --rm api-dev sh -c "composer install --quiet && composer ci"   # tests + static analysis
```

For the 200,000-task performance data used in [database.md](database.md), see `backend/database/perf/README.md`.

## Resetting data

```bash
docker compose down            # keeps the database
docker compose down -v         # deletes the volumes (all data), the next up re-creates and re-seeds
docker compose exec api php bin/console seed --fresh   # rebuild only the demo data
```

## Troubleshooting

| Problem | Cause and fix |
|---|---|
| `bind: address already in use` | Another program uses 8080/8081/8025: set `WEB_PORT`, `PMA_PORT`, `MAILPIT_UI_PORT` in `.env` |
| `api` stays `starting` then unhealthy | See `docker compose logs api`. Typical: wrong `DB_*` override, or `APP_ENV=production` with the demo `JWT_SECRET` / `SEED_DEMO_DATA=true` (the API refuses to start, on purpose) |
| `db` unhealthy on first start | The first initialisation takes up to 30-60 s on slow disks; `docker compose logs db`. If a previous run was killed mid-init, `docker compose down -v` and retry |
| `exec ... bad interpreter` / `^M` on Windows | A file was checked out with CRLF. `.gitattributes` prevents it; re-clone, do not copy the folder from another tool |
| Containers killed (exit 137) | The Docker VM is out of memory. Give Docker Desktop 3 GB or more, or start fewer services |
| Login says "too many attempts" (HTTP 429) | Login is limited to 5 failed attempts per 15 min per IP and e-mail, and to 30 attempts of any kind per 15 min per IP (a shared office or a long e2e session can reach that). Wait for `Retry-After`, or start with `RATE_LIMIT_ENABLED=false` |
| Reset e-mail not arriving | Open Mailpit (http://localhost:8025); `MAIL_HOST` must be `mailpit` (the default) |
| Old SPA after a rebuild | Hard-reload; the bundle file names are content-hashed, `index.html` is served `no-cache` |
