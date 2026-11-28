<?php

declare(strict_types=1);

namespace Tests\Unit\Policy;

use App\Domain\Role;
use App\Domain\Task;
use App\Domain\TaskPriority;
use App\Domain\TaskStatus;
use App\Domain\User;
use App\Exception\ForbiddenException;
use App\Policy\TaskPolicy;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TaskPolicyTest extends TestCase
{
    private function user(int $id, Role $role = Role::User): User
    {
        $now = new DateTimeImmutable('2026-11-27 10:00:00');

        return new User($id, 'Name', "u$id@example.test", 'hash', $role, true, null, null, $now, $now);
    }

    private function task(int $ownerId): Task
    {
        $now = new DateTimeImmutable('2026-11-27 10:00:00');

        return new Task(1, $ownerId, 'T', null, TaskStatus::Todo, TaskPriority::Medium, null, null, null, $now, $now, 'Owner', 'o@example.test');
    }

    public function testOwnersAndAdministratorsMayAccessATask(): void
    {
        $policy = new TaskPolicy();

        self::assertTrue($policy->canAccess($this->user(1), $this->task(1)));
        self::assertTrue($policy->canAccess($this->user(9, Role::Admin), $this->task(1)));
        self::assertFalse($policy->canAccess($this->user(2), $this->task(1)));
    }

    public function testAuthorizeAccessThrowsForbiddenForAStranger(): void
    {
        $this->expectException(ForbiddenException::class);

        (new TaskPolicy())->authorizeAccess($this->user(2), $this->task(1));
    }

    public function testOnlyAdministratorsMayAssignToSomeoneElse(): void
    {
        $policy = new TaskPolicy();

        $policy->authorizeAssignment($this->user(1), 1);
        $policy->authorizeAssignment($this->user(9, Role::Admin), 1);
        $this->expectException(ForbiddenException::class);
        $policy->authorizeAssignment($this->user(1), 2);
    }

    /** @return iterable<string, array{Role, ?string, ?int, int|null|string}> */
    public static function visibility(): iterable
    {
        yield 'user, no params' => [Role::User, null, null, 5];
        yield 'user, scope=mine' => [Role::User, 'mine', null, 5];
        yield 'user, scope=all' => [Role::User, 'all', null, 'forbidden'];
        yield 'user, owner_id' => [Role::User, null, 8, 'forbidden'];
        yield 'user, own id as owner_id' => [Role::User, null, 5, 'forbidden'];
        yield 'admin, no params' => [Role::Admin, null, null, 5];
        yield 'admin, scope=mine' => [Role::Admin, 'mine', null, 5];
        yield 'admin, scope=all' => [Role::Admin, 'all', null, null];
        yield 'admin, owner_id' => [Role::Admin, null, 8, 8];
        yield 'admin, scope=all and owner_id' => [Role::Admin, 'all', 8, 8];
    }

    #[DataProvider('visibility')]
    public function testVisibleOwnerId(Role $role, ?string $scope, ?int $ownerId, int|string|null $expected): void
    {
        $policy = new TaskPolicy();
        $actor = $this->user(5, $role);

        if ($expected === 'forbidden') {
            $this->expectException(ForbiddenException::class);
        }

        self::assertSame($expected, $policy->visibleOwnerId($actor, $scope, $ownerId));
    }

    public function testOnlyAnAdminActingOnSomeoneElsesTaskIsAuditable(): void
    {
        $policy = new TaskPolicy();

        self::assertTrue($policy->isAuditable($this->user(9, Role::Admin), 1));
        self::assertFalse($policy->isAuditable($this->user(9, Role::Admin), 9));
        self::assertFalse($policy->isAuditable($this->user(1), 1));
        self::assertFalse($policy->isAuditable($this->user(1), 2));
    }
}
