<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\TaskCategory;
use App\Domain\TaskPriority;
use App\Domain\TaskStatus;
use DateTimeImmutable;

/** The fields of a task that is about to be inserted. */
final readonly class TaskDraft
{
    public function __construct(
        public int $userId,
        public string $title,
        public ?string $description,
        public TaskStatus $status,
        public TaskPriority $priority,
        public ?TaskCategory $category,
        public ?string $dueDate,
        public ?DateTimeImmutable $completedAt,
    ) {
    }
}
