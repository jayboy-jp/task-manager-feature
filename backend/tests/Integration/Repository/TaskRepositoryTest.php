<?php

declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Domain\TaskPriority;
use App\Domain\TaskStatus;
use App\Repository\TaskDraft;
use App\Repository\TaskRepository;
use InvalidArgumentException;
use Tests\Support\ApiTestCase;

final class TaskRepositoryTest extends ApiTestCase
{
    private function repository(): TaskRepository
    {
        return $this->container->get(TaskRepository::class);
    }

    public function testInsertAndFindRoundTripWithTheOwnerJoined(): void
    {
        $owner = $this->user('Owner');
        $repository = $this->repository();

        $id = $repository->insert(new TaskDraft($owner->id, 'Title', null, TaskStatus::Todo, TaskPriority::High, null, '2026-12-01', null));
        $task = $repository->find($id);

        self::assertNotNull($task);
        self::assertSame('Title', $task->title);
        self::assertSame(TaskPriority::High, $task->priority);
        self::assertSame('2026-12-01', $task->dueDate);
        self::assertSame('Owner', $task->ownerName);
        self::assertSame($owner->email, $task->ownerEmail);
        self::assertNull($repository->find($id + 1));
    }

    public function testUpdateOnlyAcceptsTheAllowListedColumns(): void
    {
        $id = $this->insertTask($this->user());

        $this->expectException(InvalidArgumentException::class);
        $this->repository()->update($id, ['created_at' => '2000-01-01 00:00:00']);
    }

    public function testUpdateWritesEnumsAndNulls(): void
    {
        $id = $this->insertTask($this->user(), ['description' => 'text', 'category' => 'work']);

        $this->repository()->update($id, ['priority' => TaskPriority::Urgent, 'description' => null, 'category' => null]);

        $task = $this->repository()->find($id);
        self::assertNotNull($task);
        self::assertSame(TaskPriority::Urgent, $task->priority);
        self::assertNull($task->description);
        self::assertNull($task->category);
    }

    public function testCountsByUserZeroFillsEveryRequestedUser(): void
    {
        $busy = $this->user();
        $idle = $this->user();
        $this->insertTask($busy, ['status' => 'done']);

        $counts = $this->repository()->countsByUser([$busy->id, $idle->id]);

        self::assertSame(['todo' => 0, 'in-progress' => 0, 'done' => 1], $counts[$busy->id]);
        self::assertSame(['todo' => 0, 'in-progress' => 0, 'done' => 0], $counts[$idle->id]);
        self::assertSame([], $this->repository()->countsByUser([]));
    }

    public function testDeletingAUserDeletesTheirTasks(): void
    {
        $owner = $this->user();
        $id = $this->insertTask($owner);

        $this->pdo->exec("DELETE FROM users WHERE id = {$owner->id}");

        self::assertNull($this->repository()->find($id));
    }
}
