<?php

declare(strict_types=1);

namespace App\Http\Presenter;

use App\Domain\Task;
use App\Domain\TaskStatus;
use App\Support\Time;

/** Turns a Task into the `Task` schema of docs/openapi.yaml. */
final class TaskPresenter
{
    /**
     * @param string $today the viewer's current calendar day (Y-m-d), see TaskService::today()
     *
     * @return array<string, mixed>
     */
    public function present(Task $task, bool $viewerIsAdmin, string $today): array
    {
        $owner = ['id' => $task->userId, 'name' => $task->ownerName];
        if ($viewerIsAdmin) {
            // Only administrators see other people's e-mail addresses.
            $owner['email'] = $task->ownerEmail;
        }

        return [
            'id' => $task->id,
            'title' => $task->title,
            'description' => $task->description,
            'status' => $task->status->value,
            'priority' => $task->priority->value,
            'category' => $task->category?->value,
            'due_date' => $task->dueDate,
            // Both sides are Y-m-d strings, so a plain string comparison is a calendar comparison.
            'is_overdue' => $task->status !== TaskStatus::Done && $task->dueDate !== null && $task->dueDate < $today,
            'completed_at' => Time::toIso($task->completedAt),
            'created_at' => Time::toIso($task->createdAt),
            'updated_at' => Time::toIso($task->updatedAt),
            'user_id' => $task->userId,
            'owner' => $owner,
        ];
    }
}
