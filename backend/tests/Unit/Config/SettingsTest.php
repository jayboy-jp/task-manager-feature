<?php

declare(strict_types=1);

namespace Tests\Unit\Config;

use App\Config\ConfigurationException;
use App\Config\Environment;
use App\Config\Settings;
use App\Security\RateLimitPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    private const GOOD_SECRET = 'a-perfectly-fine-random-secret-0123456789abcdef';

    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private static function production(array $overrides = []): array
    {
        return array_merge([
            'APP_ENV' => 'production',
            'APP_URL' => 'https://tasks.example.com',
            'DB_PASSWORD' => 'a-real-password',
            'JWT_SECRET' => self::GOOD_SECRET,
        ], $overrides);
    }

    public function testDefaultsMatchTheEnvironmentCatalog(): void
    {
        $settings = Settings::fromEnvironment(['JWT_SECRET' => self::GOOD_SECRET]);

        self::assertSame(Environment::Local, $settings->app->environment);
        self::assertFalse($settings->app->debug);
        self::assertSame('http://localhost:8080', $settings->app->url);
        self::assertSame(3306, $settings->database->port);
        self::assertSame(900, $settings->jwt->accessTtlSeconds);
        self::assertSame(604800, $settings->refresh->ttlSeconds);
        self::assertSame(19456, $settings->password->argon2MemoryKib);
        self::assertFalse($settings->mail->isEnabled());
        self::assertSame(65536, $settings->http->maxBodyBytes);
        self::assertSame([], $settings->http->corsAllowedOrigins);
        self::assertSame('auto', $settings->ai->provider);
        self::assertSame('line', $settings->log->format);
        self::assertFalse($settings->seedDemoData);
        self::assertTrue($settings->rateLimit->enabled);
        self::assertSame(['max' => 5, 'window' => 900], $settings->rateLimit->limit(RateLimitPolicy::LoginIpEmail));
        self::assertSame(['max' => 300, 'window' => 60], $settings->rateLimit->limit(RateLimitPolicy::Global));
    }

    public function testParsesOverridesAndNormalisesValues(): void
    {
        $settings = Settings::fromEnvironment([
            'JWT_SECRET' => self::GOOD_SECRET,
            'APP_URL' => 'https://tasks.example.com/',
            'APP_DEBUG' => 'true',
            'DB_PORT' => '3307',
            'DB_SSL_CA' => '/etc/ssl/ca.pem',
            'CORS_ALLOWED_ORIGINS' => ' http://localhost:5173/ , ,http://127.0.0.1:5173',
            'MAIL_HOST' => 'mailpit',
            'MAIL_ENCRYPTION' => 'TLS',
            'RATE_LIMIT_ENABLED' => 'false',
            'RATE_LIMIT_AI_USER_MAX' => '7',
        ]);

        self::assertSame('https://tasks.example.com', $settings->app->url);
        self::assertTrue($settings->app->secureCookies());
        self::assertTrue($settings->app->debug);
        self::assertSame(3307, $settings->database->port);
        self::assertSame('/etc/ssl/ca.pem', $settings->database->sslCa);
        self::assertSame(['http://localhost:5173', 'http://127.0.0.1:5173'], $settings->http->corsAllowedOrigins);
        self::assertTrue($settings->mail->isEnabled());
        self::assertSame('tls', $settings->mail->encryption);
        self::assertFalse($settings->rateLimit->enabled);
        self::assertSame(7, $settings->rateLimit->limit(RateLimitPolicy::AiUser)['max']);
    }

    public function testProductionDefaultsToJsonLogs(): void
    {
        self::assertSame('json', Settings::fromEnvironment(self::production())->log->format);
    }

    public function testAProductionConfigurationWithRealValuesBoots(): void
    {
        $settings = Settings::fromEnvironment(self::production());

        self::assertTrue($settings->app->isProduction());
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function invalidEnvironments(): iterable
    {
        yield 'bad integer' => [['DB_PORT' => 'abc'], 'DB_PORT'];
        yield 'integer out of range' => [['DB_PORT' => '70000'], 'DB_PORT'];
        yield 'bad boolean' => [['APP_DEBUG' => 'maybe'], 'APP_DEBUG'];
        yield 'unknown environment' => [['APP_ENV' => 'staging'], 'APP_ENV'];
        yield 'unknown mail encryption' => [['MAIL_ENCRYPTION' => 'starttls'], 'MAIL_ENCRYPTION'];
        yield 'unknown ai provider' => [['AI_PROVIDER' => 'gpt'], 'AI_PROVIDER'];
        yield 'unknown log level' => [['LOG_LEVEL' => 'verbose'], 'LOG_LEVEL'];
        yield 'zero rate limit window' => [['RATE_LIMIT_GLOBAL_WINDOW' => '0'], 'RATE_LIMIT_GLOBAL_WINDOW'];
    }

    /** @param array<string, string> $env */
    #[DataProvider('invalidEnvironments')]
    public function testInvalidValuesNameTheVariable(array $env, string $variable): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage($variable);

        Settings::fromEnvironment(array_merge(['JWT_SECRET' => self::GOOD_SECRET], $env));
    }

    #[DataProvider('shortSecrets')]
    public function testAShortSecretIsRejectedInEveryEnvironment(string $secret): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('JWT_SECRET');

        Settings::fromEnvironment(['APP_ENV' => 'local', 'JWT_SECRET' => $secret]);
    }

    /** @return iterable<string, array{string}> */
    public static function shortSecrets(): iterable
    {
        yield 'missing' => [''];
        yield 'one character short' => [str_repeat('x', 31)];
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function unsafeProductionEnvironments(): iterable
    {
        yield 'development placeholder secret' => [['JWT_SECRET' => 'dev-only-insecure-jwt-secret-change-me-before-production-0123456789'], 'JWT_SECRET'];
        yield 'secret starting with dev-only' => [['JWT_SECRET' => 'dev-only-' . self::GOOD_SECRET], 'JWT_SECRET'];
        yield 'secret containing change-me' => [['JWT_SECRET' => 'prefix-change-me-' . self::GOOD_SECRET], 'JWT_SECRET'];
        yield 'relative APP_URL' => [['APP_URL' => 'tasks.example.com'], 'APP_URL'];
        yield 'APP_URL with another scheme' => [['APP_URL' => 'ftp://tasks.example.com'], 'APP_URL'];
        yield 'empty database password' => [['DB_PASSWORD' => ''], 'DB_PASSWORD'];
        yield 'demo data enabled' => [['SEED_DEMO_DATA' => 'true'], 'SEED_DEMO_DATA'];
    }

    /** @param array<string, string> $overrides */
    #[DataProvider('unsafeProductionEnvironments')]
    public function testProductionRefusesToBootWithUnsafeValues(array $overrides, string $variable): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage($variable);

        Settings::fromEnvironment(self::production($overrides));
    }

    public function testTheSameUnsafeValuesAreFineOutsideProduction(): void
    {
        $settings = Settings::fromEnvironment([
            'APP_ENV' => 'local',
            'JWT_SECRET' => 'dev-only-insecure-jwt-secret-change-me-before-production-0123456789',
            'SEED_DEMO_DATA' => 'true',
        ]);

        self::assertTrue($settings->seedDemoData);
    }

    public function testErrorMessagesNeverContainTheSecret(): void
    {
        try {
            Settings::fromEnvironment(self::production(['JWT_SECRET' => 'dev-only-' . self::GOOD_SECRET]));
            self::fail('Expected a ConfigurationException.');
        } catch (ConfigurationException $e) {
            self::assertStringNotContainsString(self::GOOD_SECRET, $e->getMessage());
        }
    }
}
