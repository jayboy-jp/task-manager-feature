<?php

declare(strict_types=1);

namespace App\Http\Request;

use App\Domain\DueFilter;
use App\Domain\TaskCategory;
use App\Domain\TaskPriority;
use App\Domain\TaskStatus;
use App\Http\Pagination;
use App\Repository\TaskSort;

/** The validated query string of GET /tasks. Visibility (`scope`, `ownerId`) is resolved later by TaskPolicy. */
final readonly class TaskListQuery
{
    /**
     * @param list<TaskStatus>   $statuses
     * @param list<TaskPriority> $priorities
     * @param list<TaskCategory> $categories
     */
    public function __construct(
        public Pagination $pagination,
        public TaskSort $sort,
        public ?string $scope = null,
        public ?int $ownerId = null,
        public array $statuses = [],
        public array $priorities = [],
        public array $categories = [],
        public bool $includeUncategorised = false,
        public ?string $search = null,
        public ?DueFilter $due = null,
    ) {
    }
}
