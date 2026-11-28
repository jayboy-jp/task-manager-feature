<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Role;
use App\Domain\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApiTestCase;

/** GET /api/admin/users and /api/admin/users/{id}/options: filters, sorting, pagination, task counts. */
final class AdminUserListTest extends ApiTestCase
{
    /** @param array<string, scalar|null> $columns */
    private function setColumns(int $userId, array $columns): void
    {
        $sets = implode(', ', array_map(static fn (string $c): string => "$c = :$c", array_keys($columns)));
        $this->pdo->prepare("UPDATE users SET $sets WHERE id = :id")->execute($columns + ['id' => $userId]);
    }

    /** @return list<int> */
    private function listIds(string $query, User $admin): array
    {
        return $this->ids($this->api('GET', '/api/admin/users' . $query, $admin));
    }

    public function testEachUserCarriesZeroFilledTaskCountsAndTheDocumentedShape(): void
    {
        $admin = $this->admin();
        $busy = $this->user('Busy');
        $this->insertTask($busy, ['status' => 'todo']);
        $this->insertTask($busy, ['status' => 'todo']);
        $this->insertTask($busy, ['status' => 'done']);
        $this->insertTask($admin, ['status' => 'in-progress']);

        $body = $this->json($this->api('GET', '/api/admin/users?sort=name&order=asc', $admin));

        self::assertSame(['page' => 1, 'per_page' => 20, 'total' => 2, 'total_pages' => 1], $body['meta']);
        $byId = array_column($body['data'], null, 'id');
        self::assertSame(['todo' => 2, 'in-progress' => 0, 'done' => 1, 'total' => 3], $byId[$busy->id]['task_counts']);
        self::assertSame(['todo' => 0, 'in-progress' => 1, 'done' => 0, 'total' => 1], $byId[$admin->id]['task_counts']);
        self::assertSame(
            ['id', 'name', 'email', 'role', 'is_active', 'created_at', 'last_login_at', 'task_counts'],
            array_keys($byId[$busy->id]),
        );
        self::assertArrayNotHasKey('password_hash', $byId[$busy->id]);
        self::assertSame('user', $byId[$busy->id]['role']);
        self::assertTrue($byId[$busy->id]['is_active']);
        self::assertNull($byId[$busy->id]['last_login_at']);
    }

    public function testAUserWithoutTasksHasAllZeroCounts(): void
    {
        $admin = $this->admin();

        $user = $this->json($this->api('GET', '/api/admin/users', $admin))['data'][0];

        self::assertSame(['todo' => 0, 'in-progress' => 0, 'done' => 0, 'total' => 0], $user['task_counts']);
    }

    public function testDefaultOrderIsNewestFirstWithAnIdTieBreak(): void
    {
        $admin = $this->admin();
        $a = $this->user();
        $b = $this->user();
        $c = $this->user();
        $this->setColumns($admin->id, ['created_at' => '2026-01-01 00:00:00']);
        $this->setColumns($a->id, ['created_at' => '2026-02-01 00:00:00']);
        $this->setColumns($b->id, ['created_at' => '2026-03-01 00:00:00']);
        $this->setColumns($c->id, ['created_at' => '2026-03-01 00:00:00']);

        self::assertSame([$c->id, $b->id, $a->id, $admin->id], $this->listIds('', $admin));
        self::assertSame([$admin->id, $a->id, $b->id, $c->id], $this->listIds('?order=asc', $admin));
    }

    public function testFilters(): void
    {
        $admin = $this->admin('Zed Admin');
        $jane = $this->users()->create('jane@example.test', Role::User, 'Jane Doe');
        $sleepy = $this->users()->create('sleepy@example.test', Role::User, 'Sleepy Joe', active: false);
        $second = $this->users()->create('boss@example.test', Role::Admin, 'Boss');

        self::assertEqualsCanonicalizing([$admin->id, $second->id], $this->listIds('?role=admin', $admin));
        self::assertEqualsCanonicalizing([$jane->id, $sleepy->id], $this->listIds('?role=user', $admin));
        self::assertSame([$sleepy->id], $this->listIds('?is_active=false', $admin));
        self::assertEqualsCanonicalizing([$admin->id, $jane->id, $second->id], $this->listIds('?is_active=true', $admin));
        self::assertSame([$jane->id], $this->listIds('?q=JANE', $admin));
        self::assertSame([$sleepy->id], $this->listIds('?q=sleepy@', $admin));
        self::assertSame([$sleepy->id], $this->listIds('?role=user&is_active=false&q=joe', $admin));
    }

    public function testSearchTermsMatchWildcardsLiterally(): void
    {
        $admin = $this->admin();
        $percent = $this->users()->create(name: '100% Pure');
        $this->users()->create(name: '100 Pure');
        $underscore = $this->users()->create('a_b@example.test', name: 'Under');
        $this->users()->create('axb@example.test', name: 'Other');

        self::assertSame([$percent->id], $this->listIds('?q=' . rawurlencode('100%'), $admin));
        self::assertSame([$underscore->id], $this->listIds('?q=' . rawurlencode('a_b'), $admin));
    }

    public function testSortColumns(): void
    {
        $admin = $this->admin('Mid');
        $first = $this->users()->create('a@example.test', Role::User, 'Alpha');
        $last = $this->users()->create('z@example.test', Role::User, 'Zulu');
        $this->setColumns($first->id, ['last_login_at' => '2026-11-01 10:00:00']);
        $this->setColumns($last->id, ['last_login_at' => '2026-11-20 10:00:00']);

        self::assertSame([$first->id, $admin->id, $last->id], $this->listIds('?sort=name&order=asc', $admin));
        self::assertSame([$first->id, $admin->id, $last->id], $this->listIds('?sort=email&order=asc', $admin));
        // Users who never signed in sort as the oldest.
        self::assertSame([$admin->id, $first->id, $last->id], $this->listIds('?sort=last_login_at&order=asc', $admin));
        self::assertSame([$last->id, $first->id, $admin->id], $this->listIds('?sort=last_login_at&order=desc', $admin));
        self::assertSame([$admin->id, $first->id, $last->id], $this->listIds('?sort=role&order=asc', $admin));
    }

    public function testPagination(): void
    {
        $admin = $this->admin();
        for ($i = 0; $i < 4; ++$i) {
            $this->user();
        }

        $second = $this->json($this->api('GET', '/api/admin/users?per_page=2&page=2', $admin));
        $beyond = $this->json($this->api('GET', '/api/admin/users?per_page=2&page=9', $admin));

        self::assertCount(2, $second['data']);
        self::assertSame(['page' => 2, 'per_page' => 2, 'total' => 5, 'total_pages' => 3], $second['meta']);
        self::assertSame([], $beyond['data']);
        self::assertSame(5, $beyond['meta']['total']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidQueries(): iterable
    {
        yield 'bad role' => ['role=owner', 'role'];
        yield 'bad is_active' => ['is_active=maybe', 'is_active'];
        yield 'bad sort' => ['sort=password_hash', 'sort'];
        yield 'bad order' => ['order=up', 'order'];
        yield 'page zero' => ['page=0', 'page'];
        yield 'per_page too large' => ['per_page=101', 'per_page'];
    }

    #[DataProvider('invalidQueries')]
    public function testInvalidQueriesAre400(string $query, string $field): void
    {
        $this->assertError($this->api('GET', '/api/admin/users?' . $query, $this->admin()), 400, 'invalid_query', [$field]);
    }

    public function testShowReturnsOneUserWithCountsOr404(): void
    {
        $admin = $this->admin();
        $user = $this->user();
        $this->insertTask($user, ['status' => 'done']);

        $data = $this->data($this->api('GET', "/api/admin/users/{$user->id}", $admin));

        self::assertSame($user->id, $data['id']);
        self::assertSame(['todo' => 0, 'in-progress' => 0, 'done' => 1, 'total' => 1], $data['task_counts']);
        $this->assertError($this->api('GET', '/api/admin/users/424242', $admin), 404, 'not_found');
    }

    // --- options ---------------------------------------------------------------------------------------------

    public function testOptionsAreOrderedByNameAndIncludeDeactivatedUsers(): void
    {
        $admin = $this->admin('Mallory');
        $zed = $this->users()->create(name: 'Zed');
        $abe = $this->users()->create(name: 'Abe', active: false);

        $body = $this->json($this->api('GET', '/api/admin/users/options', $admin));

        self::assertSame([
            ['id' => $abe->id, 'name' => 'Abe', 'email' => $abe->email, 'is_active' => false],
            ['id' => $admin->id, 'name' => 'Mallory', 'email' => $admin->email, 'is_active' => true],
            ['id' => $zed->id, 'name' => 'Zed', 'email' => $zed->email, 'is_active' => true],
        ], $body['data']);
        self::assertSame(['total' => 3, 'limit' => 100], $body['meta']);
    }

    public function testOptionsAreNotAnIdLookup(): void
    {
        // "options" must reach the literal route, not be parsed as a user id.
        self::assertSame(200, $this->api('GET', '/api/admin/users/options', $this->admin())->getStatusCode());
    }

    public function testOptionsLimitTruncatesButTotalCountsEveryMatch(): void
    {
        $admin = $this->admin('A');
        $this->users()->create(name: 'B');
        $this->users()->create(name: 'C');

        $body = $this->json($this->api('GET', '/api/admin/users/options?limit=2', $admin));

        self::assertSame(['A', 'B'], array_column($body['data'], 'name'));
        self::assertSame(['total' => 3, 'limit' => 2], $body['meta']);
    }

    public function testOptionsSearch(): void
    {
        $admin = $this->admin('Boss');
        $jane = $this->users()->create('jane@example.test', Role::User, 'Jane');
        $this->user('Other');

        $body = $this->json($this->api('GET', '/api/admin/users/options?q=ja', $admin));

        self::assertSame([$jane->id], array_column($body['data'], 'id'));
        self::assertSame(1, $body['meta']['total']);
    }

    #[DataProvider('invalidOptionQueries')]
    public function testInvalidOptionQueriesAre400(string $query, string $field): void
    {
        $this->assertError($this->api('GET', '/api/admin/users/options?' . $query, $this->admin()), 400, 'invalid_query', [$field]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidOptionQueries(): iterable
    {
        yield 'limit zero' => ['limit=0', 'limit'];
        yield 'limit too large' => ['limit=201', 'limit'];
        yield 'limit not a number' => ['limit=lots', 'limit'];
    }
}
