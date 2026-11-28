<?php

declare(strict_types=1);

namespace App\Http\Presenter;

use App\Domain\User;
use App\Support\Time;

/** Turns a User into the API shape. The password hash and tokens_valid_after never leave the server. */
final class UserPresenter
{
    /** @return array<string, mixed> */
    public function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'is_active' => $user->isActive,
            'created_at' => Time::toIso($user->createdAt),
            'last_login_at' => Time::toIso($user->lastLoginAt),
        ];
    }

    /**
     * @param array<string, int> $taskCounts counts per status (missing keys mean zero, a missing total is the sum)
     * @return array<string, mixed>
     */
    public function presentAdmin(User $user, array $taskCounts): array
    {
        $todo = $taskCounts['todo'] ?? 0;
        $inProgress = $taskCounts['in-progress'] ?? 0;
        $done = $taskCounts['done'] ?? 0;

        return $this->present($user) + [
            'task_counts' => [
                'todo' => $todo,
                'in-progress' => $inProgress,
                'done' => $done,
                'total' => $taskCounts['total'] ?? $todo + $inProgress + $done,
            ],
        ];
    }
}
