<?php

declare(strict_types=1);

namespace Tests\Feature\Tasks;

use Tests\Support\ApiTestCase;

/** completed_at follows the status: set on entering done, cleared on leaving, kept while staying done. */
final class TaskCompletionTest extends ApiTestCase
{
    public function testEnteringDoneStampsCompletedAt(): void
    {
        $user = $this->user();
        $id = $this->insertTask($user);

        $task = $this->data($this->api('PATCH', "/api/tasks/$id", $user, ['status' => 'done']));

        self::assertSame('2026-11-27T10:00:00Z', $task['completed_at']);
    }

    public function testLeavingDoneClearsCompletedAt(): void
    {
        $user = $this->user();
        $id = $this->insertTask($user, ['status' => 'done']);

        $task = $this->data($this->api('PATCH', "/api/tasks/$id", $user, ['status' => 'in-progress']));

        self::assertNull($task['completed_at']);
        self::assertNull($this->scalar("SELECT completed_at FROM tasks WHERE id = $id"));
    }

    public function testStayingDoneKeepsTheOriginalCompletionTime(): void
    {
        $user = $this->user();
        $id = $this->insertTask($user, ['status' => 'done', 'completed_at' => '2026-11-20 08:30:00']);

        $task = $this->data($this->api('PATCH', "/api/tasks/$id", $user, ['status' => 'done', 'title' => 'Renamed']));
        $replaced = $this->data($this->api('PUT', "/api/tasks/$id", $user, ['title' => 'Again', 'status' => 'done', 'priority' => 'low']));

        self::assertSame('2026-11-20T08:30:00Z', $task['completed_at']);
        self::assertSame('2026-11-20T08:30:00Z', $replaced['completed_at']);
    }

    public function testPutWithADifferentStatusTransitionsToo(): void
    {
        $user = $this->user();
        $id = $this->insertTask($user);

        $done = $this->data($this->api('PUT', "/api/tasks/$id", $user, ['title' => 't', 'status' => 'done', 'priority' => 'low']));
        $this->clock->advance('+1 hour');
        $reopened = $this->data($this->api('PUT', "/api/tasks/$id", $user, ['title' => 't', 'status' => 'todo', 'priority' => 'low']));
        $this->clock->advance('+1 hour');
        $doneAgain = $this->data($this->api('PUT', "/api/tasks/$id", $user, ['title' => 't', 'status' => 'done', 'priority' => 'low']));

        self::assertSame('2026-11-27T10:00:00Z', $done['completed_at']);
        self::assertNull($reopened['completed_at']);
        self::assertSame('2026-11-27T12:00:00Z', $doneAgain['completed_at']);
    }

    public function testMovingBetweenOpenStatusesLeavesCompletedAtNull(): void
    {
        $user = $this->user();
        $id = $this->insertTask($user);

        $task = $this->data($this->api('PATCH', "/api/tasks/$id", $user, ['status' => 'in-progress']));

        self::assertNull($task['completed_at']);
    }

    public function testAnAdminAuditEntryRecordsTheCompletionChange(): void
    {
        $id = $this->insertTask($this->user());

        $this->api('PATCH', "/api/tasks/$id", $this->admin(), ['status' => 'done']);

        $audit = $this->row('SELECT before_data, after_data FROM audit_logs');
        self::assertIsArray($audit);
        self::assertSame(['status' => 'todo', 'completed_at' => null], json_decode((string) $audit['before_data'], true));
        self::assertSame(['status' => 'done', 'completed_at' => '2026-11-27T10:00:00Z'], json_decode((string) $audit['after_data'], true));
    }
}
