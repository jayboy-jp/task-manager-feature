<?php

declare(strict_types=1);

namespace App\Bootstrap;

use App\Config\ConfigurationException;
use App\Config\Settings;
use DI\Container;
use DI\ContainerBuilder;
use Dotenv\Dotenv;

/**
 * Builds the PSR-11 container: environment -> validated Settings -> PHP-DI with the module definitions.
 * Used by the HTTP entry point, bin/console and the test suite, so all three boot the same way.
 */
final class ContainerFactory
{
    /**
     * @param array<string, mixed>|null $environment null reads the process environment, topped up by the optional
     *                                               `.env` file (real variables always win). An array is used
     *                                               as the entire environment: that is how tests stay hermetic.
     * @throws ConfigurationException when the configuration is invalid or, in production, unsafe
     */
    public static function create(string $basePath, ?array $environment = null): Container
    {
        $settings = Settings::fromEnvironment($environment ?? self::processEnvironment($basePath));

        $builder = new ContainerBuilder(Container::class);
        $builder->useAutowiring(true);
        $builder->useAttributes(false);
        $builder->addDefinitions(['app.base_path' => $basePath]);
        $builder->addDefinitions(require $basePath . '/config/container.php');
        if ($settings->app->isProduction()) {
            $builder->enableCompilation($basePath . '/var/cache/container');
        }

        $container = $builder->build();

        // Settings hold secrets, so they are injected into the live container instead of the definitions:
        // the compiled container is written to disk and must never contain them.
        $container->set(Settings::class, $settings);
        foreach (get_object_vars($settings) as $part) {
            if (is_object($part)) {
                $container->set($part::class, $part);
            }
        }

        return $container;
    }

    /** @return array<string, mixed> */
    private static function processEnvironment(string $basePath): array
    {
        if (is_file($basePath . '/.env')) {
            Dotenv::createImmutable($basePath)->safeLoad();
        }

        // Dotenv fills $_ENV; real variables (Docker, CI) are read with getenv() because variables_order
        // may leave $_ENV empty. getenv() goes last so the real environment wins over the file.
        /** @var array<string, mixed> $environment */
        $environment = array_merge($_ENV, getenv());

        return $environment;
    }
}
