<?php

declare(strict_types=1);

namespace App\Database\Seed;

use App\Domain\TaskCategory;
use App\Domain\TaskPriority;
use App\Domain\TaskStatus;

/**
 * One demo task. All offsets are whole days relative to the day the seed runs: `due` is days from today
 * (negative means overdue, null means no due date), `created` and `done` are days ago.
 */
final readonly class DemoTask
{
    /** @param int $owner 1-based position in DemoData::users() */
    public function __construct(
        public int $owner,
        public string $title,
        public TaskStatus $status,
        public TaskPriority $priority,
        public TaskCategory $category,
        public ?int $due,
        public int $created,
        public ?int $done = null,
        public ?string $description = null,
    ) {
    }
}
