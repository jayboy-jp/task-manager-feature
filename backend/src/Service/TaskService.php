<?php

declare(strict_types=1);

namespace App\Service;

use App\Database\Transactor;
use App\Domain\AuditAction;
use App\Domain\Task;
use App\Domain\TaskPriority;
use App\Domain\TaskStatus;
use App\Domain\User;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Http\Request\TaskInput;
use App\Http\Request\TaskListQuery;
use App\Policy\TaskPolicy;
use App\Repository\TaskDraft;
use App\Repository\TaskFilter;
use App\Repository\TaskRepository;
use App\Repository\UserRepository;
use App\Support\RequestContext;
use App\Support\Time;
use BackedEnum;
use DateTimeImmutable;
use LogicException;
use Psr\Clock\ClockInterface;

/**
 * Task use cases. Authorization goes through TaskPolicy, every multi-statement change (the mutation and its audit
 * entry) runs in one transaction, and admin actions on OTHER users' tasks are audited with before/after values.
 */
final class TaskService
{
    private const string ENTITY = 'task';

    public function __construct(
        private readonly TaskRepository $tasks,
        private readonly UserRepository $users,
        private readonly TaskPolicy $policy,
        private readonly AuditLogger $audit,
        private readonly Transactor $transactor,
        private readonly ClockInterface $clock,
        private readonly RequestContext $context,
    ) {
    }

    /** "Today" as a calendar day in the viewer's time zone (X-Timezone, UTC when absent). */
    public function today(): string
    {
        return Time::today($this->clock, $this->context->timezone);
    }

    public function list(User $actor, TaskListQuery $query): TaskPage
    {
        $ownerId = $this->policy->visibleOwnerId($actor, $query->scope, $query->ownerId);
        $today = $this->today();
        $filter = new TaskFilter(
            ownerId: $ownerId,
            today: $today,
            weekEnd: (new DateTimeImmutable($today))->modify('+6 days')->format('Y-m-d'),
            statuses: $query->statuses,
            priorities: $query->priorities,
            categories: $query->categories,
            includeUncategorised: $query->includeUncategorised,
            search: $query->search,
            due: $query->due,
        );

        // The counts ignore the status filter, so the total of the page is the sum over the selected statuses
        // and no second COUNT(*) is needed. A page beyond the last one is an empty list, not an error.
        $counts = $this->tasks->statusCounts($filter);
        $selected = $query->statuses === [] ? array_keys($counts) : array_map(
            static fn (TaskStatus $status): string => $status->value,
            $query->statuses,
        );
        $total = array_sum(array_map(static fn (string $status): int => $counts[$status], $selected));

        $tasks = $total === 0 || $query->pagination->offset() >= $total
            ? []
            : $this->tasks->search($filter, $query->sort, $query->pagination);

        return new TaskPage($tasks, $total, $counts);
    }

    public function get(User $actor, int $id): Task
    {
        $task = $this->tasks->find($id) ?? throw new NotFoundException('Task not found.');
        $this->policy->authorizeAccess($actor, $task);

        return $task;
    }

    public function create(User $actor, TaskInput $input): Task
    {
        $ownerId = $input->userId() ?? $actor->id;
        $this->policy->authorizeAssignment($actor, $ownerId);
        $this->assertOwnerExists($actor, $ownerId);

        $status = $input->status() ?? TaskStatus::Todo;

        return $this->transactor->run(function () use ($actor, $input, $ownerId, $status): Task {
            $id = $this->tasks->insert(new TaskDraft(
                userId: $ownerId,
                title: $input->title() ?? '',
                description: $input->description(),
                status: $status,
                priority: $input->priority() ?? TaskPriority::Medium,
                category: $input->category(),
                dueDate: $input->dueDate(),
                completedAt: $status === TaskStatus::Done ? $this->clock->now() : null,
            ));
            $task = $this->tasks->find($id) ?? throw new LogicException('Inserted task disappeared.');

            if ($this->policy->isAuditable($actor, $ownerId)) {
                $this->audit->record(AuditAction::TaskCreated, $actor, self::ENTITY, $id, null, $this->snapshot($task));
            }

            return $task;
        });
    }

    public function replace(User $actor, int $id, TaskInput $input): Task
    {
        return $this->change($actor, $id, $input);
    }

    public function update(User $actor, int $id, TaskInput $input): Task
    {
        return $this->change($actor, $id, $input);
    }

    public function delete(User $actor, int $id): void
    {
        $this->transactor->run(function () use ($actor, $id): void {
            $task = $this->tasks->find($id) ?? throw new NotFoundException('Task not found.');
            $this->policy->authorizeAccess($actor, $task);

            $this->tasks->delete($id);

            if ($this->policy->isAuditable($actor, $task->userId)) {
                // A deleted row cannot be looked up later, so the entry keeps the whole snapshot.
                $this->audit->record(AuditAction::TaskDeleted, $actor, self::ENTITY, $id, $this->snapshot($task));
            }
        });
    }

    /**
     * Shared by PUT and PATCH: the mode of the input decides which fields are present, this method only applies
     * the present ones, and only writes (and audits) what really changed.
     */
    private function change(User $actor, int $id, TaskInput $input): Task
    {
        return $this->transactor->run(function () use ($actor, $id, $input): Task {
            $task = $this->tasks->find($id) ?? throw new NotFoundException('Task not found.');
            $this->policy->authorizeAccess($actor, $task);

            $before = $this->snapshot($task);
            $desired = [];
            foreach ($input->fields() as $column => $value) {
                $desired[$column] = $value instanceof BackedEnum ? $value->value : $value;
            }

            $newOwnerId = $task->userId;
            if ($input->has('user_id')) {
                $newOwnerId = $input->userId() ?? $task->userId;
                $this->policy->authorizeAssignment($actor, $newOwnerId);
                if ($newOwnerId !== $task->userId) {
                    $this->assertOwnerExists($actor, $newOwnerId);
                    $desired['user_id'] = $newOwnerId;
                }
            }

            $changes = array_filter(
                $desired,
                static fn (mixed $value, string $column): bool => $before[$column] !== $value,
                ARRAY_FILTER_USE_BOTH,
            );

            // completed_at follows the status: entering done stamps it, leaving done clears it, staying done
            // keeps the original time. The client can never set it directly.
            $newStatus = $desired['status'] ?? $before['status'];
            $wasDone = $task->status === TaskStatus::Done;
            if ($newStatus === TaskStatus::Done->value && !$wasDone) {
                $changes['completed_at'] = $this->clock->now();
            } elseif ($newStatus !== TaskStatus::Done->value && $wasDone) {
                $changes['completed_at'] = null;
            }

            if ($changes === []) {
                return $task;
            }

            $this->tasks->update($id, $changes);
            $updated = $this->tasks->find($id) ?? throw new LogicException('Updated task disappeared.');

            // Reassigning your own task to someone else is also an admin action on another user's data.
            if ($this->policy->isAuditable($actor, $task->userId) || $this->policy->isAuditable($actor, $newOwnerId)) {
                $after = $this->snapshot($updated);
                $changed = array_keys(array_filter(
                    $after,
                    static fn (mixed $value, string $column): bool => $before[$column] !== $value,
                    ARRAY_FILTER_USE_BOTH,
                ));
                $this->audit->record(
                    AuditAction::TaskUpdated,
                    $actor,
                    self::ENTITY,
                    $id,
                    array_intersect_key($before, array_flip($changed)),
                    array_intersect_key($after, array_flip($changed)),
                );
            }

            return $updated;
        });
    }

    /**
     * The editable fields of a task as JSON-safe scalars: the comparison basis for "what changed" and the content
     * of audit entries.
     *
     * @return array{title: string, description: ?string, status: string, priority: string, category: ?string,
     *     due_date: ?string, completed_at: ?string, user_id: int}
     */
    private function snapshot(Task $task): array
    {
        return [
            'title' => $task->title,
            'description' => $task->description,
            'status' => $task->status->value,
            'priority' => $task->priority->value,
            'category' => $task->category?->value,
            'due_date' => $task->dueDate,
            'completed_at' => Time::toIso($task->completedAt),
            'user_id' => $task->userId,
        ];
    }

    /**
     * A task can be given to any existing user (deactivated ones included: their tasks stay visible to admins).
     * Naming yourself needs no lookup, the authenticated user exists by definition.
     *
     * @throws ValidationException 422 on `user_id`
     */
    private function assertOwnerExists(User $actor, int $ownerId): void
    {
        if ($ownerId !== $actor->id && $this->users->find($ownerId) === null) {
            throw new ValidationException(['user_id' => ['User does not exist.']]);
        }
    }
}
