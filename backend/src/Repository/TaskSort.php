<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\SortDirection;
use App\Domain\TaskSortField;

final readonly class TaskSort
{
    public function __construct(
        public TaskSortField $field = TaskSortField::CreatedAt,
        public SortDirection $direction = SortDirection::Desc,
    ) {
    }
}
