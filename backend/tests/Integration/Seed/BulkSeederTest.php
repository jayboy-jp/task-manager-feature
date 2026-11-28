<?php

declare(strict_types=1);

namespace Tests\Integration\Seed;

use App\Console\ConsoleApplicationFactory;
use App\Database\Seed\BulkSeeder;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Support\IntegrationTestCase;

final class BulkSeederTest extends IntegrationTestCase
{
    private function seeder(): BulkSeeder
    {
        return $this->container->get(BulkSeeder::class);
    }

    private function number(string $sql): int
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute();

        return (int) $statement->fetchColumn();
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $sql): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute();

        return array_values($statement->fetchAll());
    }

    public function testItCreatesTheRequestedVolumesAcrossSeveralBatches(): void
    {
        $result = $this->seeder()->seed(60, 500, 40, 100);

        self::assertSame([63, 500, 40], [$result->users, $result->tasks, $result->auditEntries]);
        self::assertSame(63, $this->number('SELECT COUNT(*) FROM users'));
        self::assertSame(500, $this->number('SELECT COUNT(*) FROM tasks'));
        self::assertSame(40, $this->number('SELECT COUNT(*) FROM audit_logs'));
        self::assertSame(3, $this->number('SELECT COUNT(*) FROM users WHERE role_id = 1'));
        self::assertSame(1, $this->number('SELECT COUNT(*) FROM users WHERE is_active = 0 AND email = \'bulk0050@example.test\''));
        self::assertGreaterThan(0, $result->heaviestUserId);
    }

    public function testTasksAreConsistentWithTheTableConstraintsAndRealisticallySpread(): void
    {
        $this->seeder()->seed(60, 2000, 0, 500);

        self::assertSame(0, $this->number("SELECT COUNT(*) FROM tasks WHERE (status = 'done') <> (completed_at IS NOT NULL)"));
        self::assertSame(0, $this->number('SELECT COUNT(*) FROM tasks WHERE completed_at < created_at OR completed_at > UTC_TIMESTAMP()'));
        self::assertSame(3, $this->number('SELECT COUNT(DISTINCT status) FROM tasks'));
        self::assertSame(4, $this->number('SELECT COUNT(DISTINCT priority) FROM tasks'));
        self::assertGreaterThan(0, $this->number('SELECT COUNT(*) FROM tasks WHERE due_date IS NULL'));
        self::assertGreaterThan(0, $this->number("SELECT COUNT(*) FROM tasks WHERE status <> 'done' AND due_date < UTC_DATE()"));
        self::assertGreaterThan(0, $this->number("SELECT COUNT(*) FROM tasks WHERE status <> 'done' AND due_date >= UTC_DATE()"));
        // Skewed owners: the busiest user owns far more than the average of 2000 / 60 tasks.
        $busiest = $this->number('SELECT COUNT(*) FROM tasks GROUP BY user_id ORDER BY COUNT(*) DESC LIMIT 1');
        self::assertGreaterThan(3 * 2000 / 60, $busiest);
    }

    public function testItIsDeterministic(): void
    {
        $sql = 'SELECT u.email, t.title, t.status, t.priority, t.category FROM tasks t JOIN users u ON u.id = t.user_id ORDER BY t.id';

        $this->seeder()->seed(20, 300, 0, 100);
        $first = $this->rows($sql);
        $this->pdo->exec('DELETE FROM users');
        $this->seeder()->seed(20, 300, 0, 100);

        self::assertSame($first, $this->rows($sql));
    }

    public function testItRefusesToRunTwice(): void
    {
        $this->seeder()->seed(5, 10, 0, 10);

        $this->expectException(RuntimeException::class);
        $this->seeder()->seed(5, 10, 0, 10);
    }

    public function testItRejectsNonsenseCounts(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->seeder()->seed(0, 10, 0, 10);
    }

    public function testTheCommandReportsWhatItCreatedAndRefusesInProduction(): void
    {
        $tester = new CommandTester(ConsoleApplicationFactory::create($this->container)->find('seed:bulk'));
        $status = $tester->execute(['--users' => '10', '--tasks' => '50', '--audit-logs' => '5', '--batch' => '20']);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('Created 13 users, 50 tasks and 5 audit entries.', $tester->getDisplay());
        self::assertSame(Command::FAILURE, $tester->execute(['--users' => 'abc']));
    }
}
