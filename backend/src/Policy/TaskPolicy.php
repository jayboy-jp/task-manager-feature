<?php

declare(strict_types=1);

namespace App\Policy;

use App\Domain\Task;
use App\Domain\User;
use App\Exception\ForbiddenException;

/**
 * Who may see and change which tasks. The rules (owner or administrator, a non-admin may only assign to
 * themselves) live here and nowhere else, so the service and the tests have one place to read them.
 */
final class TaskPolicy
{
    public function canAccess(User $actor, Task $task): bool
    {
        return $actor->isAdmin() || $task->userId === $actor->id;
    }

    /** @throws ForbiddenException 403 for another user's task */
    public function authorizeAccess(User $actor, Task $task): void
    {
        if (!$this->canAccess($actor, $task)) {
            throw new ForbiddenException('You do not have access to this task.');
        }
    }

    /** @throws ForbiddenException a non-admin may only name themselves as the owner */
    public function authorizeAssignment(User $actor, int $ownerId): void
    {
        if (!$actor->isAdmin() && $ownerId !== $actor->id) {
            throw new ForbiddenException('Only administrators can assign tasks to other users.');
        }
    }

    /**
     * Resolves which owner a list or stats request covers: null means everyone, an id means that user.
     * An administrator defaults to their own tasks, so the UI never shows everyone's data by accident.
     *
     * @throws ForbiddenException a non-admin using `scope=all` or any `owner_id`
     */
    public function visibleOwnerId(User $actor, ?string $scope, ?int $ownerId): ?int
    {
        if (!$actor->isAdmin()) {
            if ($scope === 'all' || $ownerId !== null) {
                throw new ForbiddenException('Only administrators can list other users\' tasks.');
            }

            return $actor->id;
        }
        if ($ownerId !== null) {
            return $ownerId;
        }

        return $scope === 'all' ? null : $actor->id;
    }

    /** Admin actions on somebody else's task are written to the audit log, a user's own actions are not. */
    public function isAuditable(User $actor, int $taskOwnerId): bool
    {
        return $actor->isAdmin() && $taskOwnerId !== $actor->id;
    }
}
