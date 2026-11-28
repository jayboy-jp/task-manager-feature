<?php

declare(strict_types=1);

namespace Tests\Integration\Seed;

use App\Bootstrap\ContainerFactory;
use App\Console\ConsoleApplicationFactory;
use App\Database\Seed\DemoSeeder;
use App\Domain\Role;
use App\Repository\UserRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Support\AuthTestCase;

final class DemoSeederTest extends AuthTestCase
{
    private function seeder(): DemoSeeder
    {
        return $this->container->get(DemoSeeder::class);
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $sql): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute();

        return array_values($statement->fetchAll());
    }

    /** @param array<string, bool> $options */
    private function seedCommand(array $options = []): CommandTester
    {
        $tester = new CommandTester(ConsoleApplicationFactory::create($this->container)->find('seed'));
        $tester->execute($options);

        return $tester;
    }

    public function testItCreatesTheFiveDocumentedAccountsWithTheDocumentedIds(): void
    {
        $result = $this->seeder()->seed();

        self::assertTrue($result->seeded);
        self::assertSame([5, 37, 5], [$result->users, $result->tasks, $result->auditEntries]);
        $users = $this->rows('SELECT u.id, u.email, u.name, r.name AS role, u.is_active FROM users u JOIN roles r ON r.id = u.role_id ORDER BY u.id');
        self::assertSame([
            [1, 'admin@example.com', 'Admin User', 'admin', 1],
            [2, 'user@example.com', 'Demo User', 'user', 1],
            [3, 'jane@example.com', 'Jane Doe', 'user', 1],
            [4, 'sam@example.com', 'Sam Patel', 'user', 1],
            [5, 'taylor@example.com', 'Taylor Quinn', 'user', 0],
        ], array_map(static fn (array $row): array => [(int) $row['id'], $row['email'], $row['name'], $row['role'], (int) $row['is_active']], $users));
    }

    public function testTheDemoPasswordsWorkThroughTheRealLogin(): void
    {
        $this->seeder()->seed();

        $accounts = [
            ['admin@example.com', 'Admin@12345'],
            ['user@example.com', 'User@12345'],
            ['jane@example.com', 'Jane@12345'],
            ['sam@example.com', 'Sam@123456'],
        ];
        foreach ($accounts as [$email, $password]) {
            self::assertSame(200, $this->login($email, $password)->getStatusCode(), $email);
        }
        $this->assertError($this->login('taylor@example.com', 'Taylor@12345'), 403, 'account_disabled');
        $this->assertError($this->login('user@example.com', 'wrong-password-1'), 401, 'invalid_credentials');
        $hash = (string) $this->scalar("SELECT password_hash FROM users WHERE email = 'admin@example.com'");
        self::assertStringStartsWith('$argon2id$', $hash);
        self::assertSame(Role::Admin, $this->container->get(UserRepository::class)->findByEmail('admin@example.com')?->role);
    }

    public function testTheTasksCoverEveryStatusPriorityCategoryAndDueBucket(): void
    {
        $this->seeder()->seed();

        self::assertCount(3, $this->column('SELECT DISTINCT status FROM tasks'));
        self::assertCount(4, $this->column('SELECT DISTINCT priority FROM tasks'));
        self::assertCount(7, $this->column('SELECT DISTINCT category FROM tasks'));
        $today = '2026-11-27';
        self::assertSame(5, (int) $this->scalar("SELECT COUNT(*) FROM tasks WHERE status <> 'done' AND due_date < '{$today}'"), 'overdue and open');
        self::assertGreaterThan(0, (int) $this->scalar("SELECT COUNT(*) FROM tasks WHERE due_date = '{$today}'"), 'due today');
        $thisWeek = (int) $this->scalar("SELECT COUNT(*) FROM tasks WHERE status <> 'done' AND due_date BETWEEN '{$today}' AND '2026-12-04'");
        self::assertGreaterThan(0, $thisWeek, 'this week');
        self::assertGreaterThan(0, (int) $this->scalar("SELECT COUNT(*) FROM tasks WHERE due_date > '2026-12-04'"), 'later');
        self::assertGreaterThan(0, (int) $this->scalar('SELECT COUNT(*) FROM tasks WHERE due_date IS NULL'), 'no due date');
        self::assertGreaterThanOrEqual(8, (int) $this->scalar('SELECT COUNT(DISTINCT DATE(completed_at)) FROM tasks WHERE completed_at IS NOT NULL'));
    }

    public function testDatesAreRelativeToTheDayTheSeedRuns(): void
    {
        $this->clock->set('2027-03-10 15:20:00');

        $this->seeder()->seed();

        self::assertSame('2027-03-08', $this->scalar("SELECT due_date FROM tasks WHERE title = 'Rotate production API keys'"));
        self::assertSame('2027-03-10', $this->scalar("SELECT due_date FROM tasks WHERE title = 'Pay electricity bill'"));
        self::assertSame('2027-03-13', $this->scalar("SELECT due_date FROM tasks WHERE title = 'Review Q4 infrastructure budget'"));
        self::assertNull($this->scalar("SELECT due_date FROM tasks WHERE title = 'Book offsite venue'"));
    }

    public function testCompletionTimestampsAreConsistentAndNothingLiesInTheFuture(): void
    {
        // Early in the morning "today at 18:00" would be in the future: it must be clamped.
        $this->clock->set('2026-11-27 08:15:00');

        $this->seeder()->seed();

        self::assertSame(0, (int) $this->scalar("SELECT COUNT(*) FROM tasks WHERE status = 'done' AND completed_at IS NULL"));
        self::assertSame(0, (int) $this->scalar("SELECT COUNT(*) FROM tasks WHERE status <> 'done' AND completed_at IS NOT NULL"));
        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM tasks WHERE completed_at < created_at'));
        $now = '2026-11-27 08:15:00';
        $futureTasks = "created_at > '{$now}' OR completed_at > '{$now}' OR updated_at > '{$now}'";
        self::assertSame(0, (int) $this->scalar("SELECT COUNT(*) FROM tasks WHERE {$futureTasks}"));
        self::assertSame(0, (int) $this->scalar("SELECT COUNT(*) FROM audit_logs WHERE created_at > '{$now}'"));
        self::assertSame(0, (int) $this->scalar("SELECT COUNT(*) FROM users WHERE created_at > '{$now}' OR last_login_at > '{$now}'"));
    }

    public function testTheAuditEntriesMatchTheData(): void
    {
        $this->seeder()->seed();

        $entries = $this->rows('SELECT action, actor_id, entity_type, entity_id FROM audit_logs ORDER BY created_at');
        self::assertSame(
            ['user.deactivated', 'task.created', 'auth.password_reset', 'task.updated', 'auth.login_lockout'],
            array_column($entries, 'action'),
        );
        self::assertSame(5, (int) $this->scalar("SELECT entity_id FROM audit_logs WHERE action = 'user.deactivated'"));
        self::assertSame(1, (int) $this->scalar("SELECT actor_id FROM audit_logs WHERE action = 'user.deactivated'"));
        self::assertNull($this->scalar("SELECT actor_id FROM audit_logs WHERE action = 'auth.password_reset'"));
        $created = (int) $this->scalar("SELECT entity_id FROM audit_logs WHERE action = 'task.created'");
        self::assertSame('Set up CI pipeline for the mobile app', $this->scalar("SELECT title FROM tasks WHERE id = {$created}"));
        self::assertSame(4, (int) $this->scalar("SELECT user_id FROM tasks WHERE id = {$created}"));
        $updated = (int) $this->scalar("SELECT entity_id FROM audit_logs WHERE action = 'task.updated'");
        self::assertSame('high', $this->scalar("SELECT priority FROM tasks WHERE id = {$updated}"));
        self::assertSame(
            ['email' => 'user@example.com', 'attempts' => 6, 'window_seconds' => 900],
            json_decode((string) $this->scalar("SELECT metadata FROM audit_logs WHERE action = 'auth.login_lockout'"), true),
        );
    }

    public function testRunningItAgainChangesNothing(): void
    {
        $this->seeder()->seed();
        $before = $this->scalar('SELECT MD5(GROUP_CONCAT(id, title, created_at ORDER BY id)) FROM tasks');

        $tester = $this->seedCommand();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Demo data already present', $tester->getDisplay());
        self::assertSame(5, $this->countRows('users'));
        self::assertSame(37, $this->countRows('tasks'));
        self::assertSame($before, $this->scalar('SELECT MD5(GROUP_CONCAT(id, title, created_at ORDER BY id)) FROM tasks'));
    }

    public function testTheCommandReportsWhatItCreated(): void
    {
        $tester = $this->seedCommand();

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Seeded 5 users, 37 tasks and 5 audit entries.', $tester->getDisplay());
    }

    public function testFreshRecreatesTheDemoDataWithTheSameIds(): void
    {
        $this->seeder()->seed();
        $this->signIn($this->container->get(UserRepository::class)->findByEmail('user@example.com') ?? throw new \LogicException(), 'User@12345');
        $this->pdo->exec("UPDATE tasks SET title = 'Edited by somebody' WHERE id = 1");

        $tester = $this->seedCommand(['--fresh' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame([1, 2, 3, 4, 5], array_map('intval', $this->column('SELECT id FROM users ORDER BY id')));
        self::assertSame(37, $this->countRows('tasks'));
        self::assertSame(0, $this->countRows('tasks', "title = 'Edited by somebody'"));
        self::assertSame(1, (int) $this->scalar('SELECT MIN(id) FROM tasks'), 'task ids restart too');
        self::assertSame(5, $this->countRows('audit_logs'), 'old audit entries about the demo data are replaced, not duplicated');
        self::assertSame(0, $this->countRows('refresh_tokens'), 'sessions of the deleted demo users are gone');
    }

    public function testFreshLeavesOtherPeoplesDataAlone(): void
    {
        $this->seeder()->seed();
        $mine = $this->users()->create('keep@example.com');
        $this->pdo->exec("INSERT INTO tasks (user_id, title) VALUES ({$mine->id}, 'My own task')");

        $this->seedCommand(['--fresh' => true]);

        self::assertSame(1, $this->countRows('users', "email = 'keep@example.com'"));
        self::assertSame(1, $this->countRows('tasks', "title = 'My own task'"));
        self::assertSame(6, $this->countRows('users'));
        self::assertSame(38, $this->countRows('tasks'));
    }

    public function testItSeedsAroundExistingNonDemoUsers(): void
    {
        $this->users()->create('keep@example.com');

        $result = $this->seeder()->seed();

        self::assertTrue($result->seeded);
        self::assertSame(6, $this->countRows('users'));
    }

    public function testItRefusesToRunInProduction(): void
    {
        $container = ContainerFactory::create(self::basePath(), array_merge(self::environment(), [
            'APP_ENV' => 'production',
            'JWT_SECRET' => bin2hex(random_bytes(32)),
            'SEED_DEMO_DATA' => 'false',
        ]));
        $tester = new CommandTester(ConsoleApplicationFactory::create($container)->find('seed'));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('Refusing to seed demo data', $tester->getDisplay());
        self::assertSame(0, $this->countRows('users'));
    }
}
