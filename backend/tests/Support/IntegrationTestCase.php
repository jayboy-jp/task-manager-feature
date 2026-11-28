<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Bootstrap\AppFactory;
use App\Bootstrap\ContainerFactory;
use App\Config\DatabaseSettings;
use App\Config\Settings;
use App\Database\ConnectionFactory;
use App\Database\Migrator;
use App\Logging\RedactingProcessor;
use App\Logging\RequestContextProcessor;
use App\Support\RequestContext;
use DI\Container;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;

/**
 * Boots the REAL application in-process (same container, same middleware pipeline, same routes) against a real
 * MySQL database and dispatches PSR-7 requests through $app->handle(): no web server, no network.
 *
 * The database named by DB_DATABASE is created and migrated on first use, and every table is emptied before each
 * test. Rate limiting is off unless a test passes RATE_LIMIT_ENABLED=true to boot(). The clock is frozen and the
 * logger records into $logs, so tests can assert on both.
 */
abstract class IntegrationTestCase extends TestCase
{
    /** Tables emptied before every test. `roles` is seeded by the migrations and `schema_migrations` is the ledger. */
    private const MUTABLE_TABLES = ['audit_logs', 'refresh_tokens', 'password_reset_tokens', 'rate_limits', 'tasks', 'users'];

    private static bool $databaseReady = false;

    protected Container $container;

    /** @var App<ContainerInterface> */
    protected App $app;

    protected FrozenClock $clock;
    protected TestHandler $logs;
    protected PDO $pdo;

    protected function setUp(): void
    {
        parent::setUp();
        $settings = self::settings();
        self::prepareDatabase($settings->database);
        $this->pdo = ConnectionFactory::create($settings->database);
        $this->truncate($this->pdo);
        $this->boot();
    }

    protected function tearDown(): void
    {
        // PHPUnit keeps every TestCase object until the run ends. Dropping the application and the PDO handles lets
        // PHP close their MySQL connections now instead of exhausting max_connections on a long run.
        unset($this->app, $this->container, $this->pdo);
        gc_collect_cycles();
        parent::tearDown();
    }

    /**
     * (Re)builds the application. $overrides replace single environment variables, for example
     * ['RATE_LIMIT_ENABLED' => 'true'] or ['DB_PORT' => '1'] for an unreachable database.
     *
     * @param array<string, string> $overrides
     */
    protected function boot(array $overrides = []): void
    {
        $this->container = ContainerFactory::create(self::basePath(), array_merge(self::environment(), $overrides));

        $this->clock = new FrozenClock();
        $this->container->set(ClockInterface::class, $this->clock);

        $this->logs = new TestHandler();
        $this->container->set(\Psr\Log\LoggerInterface::class, new Logger(
            'test',
            [$this->logs],
            [new RedactingProcessor(), new RequestContextProcessor($this->container->get(RequestContext::class))],
        ));

        $this->app = AppFactory::create($this->container);
    }

    /**
     * @param array<string, string> $headers
     * @param array<array-key, mixed>|string|null $body an array is sent as JSON, a string as it is
     * @param array<string, string> $server extra server parameters (REMOTE_ADDR, ...)
     */
    protected function request(string $method, string $uri, array $headers = [], array|string|null $body = null, array $server = []): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest($method, $uri, array_merge(['REMOTE_ADDR' => '203.0.113.7'], $server));
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        if ($body !== null) {
            $payload = is_array($body) ? json_encode($body, JSON_THROW_ON_ERROR) : $body;
            if (is_array($body) && !$request->hasHeader('Content-Type')) {
                $request = $request->withHeader('Content-Type', 'application/json');
            }
            $request = $request->withBody((new StreamFactory())->createStream($payload));
        }

        return $this->app->handle($request);
    }

    protected function scalar(string $sql): mixed
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute();

        return $statement->fetchColumn();
    }

    /** @return list<mixed> the first column of every row */
    protected function column(string $sql): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute();

        return array_values($statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @return array<string, mixed>|false */
    protected function row(string $sql): array|false
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute();

        return $statement->fetch();
    }

    /** @return array{Authorization: string} */
    protected function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer ' . $token];
    }

    /** @return array<string, mixed> the decoded JSON body of a response */
    protected function json(ResponseInterface $response): array
    {
        $decoded = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * Asserts the error envelope of docs/openapi.yaml: status, error.code, a message, the request id, and
     * (when given) exactly these invalid fields.
     *
     * @param list<string>|null $fields
     */
    protected function assertError(ResponseInterface $response, int $status, string $code, ?array $fields = null): void
    {
        self::assertSame($status, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));

        $body = $this->json($response);
        self::assertSame(['error'], array_keys($body));
        $error = $body['error'];
        self::assertIsArray($error);
        self::assertSame($code, $error['code']);
        self::assertIsString($error['message']);
        self::assertNotSame('', $error['message']);
        self::assertSame($response->getHeaderLine('X-Request-Id'), $error['request_id']);

        if ($fields !== null) {
            self::assertIsArray($error['fields'] ?? null);
            $actual = array_keys($error['fields']);
            sort($actual);
            sort($fields);
            self::assertSame($fields, $actual);
        }
    }

    /**
     * The process environment as the suite sees it (phpunit.xml.dist plus whatever the runner provides).
     *
     * @return array<string, mixed>
     */
    protected static function environment(): array
    {
        return array_merge($_ENV, getenv());
    }

    protected static function basePath(): string
    {
        return dirname(__DIR__, 2);
    }

    protected static function settings(): Settings
    {
        return Settings::fromEnvironment(self::environment());
    }

    /** Creates the test database when the user is allowed to, then applies the migrations once per run. */
    private static function prepareDatabase(DatabaseSettings $settings): void
    {
        if (self::$databaseReady) {
            return;
        }

        try {
            $server = new PDO(
                sprintf('mysql:host=%s;port=%d', $settings->host, $settings->port),
                $settings->user,
                $settings->password,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
            $server->exec(sprintf(
                'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci',
                str_replace('`', '``', $settings->name),
            ));
        } catch (PDOException) {
            // No CREATE privilege (docker compose pre-creates the test database): connecting below tells the truth.
        }

        (new Migrator(ConnectionFactory::create($settings), self::basePath() . '/migrations'))->migrate();
        self::$databaseReady = true;
    }

    private function truncate(PDO $pdo): void
    {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (self::MUTABLE_TABLES as $table) {
            $pdo->exec('TRUNCATE TABLE ' . $table);
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}
