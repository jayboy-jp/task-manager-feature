<?php

declare(strict_types=1);

namespace App\Domain;

/** Task priority, lowest first. */
enum TaskPriority: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Urgent = 'urgent';
}
