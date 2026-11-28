<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\DueFilter;
use App\Domain\TaskCategory;
use App\Domain\TaskPriority;
use App\Domain\TaskStatus;

/**
 * Everything a task list can be narrowed by. An empty list or null means "no restriction".
 *
 * `$today` and `$weekEnd` are calendar days (Y-m-d) in the viewer's time zone, resolved by the service so the
 * repository never has to know about time zones.
 */
final readonly class TaskFilter
{
    /**
     * @param list<TaskStatus>   $statuses
     * @param list<TaskPriority> $priorities
     * @param list<TaskCategory> $categories
     */
    public function __construct(
        public ?int $ownerId,
        public string $today,
        public string $weekEnd,
        public array $statuses = [],
        public array $priorities = [],
        public array $categories = [],
        public bool $includeUncategorised = false,
        public ?string $search = null,
        public ?DueFilter $due = null,
    ) {
    }

    /** The same filter without the status predicate, for the per-status counts (tab badges). */
    public function withoutStatuses(): self
    {
        return new self(
            $this->ownerId,
            $this->today,
            $this->weekEnd,
            [],
            $this->priorities,
            $this->categories,
            $this->includeUncategorised,
            $this->search,
            $this->due,
        );
    }
}
