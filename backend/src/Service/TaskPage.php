<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Task;

/** One page of tasks plus the numbers the list response needs. */
final readonly class TaskPage
{
    /**
     * @param list<Task>                                          $tasks
     * @param int                                                 $total        tasks matching every filter, before pagination
     * @param array{todo: int, 'in-progress': int, done: int}     $statusCounts under every filter except status
     */
    public function __construct(
        public array $tasks,
        public int $total,
        public array $statusCounts,
    ) {
    }
}
