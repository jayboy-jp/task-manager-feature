<?php

declare(strict_types=1);

namespace Tests\Feature\Tasks;

use Tests\Support\ApiTestCase;

/** Owner / other user / admin / anonymous on every task id endpoint, plus the audit trail of admin actions. */
final class TaskAuthorizationTest extends ApiTestCase
{
    /** @return iterable<string, array{string, array<string, mixed>|null}> */
    public static function idEndpoints(): iterable
    {
        yield 'show' => ['GET', null];
        yield 'replace' => ['PUT', ['title' => 'Changed', 'status' => 'todo', 'priority' => 'low']];
        yield 'update' => ['PATCH', ['title' => 'Changed']];
        yield 'delete' => ['DELETE', null];
    }

    /** @param array<string, mixed>|null $body */
    #[\PHPUnit\Framework\Attributes\DataProvider('idEndpoints')]
    public function testAnonymousIs401(string $method, ?array $body): void
    {
        $id = $this->insertTask($this->user());

        $this->assertError($this->api($method, "/api/tasks/$id", null, $body), 401, 'token_missing');
    }

    /** @param array<string, mixed>|null $body */
    #[\PHPUnit\Framework\Attributes\DataProvider('idEndpoints')]
    public function testAnotherUserGets403AndNothingChanges(string $method, ?array $body): void
    {
        $owner = $this->user();
        $id = $this->insertTask($owner, ['title' => 'Private']);

        $this->assertError($this->api($method, "/api/tasks/$id", $this->user(), $body), 403, 'forbidden');

        self::assertSame('Private', $this->scalar("SELECT title FROM tasks WHERE id = $id"));
        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM audit_logs'));
    }

    /** @param array<string, mixed>|null $body */
    #[\PHPUnit\Framework\Attributes\DataProvider('idEndpoints')]
    public function testTheOwnerSucceeds(string $method, ?array $body): void
    {
        $owner = $this->user();
        $id = $this->insertTask($owner);

        $response = $this->api($method, "/api/tasks/$id", $owner, $body);

        self::assertContains($response->getStatusCode(), [200, 204]);
    }

    /** @param array<string, mixed>|null $body */
    #[\PHPUnit\Framework\Attributes\DataProvider('idEndpoints')]
    public function testAnAdminSucceedsOnSomeoneElsesTask(string $method, ?array $body): void
    {
        $id = $this->insertTask($this->user());

        $response = $this->api($method, "/api/tasks/$id", $this->admin(), $body);

        self::assertContains($response->getStatusCode(), [200, 204]);
    }

    public function testAMissingTaskIs404EvenForAnAdmin(): void
    {
        $this->assertError($this->api('PATCH', '/api/tasks/424242', $this->admin(), ['title' => 'x']), 404, 'not_found');
    }

    public function testAnAdminEditIsAuditedWithOnlyTheChangedFields(): void
    {
        $admin = $this->admin();
        $id = $this->insertTask($this->user(), ['title' => 'Before', 'priority' => 'low']);

        $this->api('PATCH', "/api/tasks/$id", $admin, ['title' => 'After', 'priority' => 'low']);

        $audit = $this->row('SELECT * FROM audit_logs');
        self::assertIsArray($audit);
        self::assertSame('task.updated', $audit['action']);
        self::assertSame('task', $audit['entity_type']);
        self::assertSame((string) $id, (string) $audit['entity_id']);
        self::assertSame((string) $admin->id, (string) $audit['actor_id']);
        self::assertSame(['title' => 'Before'], json_decode((string) $audit['before_data'], true));
        self::assertSame(['title' => 'After'], json_decode((string) $audit['after_data'], true));
        self::assertNotSame('', (string) $audit['request_id']);
    }

    public function testAnAdminEditThatChangesNothingWritesNoAuditRow(): void
    {
        $id = $this->insertTask($this->user(), ['title' => 'Same']);

        $this->api('PATCH', "/api/tasks/$id", $this->admin(), ['title' => 'Same']);

        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM audit_logs'));
    }

    public function testAnAdminDeletionKeepsAFullSnapshotInTheAuditLog(): void
    {
        $owner = $this->user();
        $id = $this->insertTask($owner, ['title' => 'Doomed', 'category' => 'work']);

        $this->api('DELETE', "/api/tasks/$id", $this->admin());

        $audit = $this->row('SELECT * FROM audit_logs');
        self::assertIsArray($audit);
        self::assertSame('task.deleted', $audit['action']);
        $before = json_decode((string) $audit['before_data'], true);
        self::assertSame('Doomed', $before['title']);
        self::assertSame('work', $before['category']);
        self::assertSame($owner->id, $before['user_id']);
        self::assertNull($audit['after_data']);
    }

    public function testAnAdminActingOnTheirOwnTaskIsNotAudited(): void
    {
        $admin = $this->admin();
        $id = $this->insertTask($admin);

        $this->api('PATCH', "/api/tasks/$id", $admin, ['title' => 'Mine']);
        $this->api('DELETE', "/api/tasks/$id", $admin);

        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM audit_logs'));
    }

    public function testAUsersOwnActionsAreNotAudited(): void
    {
        $user = $this->user();
        $id = $this->insertTask($user);

        $this->api('PATCH', "/api/tasks/$id", $user, ['title' => 'Mine']);
        $this->api('DELETE', "/api/tasks/$id", $user);

        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM audit_logs'));
    }

    public function testOnlyAnAdminCanReassignATask(): void
    {
        $owner = $this->user();
        $newOwner = $this->user();
        $id = $this->insertTask($owner);

        $this->assertError($this->api('PATCH', "/api/tasks/$id", $owner, ['user_id' => $newOwner->id]), 403, 'forbidden');

        $admin = $this->admin();
        $task = $this->data($this->api('PATCH', "/api/tasks/$id", $admin, ['user_id' => $newOwner->id]));
        self::assertSame($newOwner->id, $task['user_id']);
        self::assertSame($newOwner->id, $task['owner']['id']);

        $audit = $this->row('SELECT * FROM audit_logs');
        self::assertIsArray($audit);
        self::assertSame('task.updated', $audit['action']);
        self::assertSame(['user_id' => $owner->id], json_decode((string) $audit['before_data'], true));
        self::assertSame(['user_id' => $newOwner->id], json_decode((string) $audit['after_data'], true));
    }

    public function testReassigningToAnUnknownUserIs422(): void
    {
        $id = $this->insertTask($this->user());

        $this->assertError($this->api('PATCH', "/api/tasks/$id", $this->admin(), ['user_id' => 424242]), 422, 'validation_failed', ['user_id']);
    }

    public function testAnAdminCanStillEditTheTasksOfADeactivatedUser(): void
    {
        $gone = $this->users()->create(active: false);
        $id = $this->insertTask($gone);

        $response = $this->api('PATCH', "/api/tasks/$id", $this->admin(), ['status' => 'done']);

        self::assertSame(200, $response->getStatusCode());
    }

    public function testADeactivatedUsersTokenIsRejected(): void
    {
        $user = $this->users()->create(active: false);

        $this->assertError($this->api('GET', '/api/tasks', $user), 401, 'token_invalid');
    }
}
