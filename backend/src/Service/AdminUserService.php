<?php

declare(strict_types=1);

namespace App\Service;

use App\Database\Transactor;
use App\Domain\AuditAction;
use App\Domain\Role;
use App\Domain\User;
use App\Exception\ConflictException;
use App\Exception\NotFoundException;
use App\Http\Pagination;
use App\Repository\TaskRepository;
use App\Repository\UserRepository;
use App\Repository\UserSearch;
use App\Security\RefreshTokenService;
use Psr\Clock\ClockInterface;

/**
 * User administration: browsing accounts and changing a role, the active flag or the name,
 * under the safeguards of docs/architecture.md section 6.7.
 */
final class AdminUserService
{
    private const array NO_TASKS = ['todo' => 0, 'in-progress' => 0, 'done' => 0];

    public function __construct(
        private readonly UserRepository $users,
        private readonly TaskRepository $tasks,
        private readonly RefreshTokenService $refreshTokens,
        private readonly AuditLogger $audit,
        private readonly Transactor $transactor,
        private readonly ClockInterface $clock,
    ) {
    }

    public function list(UserSearch $search, Pagination $pagination): UserPage
    {
        $total = $this->users->countSearch($search);
        if ($total === 0 || $pagination->offset() >= $total) {
            return new UserPage([], $total);
        }

        $page = $this->users->search($search, $pagination);
        // One grouped query for the whole page instead of one per row (docs/queries.sql Q3).
        $counts = $this->tasks->countsByUser(array_map(static fn (User $u): int => $u->id, $page));

        return new UserPage(
            array_map(fn (User $u): AdminUserView => new AdminUserView($u, $this->countsFor($counts, $u->id)), $page),
            $total,
        );
    }

    public function get(int $id): AdminUserView
    {
        $user = $this->users->find($id) ?? throw new NotFoundException('User not found.');

        return $this->view($user);
    }

    /**
     * Lightweight list for the owner pickers. Deactivated users are included on purpose: their
     * tasks still exist and the client needs to show who owns them.
     *
     * @return array{users: list<array{id: int, name: string, email: string, is_active: bool}>, total: int}
     */
    public function options(?string $q, int $limit): array
    {
        return [
            'users' => $this->users->options($q, $limit),
            'total' => $this->users->countOptions($q),
        ];
    }

    /**
     * @param array{role?: Role, is_active?: bool, name?: string} $changes already validated by the controller
     *
     * @throws NotFoundException when the user does not exist
     * @throws ConflictException cannot_modify_self, last_admin_protected
     */
    public function update(User $actor, int $id, array $changes): AdminUserView
    {
        $this->transactor->run(function () use ($actor, $id, $changes): void {
            // The active admins are locked BEFORE the target is read. Under REPEATABLE READ the
            // snapshot starts at the first plain read, so reading the target after the lock sees
            // the effect of a concurrent demotion that committed while we waited for it.
            $touchesAccess = isset($changes['role']) || isset($changes['is_active']);
            $activeAdmins = $touchesAccess ? $this->users->lockActiveAdmins() : [];

            $target = $this->users->find($id) ?? throw new NotFoundException('User not found.');
            $diff = $this->diff($target, $changes);
            if ($diff['before'] === []) {
                return; // Nothing really changes: no write, no audit noise.
            }

            $losesAdminAccess = $target->isAdmin() && $target->isActive
                && (($diff['after']['role'] ?? null) === Role::User->value || ($diff['after']['is_active'] ?? null) === false);

            if ($target->id === $actor->id && (isset($diff['after']['role']) || isset($diff['after']['is_active']))) {
                throw new ConflictException('cannot_modify_self', 'You cannot change your own role or deactivate yourself.');
            }
            if ($losesAdminAccess && $activeAdmins === [$target->id]) {
                throw new ConflictException('last_admin_protected', 'The last active administrator cannot be demoted or deactivated.');
            }

            $this->users->updateAdminFields($id, $this->columns($diff['after']));

            if (($diff['after']['is_active'] ?? null) === false) {
                // The per-request user lookup already rejects the access token of an inactive
                // user; this also kills the refresh tokens and every token issued before now.
                $this->refreshTokens->revokeAllForUser($id);
                $this->users->setTokensValidAfter($id, $this->clock->now());
            }

            $this->auditChanges($actor, $id, $diff['before'], $diff['after']);
        });

        return $this->get($id);
    }

    /**
     * Only the fields whose value actually differs from the stored one, as JSON-ready scalars.
     *
     * @param array{role?: Role, is_active?: bool, name?: string} $changes
     *
     * @return array{before: array<string, string|bool>, after: array<string, string|bool>}
     */
    private function diff(User $target, array $changes): array
    {
        $before = [];
        $after = [];
        if (isset($changes['role']) && $changes['role'] !== $target->role) {
            $before['role'] = $target->role->value;
            $after['role'] = $changes['role']->value;
        }
        if (isset($changes['is_active']) && $changes['is_active'] !== $target->isActive) {
            $before['is_active'] = $target->isActive;
            $after['is_active'] = $changes['is_active'];
        }
        if (isset($changes['name']) && $changes['name'] !== $target->name) {
            $before['name'] = $target->name;
            $after['name'] = $changes['name'];
        }

        return ['before' => $before, 'after' => $after];
    }

    /**
     * @param array<string, string|bool> $after
     *
     * @return array<string, int|bool|string>
     */
    private function columns(array $after): array
    {
        $columns = [];
        if (isset($after['role'])) {
            $columns['role_id'] = Role::from((string) $after['role'])->id();
        }
        if (isset($after['is_active'])) {
            $columns['is_active'] = $after['is_active'];
        }
        if (isset($after['name'])) {
            $columns['name'] = $after['name'];
        }

        return $columns;
    }

    /**
     * One audit row per changed aspect, each carrying only the field it is about.
     *
     * @param array<string, string|bool> $before
     * @param array<string, string|bool> $after
     */
    private function auditChanges(User $actor, int $id, array $before, array $after): void
    {
        if (isset($after['role'])) {
            $this->audit->record(AuditAction::UserRoleChanged, $actor, 'user', $id, ['role' => $before['role']], ['role' => $after['role']]);
        }
        if (isset($after['is_active'])) {
            $action = $after['is_active'] ? AuditAction::UserReactivated : AuditAction::UserDeactivated;
            $this->audit->record($action, $actor, 'user', $id, ['is_active' => $before['is_active']], ['is_active' => $after['is_active']]);
        }
        if (isset($after['name'])) {
            $this->audit->record(AuditAction::UserRenamed, $actor, 'user', $id, ['name' => $before['name']], ['name' => $after['name']]);
        }
    }

    private function view(User $user): AdminUserView
    {
        return new AdminUserView($user, $this->countsFor($this->tasks->countsByUser([$user->id]), $user->id));
    }

    /**
     * @param array<int, array<string, int>> $counts
     *
     * @return array<string, int>
     */
    private function countsFor(array $counts, int $userId): array
    {
        $perStatus = array_merge(self::NO_TASKS, array_intersect_key($counts[$userId] ?? [], self::NO_TASKS));

        return $perStatus + ['total' => array_sum($perStatus)];
    }
}
