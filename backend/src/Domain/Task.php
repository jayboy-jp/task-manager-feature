<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A task row joined with its owner's name and e-mail. */
final readonly class Task
{
    /** @param string|null $dueDate calendar date (Y-m-d), deliberately not a timestamp: it has no time zone */
    public function __construct(
        public int $id,
        public int $userId,
        public string $title,
        public ?string $description,
        public TaskStatus $status,
        public TaskPriority $priority,
        public ?TaskCategory $category,
        public ?string $dueDate,
        public ?DateTimeImmutable $completedAt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public string $ownerName,
        public string $ownerEmail,
    ) {
    }
}
