<?php

declare(strict_types=1);

namespace Tests\Integration\Bootstrap;

use App\Bootstrap\AppFactory;
use App\Bootstrap\ContainerFactory;
use App\Config\ConfigurationException;
use App\Config\Settings;
use App\Http\ErrorHandler;
use App\Mail\Mailer;
use App\Mail\NullMailer;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Slim\Psr7\Factory\ServerRequestFactory;

/** The production boot path: guards, compilation, and the promise that no secret reaches the compiled cache. */
final class ContainerFactoryTest extends TestCase
{
    private const SECRET = 'a-secret-that-must-never-be-written-to-the-cache-0123456789';
    private const CACHE = __DIR__ . '/../../../var/cache/container';

    protected function setUp(): void
    {
        $this->removeCache();
    }

    protected function tearDown(): void
    {
        $this->removeCache();
    }

    private function removeCache(): void
    {
        foreach (glob(self::CACHE . '/*') ?: [] as $file) {
            unlink($file);
        }
    }

    /** @return array<string, string> */
    private function production(): array
    {
        return [
            'APP_ENV' => 'production',
            'APP_URL' => 'https://tasks.example.com',
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => '1',
            'DB_PASSWORD' => 'a-database-password-for-this-test',
            'JWT_SECRET' => self::SECRET,
        ];
    }

    public function testProductionRefusesToBootWithAnUnsafeConfiguration(): void
    {
        $this->expectException(ConfigurationException::class);

        ContainerFactory::create(dirname(__DIR__, 3), array_merge($this->production(), ['SEED_DEMO_DATA' => 'true']));
    }

    public function testProductionCompilesTheContainerWithoutWritingSecretsToDisk(): void
    {
        $container = ContainerFactory::create(dirname(__DIR__, 3), $this->production());

        self::assertInstanceOf(Settings::class, $container->get(Settings::class));
        self::assertInstanceOf(ErrorHandler::class, $container->get(ErrorHandler::class));
        self::assertInstanceOf(NullMailer::class, $container->get(Mailer::class));

        $files = glob(self::CACHE . '/*.php') ?: [];
        self::assertNotSame([], $files, 'A compiled container was expected under var/cache/container.');
        foreach ($files as $file) {
            $compiled = (string) file_get_contents($file);
            self::assertStringNotContainsString(self::SECRET, $compiled);
            self::assertStringNotContainsString('a-database-password-for-this-test', $compiled);
        }
    }

    public function testTheCompiledApplicationServesRequestsAndMapsAnUnreachableDatabaseTo503(): void
    {
        $container = ContainerFactory::create(dirname(__DIR__, 3), $this->production());
        $container->set(LoggerInterface::class, new NullLogger());
        $app = AppFactory::create($container);
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/api/health');

        $response = $app->handle($request);

        // Port 1 is closed: the point is that the whole compiled wiring (middleware, routes, controller) works.
        self::assertSame(503, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('max-age=31536000; includeSubDomains', $response->getHeaderLine('Strict-Transport-Security'));
    }

    public function testOneDatabaseConnectionIsSharedWithinAContainer(): void
    {
        // information_schema exists on every MySQL server, so this test does not depend on another test (or on
        // docker compose) having created taskmanager_test first: opening the connection is the point, not the data.
        $env = array_merge($_ENV, getenv(), ['APP_ENV' => 'testing', 'DB_DATABASE' => 'information_schema']);
        $container = ContainerFactory::create(dirname(__DIR__, 3), $env);

        self::assertSame($container->get(PDO::class), $container->get(PDO::class));
    }
}
