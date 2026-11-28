<?php

declare(strict_types=1);

namespace Tests\Feature\Tasks;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApiTestCase;

/** POST/GET/PUT/PATCH/DELETE /api/tasks: status codes, headers, response shape, validation and mass assignment. */
final class TaskCrudTest extends ApiTestCase
{
    public function testCreateReturns201WithLocationAndTheTaskShape(): void
    {
        $user = $this->user('Jane Doe');

        $response = $this->api('POST', '/api/tasks', $user, [
            'title' => '  Book dentist  ',
            'description' => 'Ask for a morning slot.',
            'priority' => 'low',
            'category' => 'health',
            'due_date' => '2026-12-05',
        ]);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        $task = $this->data($response);
        self::assertSame('/api/tasks/' . $task['id'], $response->getHeaderLine('Location'));
        self::assertSame([
            'id' => $task['id'],
            'title' => 'Book dentist',
            'description' => 'Ask for a morning slot.',
            'status' => 'todo',
            'priority' => 'low',
            'category' => 'health',
            'due_date' => '2026-12-05',
            'is_overdue' => false,
            'completed_at' => null,
            'created_at' => $task['created_at'],
            'updated_at' => $task['updated_at'],
            'user_id' => $user->id,
            'owner' => ['id' => $user->id, 'name' => 'Jane Doe'],
        ], $task);
        // Timestamps come from the database clock (column defaults) in the API's ISO format.
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', (string) $task['created_at']);
    }

    public function testCreateAppliesDefaultsWhenOnlyTheTitleIsGiven(): void
    {
        $task = $this->data($this->api('POST', '/api/tasks', $this->user(), ['title' => 'Minimal']));

        self::assertSame('todo', $task['status']);
        self::assertSame('medium', $task['priority']);
        self::assertNull($task['description']);
        self::assertNull($task['category']);
        self::assertNull($task['due_date']);
    }

    public function testCreateWithStatusDoneStampsCompletedAt(): void
    {
        $task = $this->data($this->api('POST', '/api/tasks', $this->user(), ['title' => 'Already done', 'status' => 'done']));

        self::assertSame('done', $task['status']);
        self::assertSame('2026-11-27T10:00:00Z', $task['completed_at']);
    }

    public function testCreateIgnoresUnknownFieldsAndNeverTakesCompletedAtOrIdFromTheClient(): void
    {
        $user = $this->user();

        $response = $this->api('POST', '/api/tasks', $user, [
            'title' => 'Mass assignment',
            'id' => 999,
            'completed_at' => '2020-01-01T00:00:00Z',
            'created_at' => '2020-01-01T00:00:00Z',
            'is_overdue' => true,
            'owner' => ['id' => 1],
            'role' => 'admin',
        ]);

        self::assertSame(201, $response->getStatusCode());
        $task = $this->data($response);
        self::assertNotSame(999, $task['id']);
        self::assertNull($task['completed_at']);
        self::assertNotSame('2020-01-01T00:00:00Z', $task['created_at']);
        self::assertSame($user->id, $task['user_id']);
    }

    public function testANonAdminCannotCreateATaskForSomeoneElse(): void
    {
        $other = $this->user();

        $response = $this->api('POST', '/api/tasks', $this->user(), ['title' => 'Nope', 'user_id' => $other->id]);

        $this->assertError($response, 403, 'forbidden');
        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM tasks'));
    }

    public function testANonAdminMayNameThemselvesAsTheOwner(): void
    {
        $user = $this->user();

        $response = $this->api('POST', '/api/tasks', $user, ['title' => 'Mine', 'user_id' => $user->id]);

        self::assertSame(201, $response->getStatusCode());
    }

    public function testAnAdminCanCreateATaskForAnotherUserAndItIsAudited(): void
    {
        $admin = $this->admin();
        $owner = $this->user('Owner');

        $response = $this->api('POST', '/api/tasks', $admin, ['title' => 'Assigned', 'user_id' => $owner->id]);

        self::assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        $task = $this->data($response);
        self::assertSame($owner->id, $task['user_id']);
        self::assertSame(['id' => $owner->id, 'name' => 'Owner', 'email' => $owner->email], $task['owner']);

        $audit = $this->row('SELECT * FROM audit_logs');
        self::assertIsArray($audit);
        self::assertSame('task.created', $audit['action']);
        self::assertSame((string) $admin->id, (string) $audit['actor_id']);
        self::assertSame((string) $task['id'], (string) $audit['entity_id']);
        self::assertNull($audit['before_data']);
        self::assertIsString($audit['after_data']);
        self::assertSame('Assigned', json_decode($audit['after_data'], true, 512, JSON_THROW_ON_ERROR)['title']);
    }

    public function testAnAdminCreatingATaskForThemselvesIsNotAudited(): void
    {
        $this->api('POST', '/api/tasks', $this->admin(), ['title' => 'Own task']);

        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM audit_logs'));
    }

    public function testCreatingForAnUnknownUserIs422OnUserId(): void
    {
        $response = $this->api('POST', '/api/tasks', $this->admin(), ['title' => 'Ghost', 'user_id' => 424242]);

        $this->assertError($response, 422, 'validation_failed', ['user_id']);
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> */
    public static function invalidCreateBodies(): iterable
    {
        yield 'missing title' => [[], ['title']];
        yield 'blank title' => [['title' => '   '], ['title']];
        yield 'title too long' => [['title' => str_repeat('a', 201)], ['title']];
        yield 'title not a string' => [['title' => 12], ['title']];
        yield 'description too long' => [['title' => 't', 'description' => str_repeat('a', 5001)], ['description']];
        yield 'bad status' => [['title' => 't', 'status' => 'finished'], ['status']];
        yield 'bad priority' => [['title' => 't', 'priority' => 'critical'], ['priority']];
        yield 'bad category' => [['title' => 't', 'category' => 'fun'], ['category']];
        yield 'bad due date' => [['title' => 't', 'due_date' => '2026-02-31'], ['due_date']];
        yield 'due date with time' => [['title' => 't', 'due_date' => '2026-12-01T10:00:00Z'], ['due_date']];
        yield 'user id not positive' => [['title' => 't', 'user_id' => 0], ['user_id']];
        yield 'several problems at once' => [['title' => '', 'status' => 'x', 'priority' => 'y'], ['title', 'status', 'priority']];
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string> $fields
     */
    #[DataProvider('invalidCreateBodies')]
    public function testCreateValidation(array $body, array $fields): void
    {
        $this->assertError($this->api('POST', '/api/tasks', $this->user(), $body), 422, 'validation_failed', $fields);
    }

    public function testShowReturnsTheTaskAndOwnerEmailOnlyForAdmins(): void
    {
        $owner = $this->user('Owner');
        $id = $this->insertTask($owner, ['title' => 'Visible']);

        $asOwner = $this->data($this->api('GET', "/api/tasks/$id", $owner));
        $asAdmin = $this->data($this->api('GET', "/api/tasks/$id", $this->admin()));

        self::assertSame(['id' => $owner->id, 'name' => 'Owner'], $asOwner['owner']);
        self::assertSame(['id' => $owner->id, 'name' => 'Owner', 'email' => $owner->email], $asAdmin['owner']);
    }

    public function testShowOfAMissingTaskIs404(): void
    {
        $this->assertError($this->api('GET', '/api/tasks/424242', $this->user()), 404, 'not_found');
    }

    public function testAnIdThatIsNotANumberIsNotARoute(): void
    {
        $this->assertError($this->api('GET', '/api/tasks/abc', $this->user()), 404, 'not_found');
    }

    public function testPutReplacesEveryEditableFieldAndClearsTheOmittedOnes(): void
    {
        $user = $this->user();
        $id = $this->insertTask($user, [
            'title' => 'Old', 'description' => 'Old text', 'category' => 'work', 'due_date' => '2026-12-01', 'priority' => 'low',
        ]);

        $response = $this->api('PUT', "/api/tasks/$id", $user, ['title' => 'New', 'status' => 'in-progress', 'priority' => 'urgent']);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $task = $this->data($response);
        self::assertSame('New', $task['title']);
        self::assertSame('in-progress', $task['status']);
        self::assertSame('urgent', $task['priority']);
        self::assertNull($task['description']);
        self::assertNull($task['category']);
        self::assertNull($task['due_date']);
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> */
    public static function invalidPutBodies(): iterable
    {
        yield 'missing everything' => [[], ['title', 'status', 'priority']];
        yield 'missing status and priority' => [['title' => 't'], ['status', 'priority']];
        yield 'bad enum' => [['title' => 't', 'status' => 'nope', 'priority' => 'low'], ['status']];
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string> $fields
     */
    #[DataProvider('invalidPutBodies')]
    public function testPutValidation(array $body, array $fields): void
    {
        $user = $this->user();
        $id = $this->insertTask($user);

        $this->assertError($this->api('PUT', "/api/tasks/$id", $user, $body), 422, 'validation_failed', $fields);
    }

    public function testPatchChangesOnlyThePresentFields(): void
    {
        $user = $this->user();
        $id = $this->insertTask($user, ['title' => 'Keep', 'description' => 'Keep me', 'category' => 'work', 'priority' => 'high']);

        $task = $this->data($this->api('PATCH', "/api/tasks/$id", $user, ['status' => 'in-progress']));

        self::assertSame('Keep', $task['title']);
        self::assertSame('Keep me', $task['description']);
        self::assertSame('work', $task['category']);
        self::assertSame('high', $task['priority']);
        self::assertSame('in-progress', $task['status']);
    }

    public function testPatchCanSetNullableFieldsToNull(): void
    {
        $user = $this->user();
        $id = $this->insertTask($user, ['description' => 'x', 'category' => 'work', 'due_date' => '2026-12-01']);

        $task = $this->data($this->api('PATCH', "/api/tasks/$id", $user, ['description' => null, 'category' => null, 'due_date' => null]));

        self::assertNull($task['description']);
        self::assertNull($task['category']);
        self::assertNull($task['due_date']);
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> */
    public static function invalidPatchBodies(): iterable
    {
        yield 'empty body' => [[], ['body']];
        yield 'only unknown fields' => [['completed_at' => '2020-01-01T00:00:00Z', 'id' => 3], ['body']];
        yield 'null title' => [['title' => null], ['title']];
        yield 'blank title' => [['title' => ' '], ['title']];
        yield 'null status' => [['status' => null], ['status']];
        yield 'bad priority' => [['priority' => 'meh'], ['priority']];
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string> $fields
     */
    #[DataProvider('invalidPatchBodies')]
    public function testPatchValidation(array $body, array $fields): void
    {
        $user = $this->user();
        $id = $this->insertTask($user);

        $this->assertError($this->api('PATCH', "/api/tasks/$id", $user, $body), 422, 'validation_failed', $fields);
    }

    public function testAMalformedJsonBodyIs400(): void
    {
        $user = $this->user();

        $response = $this->api('POST', '/api/tasks', $user, '{"title": ', ['Content-Type' => 'application/json']);

        $this->assertError($response, 400, 'malformed_json');
    }

    public function testPatchCannotChangeTheOwnerOrWriteCompletedAt(): void
    {
        $user = $this->user();
        $other = $this->user();
        $id = $this->insertTask($user);

        $response = $this->api('PATCH', "/api/tasks/$id", $user, ['title' => 'Still mine', 'user_id' => $other->id, 'completed_at' => '2020-01-01T00:00:00Z']);

        $this->assertError($response, 403, 'forbidden');
        self::assertSame((string) $user->id, (string) $this->scalar("SELECT user_id FROM tasks WHERE id = $id"));
        self::assertSame('Task 1', $this->scalar("SELECT title FROM tasks WHERE id = $id"));
    }

    public function testDeleteReturns204AndTheTaskIsGone(): void
    {
        $user = $this->user();
        $id = $this->insertTask($user);

        $response = $this->api('DELETE', "/api/tasks/$id", $user);

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('', (string) $response->getBody());
        $this->assertError($this->api('GET', "/api/tasks/$id", $user), 404, 'not_found');
    }

    public function testDeleteOfAMissingTaskIs404(): void
    {
        $this->assertError($this->api('DELETE', '/api/tasks/424242', $this->user()), 404, 'not_found');
    }
}
