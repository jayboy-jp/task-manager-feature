# Task Manager API (backend)

PHP 8.3, Slim 4, PDO/MySQL 8.4, PHP-DI, Monolog, firebase/php-jwt. The binding design is
[`docs/architecture.md`](../docs/architecture.md), the HTTP contract is [`docs/openapi.yaml`](../docs/openapi.yaml).
This file is the practical guide: how to run, test and extend the code.

## Run it

The normal way is Docker Compose from the repository root, which builds this image, starts MySQL, migrates and
seeds the demo data (see the root README):

```bash
docker compose up --build        # API + SPA at http://localhost:8080
```

Without Docker (PHP 8.3 with `pdo_mysql`, Composer, and a MySQL 8.0+ server):

```bash
cd backend
cp .env.example .env             # adjust DB_* if needed
composer install
php bin/console migrate
php bin/console seed             # optional demo data
php -S 127.0.0.1:8000 -t public public/index.php    # http://localhost:8000/api/health
```

Real environment variables always win over `.env`. The full variable catalog is section 10 of the architecture
document; every variable is parsed and validated in one place, `App\Config\Settings`.

## Tooling in Docker (no local PHP needed)

The `api-dev` Compose service is the tooling container (profile `dev`, code bind-mounted at `/app`). It talks to the
`db` service and uses the `<DB_DATABASE>_test` database, which the MySQL init script creates for the application user.

```bash
docker compose up -d db                                   # the only service the tests need
docker compose run --rm api-dev composer install          # first time only (vendor/ is gitignored)
docker compose run --rm api-dev composer test             # PHPUnit: Unit + Integration + Feature
docker compose run --rm api-dev composer lint             # PHP_CodeSniffer, PSR-12
docker compose run --rm api-dev composer analyse          # PHPStan level 8, no baseline
docker compose run --rm api-dev composer ci               # lint, analyse, test (what CI runs)
docker compose run --rm api-dev vendor/bin/phpunit --filter HealthTest      # one test
docker compose run --rm api-dev vendor/bin/phpunit --testsuite Unit        # no database needed
```

Console commands against the running stack:

```bash
docker compose exec api php bin/console migrate
docker compose exec api php bin/console migrate:status
docker compose exec api php bin/console seed             # demo data (refuses in production)
docker compose exec api php bin/console user:create --email=me@example.com --name="Me" --role=admin
```

The same image works without Compose, against any MySQL you can reach (handy for CI or a throw-away database):

```bash
docker run --rm --network <net> -v "$PWD":/app -w /app \
  -e DB_HOST=<mysql-host> -e DB_PORT=3306 -e DB_USERNAME=<user> -e DB_PASSWORD=<password> -e DB_DATABASE=<scratch_db> \
  tm-api:dev vendor/bin/phpunit
```

`tm-api:dev` is built from `backend/Dockerfile` (`--target dev`) with the repository root as the build context.
The test database is created on demand when the user may `CREATE DATABASE`, migrated once per run, and every table
is truncated before each test. Never point the tests at a database that holds data you care about.

## Layout

```
bin/console                 CLI entry point (Symfony Console, commands discovered from src/Console)
public/index.php            HTTP entry point and the router script of `php -S`
config/container.php        merges config/container/*.php (PHP-DI definitions, one file per module)
config/routes.php           registers config/routes/*.php inside the /api group
migrations/NNNN_name.sql    applied once, in order, by `migrate`
src/Bootstrap               ContainerFactory (env -> Settings -> container), AppFactory (Slim pipeline + routes)
src/Config                  Settings and the typed settings objects, production safety checks
src/Domain                  enums and readonly value objects (User, Task, AuditEntry)
src/Exception               HttpException hierarchy (maps to the error envelope) and internal exceptions
src/Http                    Responder, ErrorHandler, Controller/, Middleware/, Presenter/, Request/
src/Repository              hand-written SQL, PDO prepared statements, no interfaces
src/Service, Policy         business rules, transactions, authorization
src/Security                JWT, password hashing, refresh tokens, rate limiter
src/Database                ConnectionFactory, Transactor, Migrator
src/Console, Logging, Mail, Support, Validation
tests/Unit                  pure logic, no I/O
tests/Integration           real MySQL: repositories, Migrator, console commands, container
tests/Feature               the real Slim app driven with PSR-7 requests ($app->handle()), no web server
tests/Support               IntegrationTestCase, FrozenClock, UserFactory, TokenFactory
```

### Request pipeline

Execution order (outermost first), registered in reverse by `AppFactory` because Slim runs the last added first:
RequestId, AccessLog, SecurityHeaders, Cors, ErrorMiddleware (`ErrorHandler`), BodyLimit, ClientContext, JsonBody,
Routing, then the route-group middleware (auth, role, rate limit) and the controller.

## Conventions

* `declare(strict_types=1)`, `final` classes, constructor promotion, readonly value objects, PSR-12.
* Controllers are thin: validate with `Validator`, call one service method, present, respond through `Responder`.
  They throw nothing themselves; services throw `App\Exception\*HttpException` subclasses and `ErrorHandler` renders
  them. An unexpected error is always a generic 500 envelope; details only go to the log, with the request id.
* Only services open transactions (`Transactor::run`). Repositories never do, so they compose.
* SQL uses prepared statements with real server-side prepares: a named placeholder appears once per statement,
  dynamic identifiers come from fixed maps, datetimes are bound through `Time::toDb()` (UTC, whole seconds).
* Authorization subject is explicit (`User $actor`), never read from ambient state. `RequestContext` is only
  metadata (request id, ip, user agent, viewer time zone).
* Slim binds route and route-group closures to the container, so they must NOT be `static` (a static closure makes
  Slim emit a warning and the route fail). Controller references (`[Controller::class, 'method']`) are unaffected.
* Settings hold secrets and are injected into the live container by `ContainerFactory`, never written into
  the compiled container (`var/cache/container`, production only).
* Logs go to stderr, JSON when `LOG_FORMAT=json` (default in production). Context keys that look like credentials
  are redacted. Logging stack traces is for unexpected exceptions only; a trace never reaches a response.

## How to add things

**A module** (say `reports`): put classes under the layers above; PHP-DI autowires concrete classes, so add
`config/container/reports.php` only for interfaces or scalar configuration, and `config/routes/reports.php` returning
`static function (RouteCollectorProxy $group): void`, then list the module name in `config/routes.php`.

**A console command**: add `src/Console/FooCommand.php` with `#[AsCommand(name: 'foo', ...)]`. It is discovered and
loaded lazily from the container, constructor dependencies are autowired. Return `Command::SUCCESS` or
`Command::FAILURE` and print one clear line per action.

**A migration**: add `migrations/000N_what_it_does.sql`. Statements end with `;` at the end of a line; semicolons
never appear inside comments or string literals; no `DELIMITER` blocks; write each statement so a re-run is harmless
(`IF NOT EXISTS`, no-op upserts) because MySQL DDL is not transactional. Never edit an applied migration: the
checksum is recorded and `migrate` refuses a changed file. Add a new one instead.

**A test**: extend `Tests\Support\IntegrationTestCase` for anything that needs the app or the database. It gives you
`request()`, `json()`, `bearer()`, `assertError()`, a `FrozenClock`, a recording logger (`$this->logs`), and
`boot(['ENV_VAR' => 'value'])` to rebuild the app with different settings (for example
`['RATE_LIMIT_ENABLED' => 'true']`). Get `UserFactory` (accounts, cheap hashing) and `TokenFactory` (tokens: valid, expired, forged, wrong issuer or audience, `alg=none`, HS384) from the container: `$this->container->get(UserFactory::class)`. Plain unit tests extend
PHPUnit's `TestCase` and touch no I/O.
