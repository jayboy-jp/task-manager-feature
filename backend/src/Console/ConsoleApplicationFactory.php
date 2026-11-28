<?php

declare(strict_types=1);

namespace App\Console;

use Psr\Container\ContainerInterface;
use ReflectionClass;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\CommandLoader\ContainerCommandLoader;

/**
 * Builds bin/console. Commands are found by scanning this directory for `*Command.php` files with
 * #[AsCommand] and loaded lazily from the container, so `migrate` still works while a command it never runs
 * has dependencies that cannot be built yet.
 */
final class ConsoleApplicationFactory
{
    public static function create(ContainerInterface $container): Application
    {
        $directory = $container->get('console.command_dir');
        assert(is_string($directory));

        $commands = [];
        foreach (glob($directory . '/*Command.php') ?: [] as $file) {
            /** @var class-string $class */
            $class = __NAMESPACE__ . '\\' . basename($file, '.php');
            $attributes = (new ReflectionClass($class))->getAttributes(AsCommand::class);
            if ($attributes === []) {
                continue;
            }
            $commands[$attributes[0]->newInstance()->name] = $class;
        }

        $application = new Application('Task Manager');
        $application->setCommandLoader(new ContainerCommandLoader($container, $commands));

        return $application;
    }
}
