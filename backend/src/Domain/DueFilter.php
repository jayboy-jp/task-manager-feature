<?php

declare(strict_types=1);

namespace App\Domain;

/** Due-date windows of the task list filter, relative to the viewer's today. */
enum DueFilter: string
{
    case Overdue = 'overdue';
    case Today = 'today';
    case Week = 'week';
    case None = 'none';
}
