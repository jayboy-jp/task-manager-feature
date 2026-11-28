<?php

declare(strict_types=1);

namespace App\Domain;

/** Sortable task columns (the sort query parameter). */
enum TaskSortField: string
{
    case CreatedAt = 'created_at';
    case UpdatedAt = 'updated_at';
    case DueDate = 'due_date';
    case Priority = 'priority';
    case Title = 'title';
    case Status = 'status';
}
