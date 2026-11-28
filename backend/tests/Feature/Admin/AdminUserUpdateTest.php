<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\AuditAction;
use App\Domain\Role;
use App\Exception\ConflictException;
use App\Security\RefreshTokenService;
use App\Service\AdminUserService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApiTestCase;

/** PATCH /api/admin/users/{id}: changes, audit rows and the safeguards of docs/architecture.md section 6.7. */
final class AdminUserUpdateTest extends ApiTestCase
{
    /** @return list<array<string, mixed>> */
    private function auditRows(): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM audit_logs ORDER BY id');
        $statement->execute();
        $rows = $statement->fetchAll();

        return array_values(array_map(static function (array $row): array {
            $row['before_data'] = $row['before_data'] === null ? null : json_decode((string) $row['before_data'], true);
            $row['after_data'] = $row['after_data'] === null ? null : json_decode((string) $row['after_data'], true);

            return $row;
        }, $rows));
    }

    public function testChangingTheRolePromotesAndAudits(): void
    {
        $admin = $this->admin();
        $user = $this->user();

        $response = $this->api('PATCH', "/api/admin/users/{$user->id}", $admin, ['role' => 'admin']);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('admin', $this->data($response)['role']);
        $rows = $this->auditRows();
        self::assertCount(1, $rows);
        self::assertSame(AuditAction::UserRoleChanged->value, $rows[0]['action']);
        self::assertSame('user', $rows[0]['entity_type']);
        self::assertSame($user->id, (int) $rows[0]['entity_id']);
        self::assertSame($admin->id, (int) $rows[0]['actor_id']);
        self::assertSame(['role' => 'user'], $rows[0]['before_data']);
        self::assertSame(['role' => 'admin'], $rows[0]['after_data']);
        self::assertNotSame('', (string) $rows[0]['request_id']);
    }

    public function testRenamingAndTogglingActiveWriteOneAuditRowEach(): void
    {
        $admin = $this->admin();
        $user = $this->user('Old Name');

        $this->api('PATCH', "/api/admin/users/{$user->id}", $admin, ['name' => 'New Name', 'is_active' => false]);
        $this->api('PATCH', "/api/admin/users/{$user->id}", $admin, ['is_active' => true]);

        $rows = $this->auditRows();
        self::assertSame(
            [AuditAction::UserDeactivated->value, AuditAction::UserRenamed->value, AuditAction::UserReactivated->value],
            array_column($rows, 'action'),
        );
        self::assertSame(['is_active' => true], $rows[0]['before_data']);
        self::assertSame(['is_active' => false], $rows[0]['after_data']);
        self::assertSame(['name' => 'Old Name'], $rows[1]['before_data']);
        self::assertSame(['name' => 'New Name'], $rows[1]['after_data']);
    }

    public function testASettingThatAlreadyHoldsIsANoOpWithoutAuditNoise(): void
    {
        $admin = $this->admin();
        $user = $this->user('Same');

        $response = $this->api('PATCH', "/api/admin/users/{$user->id}", $admin, ['role' => 'user', 'is_active' => true, 'name' => 'Same']);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([], $this->auditRows());
    }

    public function testUnknownFieldsAreIgnored(): void
    {
        $admin = $this->admin();
        $user = $this->user('Name');

        $this->api('PATCH', "/api/admin/users/{$user->id}", $admin, [
            'name' => 'Renamed', 'email' => 'evil@example.test', 'password_hash' => 'x', 'tokens_valid_after' => '2099-01-01T00:00:00Z',
        ]);

        $row = $this->row("SELECT name, email, password_hash, tokens_valid_after FROM users WHERE id = {$user->id}");
        self::assertIsArray($row);
        self::assertSame('Renamed', $row['name']);
        self::assertSame($user->email, $row['email']);
        self::assertSame($user->passwordHash, $row['password_hash']);
        self::assertNull($row['tokens_valid_after']);
    }

    /** @return iterable<string, array{array<string, mixed>, list<string>}> */
    public static function invalidBodies(): iterable
    {
        yield 'empty body' => [[], ['body']];
        yield 'only unknown fields' => [['email' => 'x@example.test'], ['body']];
        yield 'bad role' => [['role' => 'superuser'], ['role']];
        yield 'null role' => [['role' => null], ['role']];
        yield 'bad is_active' => [['is_active' => 'yes please'], ['is_active']];
        yield 'blank name' => [['name' => '  '], ['name']];
        yield 'name too long' => [['name' => str_repeat('n', 101)], ['name']];
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string> $fields
     */
    #[DataProvider('invalidBodies')]
    public function testValidation(array $body, array $fields): void
    {
        $user = $this->user();

        $this->assertError($this->api('PATCH', "/api/admin/users/{$user->id}", $this->admin(), $body), 422, 'validation_failed', $fields);
    }

    public function testAMissingUserIs404(): void
    {
        $this->assertError($this->api('PATCH', '/api/admin/users/424242', $this->admin(), ['name' => 'x']), 404, 'not_found');
    }

    // --- safeguards ------------------------------------------------------------------------------------------

    public function testAnAdminCannotChangeTheirOwnRoleOrDeactivateThemselves(): void
    {
        $admin = $this->admin();
        $this->admin();

        $this->assertError($this->api('PATCH', "/api/admin/users/{$admin->id}", $admin, ['role' => 'user']), 409, 'cannot_modify_self');
        $this->assertError($this->api('PATCH', "/api/admin/users/{$admin->id}", $admin, ['is_active' => false]), 409, 'cannot_modify_self');
        $this->assertError($this->api('PATCH', "/api/admin/users/{$admin->id}", $admin, ['name' => 'Fine', 'role' => 'user']), 409, 'cannot_modify_self');

        self::assertSame('admin', $this->scalar("SELECT r.name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = {$admin->id}"));
        self::assertSame('Test Admin', $this->scalar("SELECT name FROM users WHERE id = {$admin->id}"), 'a rejected request changes nothing');
        self::assertSame([], $this->auditRows());
    }

    public function testAnAdminMayRenameThemselves(): void
    {
        $admin = $this->admin();

        $response = $this->api('PATCH', "/api/admin/users/{$admin->id}", $admin, ['name' => 'New Me']);

        self::assertSame('New Me', $this->data($response)['name']);
    }

    public function testAnAdminCanDemoteAnotherAdminWhileTwoAreActive(): void
    {
        $admin = $this->admin();
        $other = $this->admin();

        $response = $this->api('PATCH', "/api/admin/users/{$other->id}", $admin, ['role' => 'user']);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
    }

    public function testTheLastActiveAdministratorCanNeverBeDemotedOrDeactivated(): void
    {
        // Through HTTP the actor is always an active admin, so a second one exists. The service is called
        // directly with an actor that is not an active administrator (for example one deactivated a moment ago).
        $lastAdmin = $this->admin();
        $staleActor = $this->users()->create(role: Role::Admin, active: false);
        $service = $this->container->get(AdminUserService::class);

        foreach ([['role' => Role::User], ['is_active' => false]] as $changes) {
            try {
                $service->update($staleActor, $lastAdmin->id, $changes);
                self::fail('The last active administrator was modified.');
            } catch (ConflictException $e) {
                self::assertSame('last_admin_protected', $e->errorCode());
                self::assertSame(409, $e->status());
            }
        }

        self::assertSame(1, (int) $this->scalar("SELECT COUNT(*) FROM users WHERE role_id = 1 AND is_active = 1"));
        self::assertSame([], $this->auditRows());
    }

    public function testAStaleAdminTokenCannotReachTheSafeguardedEndpointAtAll(): void
    {
        $lastAdmin = $this->admin();
        $actor = $this->admin();
        // Demote the actor behind the API's back: their token is still valid but they are no longer an admin.
        // The role check therefore answers 403 first, which proves a stale admin cannot slip through.
        $this->pdo->exec("UPDATE users SET role_id = 2 WHERE id = {$actor->id}");

        $this->assertError($this->api('PATCH', "/api/admin/users/{$lastAdmin->id}", $actor, ['is_active' => false]), 403, 'forbidden');
    }

    // --- immediate effect --------------------------------------------------------------------------------------

    public function testDeactivationLocksTheUserOutAtOnce(): void
    {
        $admin = $this->admin();
        $user = $this->user();
        $token = $this->tokenFor($user);
        $refresh = $this->container->get(RefreshTokenService::class)->startSession($user);
        self::assertSame(200, $this->request('GET', '/api/tasks', $this->bearer($token))->getStatusCode());

        $this->api('PATCH', "/api/admin/users/{$user->id}", $admin, ['is_active' => false]);

        $this->assertError($this->request('GET', '/api/tasks', $this->bearer($token)), 401, 'token_invalid');
        self::assertSame(1, (int) $this->scalar("SELECT COUNT(*) FROM refresh_tokens WHERE user_id = {$user->id} AND revoked_at IS NOT NULL"));
        self::assertNotNull($this->scalar("SELECT tokens_valid_after FROM users WHERE id = {$user->id}"));
        self::assertNotSame('', $refresh->plain);
    }

    public function testReactivationDoesNotResurrectOldTokens(): void
    {
        $admin = $this->admin();
        $user = $this->user();
        $old = $this->tokenFor($user);
        // tokens_valid_after has whole-second resolution: revoke in a later second than the token was issued.
        $this->clock->advance('+1 minute');

        $this->api('PATCH', "/api/admin/users/{$user->id}", $admin, ['is_active' => false]);
        $this->clock->advance('+1 minute');
        $this->api('PATCH', "/api/admin/users/{$user->id}", $admin, ['is_active' => true]);

        $this->assertError($this->request('GET', '/api/tasks', $this->bearer($old)), 401, 'token_invalid');
        self::assertSame(200, $this->request('GET', '/api/tasks', $this->bearer($this->tokenFor($user)))->getStatusCode());
    }

    public function testADemotedAdminLosesAccessToAdminRoutesAtOnce(): void
    {
        $admin = $this->admin();
        $other = $this->admin();
        $token = $this->tokenFor($other);
        self::assertSame(200, $this->request('GET', '/api/admin/users', $this->bearer($token))->getStatusCode());

        $this->api('PATCH', "/api/admin/users/{$other->id}", $admin, ['role' => 'user']);

        $this->assertError($this->request('GET', '/api/admin/users', $this->bearer($token)), 403, 'forbidden');
    }

    public function testTheTasksOfADeactivatedUserRemainAndAreListedByAdmins(): void
    {
        $admin = $this->admin();
        $user = $this->user();
        $taskId = $this->insertTask($user);

        $this->api('PATCH', "/api/admin/users/{$user->id}", $admin, ['is_active' => false]);

        self::assertSame([$taskId], $this->ids($this->api('GET', "/api/tasks?owner_id={$user->id}", $admin)));
    }
}
