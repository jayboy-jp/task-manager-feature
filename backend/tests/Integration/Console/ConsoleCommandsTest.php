<?php

declare(strict_types=1);

namespace Tests\Integration\Console;

use App\Bootstrap\ContainerFactory;
use App\Console\ConsoleApplicationFactory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Support\IntegrationTestCase;

final class ConsoleCommandsTest extends IntegrationTestCase
{
    /** @param array<string, string> $overrides */
    private function command(string $name, array $overrides = []): CommandTester
    {
        $container = ContainerFactory::create(self::basePath(), array_merge(self::environment(), $overrides));

        return new CommandTester(ConsoleApplicationFactory::create($container)->find($name));
    }

    public function testEveryFoundationCommandIsDiscovered(): void
    {
        $container = ContainerFactory::create(self::basePath(), self::environment());

        $names = array_keys(ConsoleApplicationFactory::create($container)->all());

        foreach (['migrate', 'migrate:status', 'db:wait'] as $name) {
            self::assertContains($name, $names);
        }
    }

    public function testMigrateIsIdempotent(): void
    {
        $tester = $this->command('migrate');

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('Nothing to migrate.', $tester->getDisplay());
    }

    public function testMigrateStatusListsEveryShippedMigration(): void
    {
        $tester = $this->command('migrate:status');

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertMatchesRegularExpression('/applied\s+0001_create_roles_and_users/', $tester->getDisplay());
        self::assertMatchesRegularExpression('/applied\s+0005_create_rate_limits/', $tester->getDisplay());
        self::assertStringNotContainsString('pending', $tester->getDisplay());
    }

    public function testDbWaitSucceedsWhenTheDatabaseIsUp(): void
    {
        $tester = $this->command('db:wait');

        self::assertSame(Command::SUCCESS, $tester->execute(['--timeout' => '5']));
        self::assertStringContainsString('Database is ready.', $tester->getDisplay());
    }

    public function testDbWaitFailsAfterTheTimeoutWhenTheDatabaseIsDown(): void
    {
        $tester = $this->command('db:wait', ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1']);

        self::assertSame(Command::FAILURE, $tester->execute(['--timeout' => '1']));
        self::assertStringContainsString('not reachable', $tester->getDisplay());
    }

    public function testDbWaitRejectsANonsenseTimeout(): void
    {
        self::assertSame(Command::INVALID, $this->command('db:wait')->execute(['--timeout' => 'soon']));
    }
}
