<?php

declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Domain\Role;
use App\Domain\SortDirection;
use App\Domain\UserSortField;
use App\Exception\EmailTakenException;
use App\Http\Pagination;
use App\Repository\UserRepository;
use App\Repository\UserSearch;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Tests\Support\IntegrationTestCase;

final class UserRepositoryTest extends IntegrationTestCase
{
    private UserRepository $users;

    protected function setUp(): void
    {
        parent::setUp();
        $this->users = $this->container->get(UserRepository::class);
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }

    public function testCreateReturnsTheStoredUserWithItsRole(): void
    {
        $user = $this->users->create('Jane Doe', 'jane@example.com', 'hash-value', Role::Admin);

        self::assertGreaterThan(0, $user->id);
        self::assertSame('Jane Doe', $user->name);
        self::assertSame('jane@example.com', $user->email);
        self::assertSame('hash-value', $user->passwordHash);
        self::assertSame(Role::Admin, $user->role);
        self::assertTrue($user->isActive);
        self::assertNull($user->tokensValidAfter);
        self::assertNull($user->lastLoginAt);
    }

    public function testADuplicateEmailIsReportedAsEmailTakenAndIgnoresCase(): void
    {
        $this->users->create('One', 'jane@example.com', 'h', Role::User);

        $this->expectException(EmailTakenException::class);
        $this->users->create('Two', 'JANE@example.com', 'h', Role::User);
    }

    public function testFindAndFindByEmailReturnNullWhenThereIsNoMatch(): void
    {
        $user = $this->users->create('Jane', 'jane@example.com', 'h', Role::User);

        self::assertSame($user->id, $this->users->find($user->id)?->id);
        self::assertSame($user->id, $this->users->findByEmail('jane@example.com')?->id);
        self::assertNull($this->users->find($user->id + 100));
        self::assertNull($this->users->findByEmail('other@example.com'));
    }

    public function testTheRoleIsReadFreshFromTheDatabase(): void
    {
        $user = $this->users->create('Jane', 'jane@example.com', 'h', Role::Admin);

        $this->users->updateAdminFields($user->id, ['role_id' => Role::User->id()]);

        self::assertSame(Role::User, $this->users->find($user->id)?->role);
    }

    public function testSingleColumnUpdates(): void
    {
        $user = $this->users->create('Jane', 'jane@example.com', 'h', Role::User);

        $this->users->updateName($user->id, 'Jane Q');
        $this->users->updatePasswordHash($user->id, 'new-hash');
        $this->users->markLogin($user->id, $this->at('2026-11-27 09:30:15'));
        $this->users->setTokensValidAfter($user->id, $this->at('2026-11-27 09:45:00'));

        $reloaded = $this->users->find($user->id);
        self::assertNotNull($reloaded);
        self::assertSame('Jane Q', $reloaded->name);
        self::assertSame('new-hash', $reloaded->passwordHash);
        self::assertSame('2026-11-27 09:30:15', $reloaded->lastLoginAt?->format('Y-m-d H:i:s'));
        self::assertSame('2026-11-27 09:45:00', $reloaded->tokensValidAfter?->format('Y-m-d H:i:s'));
    }

    public function testAdminFieldsAreAnAllowList(): void
    {
        $user = $this->users->create('Jane', 'jane@example.com', 'h', Role::User);

        $this->users->updateAdminFields($user->id, ['is_active' => false, 'name' => 'Renamed']);
        $reloaded = $this->users->find($user->id);
        self::assertNotNull($reloaded);
        self::assertFalse($reloaded->isActive);
        self::assertSame('Renamed', $reloaded->name);

        $this->expectException(InvalidArgumentException::class);
        $this->users->updateAdminFields($user->id, ['password_hash' => 'x']);
    }

    public function testSqlInTheEmailIsInertBecauseEveryQueryIsPrepared(): void
    {
        $this->users->create('Jane', 'jane@example.com', 'h', Role::User);

        self::assertNull($this->users->findByEmail("' OR '1'='1"));
        self::assertSame(1, (int) $this->scalar('SELECT COUNT(*) FROM users'));
    }

    public function testLockActiveAdminsListsOnlyActiveAdministrators(): void
    {
        $admin = $this->users->create('A', 'a@example.com', 'h', Role::Admin);
        $inactive = $this->users->create('B', 'b@example.com', 'h', Role::Admin);
        $this->users->create('C', 'c@example.com', 'h', Role::User);
        $this->users->updateAdminFields($inactive->id, ['is_active' => 0]);

        $this->pdo->beginTransaction();
        $ids = $this->users->lockActiveAdmins();
        $this->pdo->rollBack();

        self::assertSame([$admin->id], $ids);
    }

    public function testSearchFiltersEscapesWildcardsAndPaginates(): void
    {
        $this->users->create('Anna 100%', 'anna@example.com', 'h', Role::User);
        $this->users->create('Bob', 'bob@example.com', 'h', Role::Admin);
        $carl = $this->users->create('Carl', 'carl@example.com', 'h', Role::User);
        $this->users->updateAdminFields($carl->id, ['is_active' => 0]);

        $search = static fn (?string $q = null, ?Role $role = null, ?bool $active = null): UserSearch
            => new UserSearch($q, $role, $active, UserSortField::Name, SortDirection::Asc);
        $page = new Pagination(1, 10);

        self::assertCount(3, $this->users->search($search(), $page));
        self::assertSame(3, $this->users->countSearch($search()));
        self::assertSame(['Anna 100%'], array_map(fn ($u) => $u->name, $this->users->search($search('100%'), $page)), 'the % is literal');
        self::assertSame(['Anna 100%'], array_map(fn ($u) => $u->name, $this->users->search($search('%'), $page)), 'a lone % is not a wildcard');
        self::assertSame(['Bob'], array_map(fn ($u) => $u->name, $this->users->search($search(role: Role::Admin), $page)));
        self::assertSame(['Carl'], array_map(fn ($u) => $u->name, $this->users->search($search(active: false), $page)));
        self::assertSame(['Bob'], array_map(fn ($u) => $u->name, $this->users->search($search(), new Pagination(2, 1))));
    }

    public function testOptionsAreOrderedByNameAndCounted(): void
    {
        $this->users->create('Zed', 'zed@example.com', 'h', Role::User);
        $this->users->create('Amy', 'amy@example.com', 'h', Role::User);

        $options = $this->users->options(null, 10);

        self::assertSame(['Amy', 'Zed'], array_column($options, 'name'));
        self::assertSame('zed@example.com', $options[1]['email']);
        self::assertSame(1, $this->users->countOptions('amy'));
        self::assertSame(2, $this->users->countOptions(null));
    }
}
