<?php

declare(strict_types=1);

namespace App\Config;

use App\Security\RateLimitPolicy;

/**
 * Immutable aggregate of every setting. Parsing and validation of every environment variable lives here and
 * nowhere else; the rest of the code receives typed values and never touches getenv().
 */
final readonly class Settings
{
    private const MIN_JWT_SECRET_LENGTH = 32;

    /** Default {max, window seconds} per policy (docs/architecture.md, section 10.4). */
    private const RATE_LIMIT_DEFAULTS = [
        'login_ip_email' => [5, 900],
        'login_ip' => [30, 900],
        'register_ip' => [10, 3600],
        'forgot_ip' => [5, 3600],
        'forgot_email' => [3, 3600],
        'password_change_user' => [5, 900],
        'ai_user' => [30, 3600],
        'global' => [300, 60],
    ];

    public function __construct(
        public AppSettings $app,
        public DatabaseSettings $database,
        public JwtSettings $jwt,
        public RefreshSettings $refresh,
        public PasswordSettings $password,
        public MailSettings $mail,
        public HttpSettings $http,
        public RateLimitSettings $rateLimit,
        public AiSettings $ai,
        public LogSettings $log,
        public bool $seedDemoData,
    ) {
    }

    /**
     * @param array<string, mixed> $env
     * @throws ConfigurationException
     */
    public static function fromEnvironment(array $env): self
    {
        $reader = new EnvReader($env);

        $environment = Environment::from($reader->choice('APP_ENV', 'local', array_column(Environment::cases(), 'value')));
        $app = new AppSettings(
            $environment,
            $reader->bool('APP_DEBUG', false),
            rtrim($reader->string('APP_URL', 'http://localhost:8080'), '/'),
            $reader->string('APP_VERSION', '1.0.0'),
        );

        $settings = new self(
            app: $app,
            database: new DatabaseSettings(
                host: $reader->string('DB_HOST', '127.0.0.1'),
                port: $reader->int('DB_PORT', 3306, 1, 65535),
                name: $reader->string('DB_DATABASE', 'taskmanager'),
                user: $reader->string('DB_USERNAME', 'taskmanager'),
                password: $reader->string('DB_PASSWORD'),
                sslCa: $reader->optionalString('DB_SSL_CA'),
            ),
            jwt: new JwtSettings(
                secret: $reader->string('JWT_SECRET'),
                accessTtlSeconds: $reader->int('JWT_ACCESS_TTL_SECONDS', 900, 1),
                issuer: $reader->string('JWT_ISSUER', 'task-manager-api'),
                audience: $reader->string('JWT_AUDIENCE', 'task-manager-web'),
                leewaySeconds: $reader->int('JWT_LEEWAY_SECONDS', 5, 0, 300),
            ),
            refresh: new RefreshSettings(
                ttlSeconds: $reader->int('REFRESH_TTL_SECONDS', 604800, 1),
                absoluteTtlSeconds: $reader->int('REFRESH_ABSOLUTE_TTL_SECONDS', 2592000, 1),
                reuseLeewaySeconds: $reader->int('REFRESH_REUSE_LEEWAY_SECONDS', 10, 0),
            ),
            password: new PasswordSettings(
                resetTtlSeconds: $reader->int('PASSWORD_RESET_TTL_SECONDS', 3600, 60),
                argon2MemoryKib: $reader->int('PASSWORD_ARGON2_MEMORY_KIB', 19456, 8),
                argon2TimeCost: $reader->int('PASSWORD_ARGON2_TIME_COST', 2, 1),
                bcryptCost: $reader->int('PASSWORD_BCRYPT_COST', 12, 4, 31),
            ),
            mail: new MailSettings(
                host: $reader->optionalString('MAIL_HOST'),
                port: $reader->int('MAIL_PORT', 1025, 1, 65535),
                username: $reader->optionalString('MAIL_USERNAME'),
                password: $reader->optionalString('MAIL_PASSWORD'),
                encryption: $reader->choice('MAIL_ENCRYPTION', 'none', ['none', 'tls', 'ssl']),
                fromAddress: $reader->string('MAIL_FROM_ADDRESS', 'no-reply@taskflow.local'),
                fromName: $reader->string('MAIL_FROM_NAME', 'TaskFlow'),
            ),
            http: new HttpSettings(
                corsAllowedOrigins: array_map(
                    static fn (string $origin): string => rtrim($origin, '/'),
                    $reader->list('CORS_ALLOWED_ORIGINS'),
                ),
                maxBodyBytes: $reader->int('REQUEST_MAX_BODY_BYTES', 65536, 1024),
            ),
            rateLimit: self::rateLimits($reader),
            ai: new AiSettings(
                provider: $reader->choice(
                    'AI_PROVIDER',
                    AiSettings::PROVIDER_AUTO,
                    [AiSettings::PROVIDER_AUTO, AiSettings::PROVIDER_CLAUDE, AiSettings::PROVIDER_HEURISTIC],
                ),
                apiKey: $reader->optionalString('ANTHROPIC_API_KEY'),
                model: $reader->string('ANTHROPIC_MODEL', 'claude-opus-5-5'),
                timeoutSeconds: $reader->int('AI_TIMEOUT_SECONDS', 20, 1, 120),
            ),
            log: new LogSettings(
                level: $reader->choice('LOG_LEVEL', 'info', ['debug', 'info', 'notice', 'warning', 'error']),
                format: $reader->choice(
                    'LOG_FORMAT',
                    $app->isProduction() ? LogSettings::FORMAT_JSON : LogSettings::FORMAT_LINE,
                    [LogSettings::FORMAT_LINE, LogSettings::FORMAT_JSON],
                ),
            ),
            seedDemoData: $reader->bool('SEED_DEMO_DATA', false),
        );

        $settings->assertSafe();

        return $settings;
    }

    /**
     * Refuses to boot with a configuration that is wrong everywhere (a key php-jwt 7 would reject on the first
     * token) or unsafe in production (placeholder secrets, no database password, demo accounts).
     *
     * @throws ConfigurationException
     */
    private function assertSafe(): void
    {
        if (strlen($this->jwt->secret) < self::MIN_JWT_SECRET_LENGTH) {
            throw new ConfigurationException(sprintf('JWT_SECRET must be at least %d characters long.', self::MIN_JWT_SECRET_LENGTH));
        }

        if (!$this->app->isProduction()) {
            return;
        }

        if (str_starts_with($this->jwt->secret, 'dev-only') || str_contains($this->jwt->secret, 'change-me')) {
            throw new ConfigurationException('JWT_SECRET is still a development placeholder: generate one with `openssl rand -base64 48`.');
        }
        if (filter_var($this->app->url, FILTER_VALIDATE_URL) === false || !preg_match('#^https?://#', $this->app->url)) {
            throw new ConfigurationException('APP_URL must be an absolute http(s) URL in production.');
        }
        if ($this->database->password === '') {
            throw new ConfigurationException('DB_PASSWORD must be set in production.');
        }
        if ($this->seedDemoData) {
            throw new ConfigurationException('SEED_DEMO_DATA must be false in production.');
        }
    }

    private static function rateLimits(EnvReader $reader): RateLimitSettings
    {
        $limits = [];
        foreach (RateLimitPolicy::cases() as $policy) {
            [$defaultMax, $defaultWindow] = self::RATE_LIMIT_DEFAULTS[$policy->value];
            $prefix = 'RATE_LIMIT_' . strtoupper($policy->value);
            $limits[$policy->value] = [
                'max' => $reader->int($prefix . '_MAX', $defaultMax, 1),
                'window' => $reader->int($prefix . '_WINDOW', $defaultWindow, 1),
            ];
        }

        return new RateLimitSettings($reader->bool('RATE_LIMIT_ENABLED', true), $limits);
    }
}
