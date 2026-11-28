<?php

declare(strict_types=1);

namespace App\Database\Seed;

use App\Database\Transactor;
use App\Domain\AuditAction;
use App\Security\PasswordHasher;
use App\Support\Time;
use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use PDO;
use Psr\Clock\ClockInterface;

/**
 * Writes the demo accounts, tasks and a few audit entries (docs/architecture.md section 9.1).
 *
 * It uses plain SQL with explicit timestamps instead of the repositories because the data has to look as if
 * it had been created over the last weeks. Passwords go through the real PasswordHasher, never through SQL.
 * Everything is inserted in one transaction, so a failure leaves no half-seeded database behind.
 */
final class DemoSeeder
{
    private const ACCOUNT_AGE_DAYS = 30;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Transactor $transactor,
        private readonly PasswordHasher $hasher,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @param bool $fresh delete the demo accounts (and with them their tasks) first and recreate everything */
    public function seed(bool $fresh = false): SeedResult
    {
        if ($fresh) {
            $this->deleteDemoData();
        } elseif ($this->demoUserIds() !== []) {
            return new SeedResult(false);
        }

        // Whole seconds in UTC, like every timestamp the application stores.
        $now = (new DateTimeImmutable('@' . $this->clock->now()->getTimestamp()))->setTimezone(new DateTimeZone('UTC'));

        return $this->transactor->run(fn (): SeedResult => $this->insertAll($now));
    }

    private function insertAll(DateTimeImmutable $now): SeedResult
    {
        $userIds = $this->insertUsers($now);
        $taskIds = $this->insertTasks($userIds, $now);
        $audit = $this->insertAuditEntries($userIds, $taskIds, $now);

        return new SeedResult(true, count($userIds), count($taskIds), $audit);
    }

    /** @return list<int> user ids in the order of DemoData::users() */
    private function insertUsers(DateTimeImmutable $now): array
    {
        $insert = $this->pdo->prepare(
            'INSERT INTO users (role_id, name, email, password_hash, is_active, last_login_at, created_at, updated_at)
             VALUES (:role_id, :name, :email, :password_hash, :is_active, :last_login_at, :created_at, :updated_at)'
        );
        $ids = [];
        foreach (DemoData::users() as $user) {
            $created = $this->daysAgo($now, self::ACCOUNT_AGE_DAYS, 9, 0, $now);
            $insert->execute([
                'role_id' => $user->role->id(),
                'name' => $user->name,
                'email' => $user->email,
                'password_hash' => $this->hasher->hash($user->password),
                'is_active' => (int) $user->active,
                'last_login_at' => $user->lastLoginDaysAgo === null ? null : Time::toDb($this->daysAgo($now, $user->lastLoginDaysAgo, 9, 10, $now)),
                'created_at' => Time::toDb($created),
                'updated_at' => Time::toDb($created),
            ]);
            $ids[] = (int) $this->pdo->lastInsertId();
        }

        return $ids;
    }

    /**
     * @param list<int> $userIds
     * @return array<string, int> task id by title
     */
    private function insertTasks(array $userIds, DateTimeImmutable $now): array
    {
        $insert = $this->pdo->prepare(
            'INSERT INTO tasks (user_id, title, description, status, priority, category, due_date, completed_at, created_at, updated_at)
             VALUES (:user_id, :title, :description, :status, :priority, :category, :due_date, :completed_at, :created_at, :updated_at)'
        );
        $today = $now->setTime(0, 0);
        $ids = [];
        foreach (DemoData::tasks() as $index => $task) {
            // Times of day are spread over 08:00-18:00 so the lists do not show one timestamp ten times,
            // and clamped to "now" so nothing lies in the future whenever the seed runs.
            $created = $this->daysAgo($now, $task->created, 8 + ($index * 5) % 11, ($index * 17) % 60, $now);
            $completed = null;
            if ($task->done !== null) {
                $completed = max($created, $this->daysAgo($now, $task->done, 8 + ($index * 3 + 4) % 11, ($index * 29 + 7) % 60, $now));
            }
            $insert->execute([
                'user_id' => $userIds[$task->owner - 1],
                'title' => $task->title,
                'description' => $task->description,
                'status' => $task->status->value,
                'priority' => $task->priority->value,
                'category' => $task->category->value,
                'due_date' => $task->due === null ? null : $today->modify(sprintf('%+d days', $task->due))->format('Y-m-d'),
                'completed_at' => $completed === null ? null : Time::toDb($completed),
                'created_at' => Time::toDb($created),
                'updated_at' => Time::toDb($completed ?? $created),
            ]);
            $ids[$task->title] = (int) $this->pdo->lastInsertId();
        }

        return $ids;
    }

    /**
     * Illustrative entries that match the data above (none claims a change the data does not reflect), so
     * the admin audit screen has something to show on first start.
     *
     * @param list<int> $userIds
     * @param array<string, int> $taskIds
     */
    private function insertAuditEntries(array $userIds, array $taskIds, DateTimeImmutable $now): int
    {
        [$admin, $demoUser, , $sam, $taylor] = $userIds;
        $ciTask = $this->task('Set up CI pipeline for the mobile app');
        $paymentTask = $this->task('Write unit tests for the payment module');

        $entries = [
            [9, $admin, AuditAction::UserDeactivated, 'user', $taylor, ['is_active' => true], ['is_active' => false], null],
            [6, $admin, AuditAction::TaskCreated, 'task', $taskIds[$ciTask->title], null, [
                'title' => $ciTask->title,
                'user_id' => $sam,
                'status' => $ciTask->status->value,
                'priority' => $ciTask->priority->value,
                'category' => $ciTask->category->value,
            ], null],
            [3, $admin, AuditAction::TaskUpdated, 'task', $taskIds[$paymentTask->title], ['priority' => 'medium'], ['priority' => 'high'], null],
            [5, null, AuditAction::PasswordReset, 'user', $demoUser, null, null, null],
            [1, null, AuditAction::LoginLockout, 'auth', $demoUser, null, null, ['email' => 'user@example.com', 'attempts' => 6, 'window_seconds' => 900]],
        ];

        $insert = $this->pdo->prepare(
            'INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, before_data, after_data, metadata, created_at)
             VALUES (:actor_id, :action, :entity_type, :entity_id, :before_data, :after_data, :metadata, :created_at)'
        );
        foreach ($entries as $index => [$daysAgo, $actorId, $action, $entityType, $entityId, $before, $after, $metadata]) {
            $insert->execute([
                'actor_id' => $actorId,
                'action' => $action->value,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'before_data' => $this->json($before),
                'after_data' => $this->json($after),
                'metadata' => $this->json($metadata),
                'created_at' => Time::toDb($this->daysAgo($now, $daysAgo, 10 + $index, 15 + $index * 7, $now)),
            ]);
        }

        return count($entries);
    }

    /**
     * Removes the demo accounts, their tasks and the audit entries about them. When that empties the user
     * table the id counters restart, so the ids documented in README are the ones the new rows get again.
     */
    private function deleteDemoData(): void
    {
        $userIds = $this->demoUserIds();
        if ($userIds === []) {
            return;
        }

        $this->transactor->run(function () use ($userIds): void {
            $users = $this->placeholders(count($userIds));
            $tasks = $this->pdo->prepare('SELECT id FROM tasks WHERE user_id IN (' . $users . ')');
            $tasks->execute($userIds);
            $taskIds = array_map('intval', $tasks->fetchAll(PDO::FETCH_COLUMN));

            $audit = 'DELETE FROM audit_logs WHERE actor_id IN (' . $users . ') OR (entity_type IN (\'user\', \'auth\') AND entity_id IN (' . $users . '))';
            $params = [...$userIds, ...$userIds];
            if ($taskIds !== []) {
                $audit .= ' OR (entity_type = \'task\' AND entity_id IN (' . $this->placeholders(count($taskIds)) . '))';
                $params = [...$params, ...$taskIds];
            }
            $this->pdo->prepare($audit)->execute($params);

            // Tasks and refresh tokens follow through ON DELETE CASCADE.
            $this->pdo->prepare('DELETE FROM users WHERE id IN (' . $users . ')')->execute($userIds);
        });

        // DDL commits implicitly, so it runs outside the transaction above.
        $remaining = $this->pdo->prepare('SELECT COUNT(*) FROM users');
        $remaining->execute();
        if ((int) $remaining->fetchColumn() === 0) {
            $this->pdo->exec('ALTER TABLE users AUTO_INCREMENT = 1');
            $this->pdo->exec('ALTER TABLE tasks AUTO_INCREMENT = 1');
        }
    }

    /** @return list<int> */
    private function demoUserIds(): array
    {
        $emails = array_map(static fn (DemoUser $user): string => $user->email, DemoData::users());
        $statement = $this->pdo->prepare('SELECT id FROM users WHERE email IN (' . $this->placeholders(count($emails)) . ')');
        $statement->execute($emails);

        return array_values(array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    private function task(string $title): DemoTask
    {
        foreach (DemoData::tasks() as $task) {
            if ($task->title === $title) {
                return $task;
            }
        }

        throw new \LogicException(sprintf('Demo task "%s" does not exist.', $title));
    }

    /** The instant `$days` days before today at hh:mm UTC, never later than `$ceiling`. */
    private function daysAgo(DateTimeImmutable $now, int $days, int $hour, int $minute, DateTimeImmutable $ceiling): DateTimeImmutable
    {
        $at = $now->setTime($hour, $minute)->modify(sprintf('-%d days', $days));

        return min($at, $ceiling);
    }

    private function placeholders(int $count): string
    {
        return implode(', ', array_fill(0, $count, '?'));
    }

    /** @param array<string, mixed>|null $value */
    private function json(?array $value): ?string
    {
        try {
            return $value === null ? null : json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $e) {
            throw new \LogicException('Demo audit data is not encodable.', 0, $e);
        }
    }
}
