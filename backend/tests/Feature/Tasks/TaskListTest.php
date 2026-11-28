<?php

declare(strict_types=1);

namespace Tests\Feature\Tasks;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApiTestCase;

/** GET /api/tasks: filters, sorting, pagination, meta and visibility. "Today" is 2026-11-27 (frozen clock, UTC). */
final class TaskListTest extends ApiTestCase
{
    public function testTheListIsNewestFirstWithTheIdAsTieBreak(): void
    {
        $user = $this->user();
        $old = $this->insertTask($user, ['created_at' => '2026-11-01 09:00:00']);
        $tieA = $this->insertTask($user, ['created_at' => '2026-11-10 09:00:00']);
        $tieB = $this->insertTask($user, ['created_at' => '2026-11-10 09:00:00']);
        $new = $this->insertTask($user, ['created_at' => '2026-11-20 09:00:00']);

        self::assertSame([$new, $tieB, $tieA, $old], $this->ids($this->api('GET', '/api/tasks', $user)));
        self::assertSame([$old, $tieA, $tieB, $new], $this->ids($this->api('GET', '/api/tasks?order=asc', $user)));
    }

    public function testAUserOnlySeesTheirOwnTasks(): void
    {
        $user = $this->user();
        $mine = $this->insertTask($user);
        $this->insertTask($this->user());

        self::assertSame([$mine], $this->ids($this->api('GET', '/api/tasks', $user)));
    }

    public function testAnEmptyListIsStillAWellFormedPage(): void
    {
        $body = $this->json($this->api('GET', '/api/tasks', $this->user()));

        self::assertSame([], $body['data']);
        self::assertSame([
            'page' => 1,
            'per_page' => 20,
            'total' => 0,
            'total_pages' => 0,
            'status_counts' => ['todo' => 0, 'in-progress' => 0, 'done' => 0],
        ], $body['meta']);
    }

    public function testStatusFilterAcceptsOneValueOrAList(): void
    {
        $user = $this->user();
        $todo = $this->insertTask($user, ['status' => 'todo']);
        $progress = $this->insertTask($user, ['status' => 'in-progress']);
        $done = $this->insertTask($user, ['status' => 'done']);

        self::assertSame([$progress], $this->ids($this->api('GET', '/api/tasks?status=in-progress', $user)));
        self::assertEqualsCanonicalizing([$todo, $done], $this->ids($this->api('GET', '/api/tasks?status=todo,done', $user)));
    }

    public function testPriorityAndCategoryFilters(): void
    {
        $user = $this->user();
        $a = $this->insertTask($user, ['priority' => 'urgent', 'category' => 'work']);
        $b = $this->insertTask($user, ['priority' => 'high', 'category' => 'home']);
        $c = $this->insertTask($user, ['priority' => 'low', 'category' => null]);

        self::assertEqualsCanonicalizing([$a, $b], $this->ids($this->api('GET', '/api/tasks?priority=high,urgent', $user)));
        self::assertSame([$a], $this->ids($this->api('GET', '/api/tasks?category=work', $user)));
        self::assertSame([$c], $this->ids($this->api('GET', '/api/tasks?category=none', $user)));
        self::assertEqualsCanonicalizing([$b, $c], $this->ids($this->api('GET', '/api/tasks?category=home,none', $user)));
        self::assertSame([$a], $this->ids($this->api('GET', '/api/tasks?priority=urgent&category=work,none', $user)));
    }

    public function testDueFilters(): void
    {
        $user = $this->user();
        $overdue = $this->insertTask($user, ['due_date' => '2026-11-26']);
        $today = $this->insertTask($user, ['due_date' => '2026-11-27']);
        $lastDayOfWeek = $this->insertTask($user, ['due_date' => '2026-12-03']);
        $nextWeek = $this->insertTask($user, ['due_date' => '2026-12-04']);
        $none = $this->insertTask($user, ['due_date' => null]);
        $doneOverdue = $this->insertTask($user, ['due_date' => '2026-11-01', 'status' => 'done']);
        $doneNoDate = $this->insertTask($user, ['due_date' => null, 'status' => 'done']);

        self::assertSame([$overdue], $this->ids($this->api('GET', '/api/tasks?due=overdue', $user)));
        self::assertSame([$today], $this->ids($this->api('GET', '/api/tasks?due=today', $user)));
        self::assertSame([$lastDayOfWeek, $today], $this->ids($this->api('GET', '/api/tasks?due=week', $user)));
        self::assertSame([$doneNoDate, $none], $this->ids($this->api('GET', '/api/tasks?due=none', $user)));
        self::assertContains($nextWeek, $this->ids($this->api('GET', '/api/tasks', $user)));
        self::assertContains($doneOverdue, $this->ids($this->api('GET', '/api/tasks', $user)));
    }

    public function testDueFiltersFollowTheViewersTimeZone(): void
    {
        $user = $this->user();
        $nov26 = $this->insertTask($user, ['due_date' => '2026-11-26']);
        $nov27 = $this->insertTask($user, ['due_date' => '2026-11-27']);
        $nov28 = $this->insertTask($user, ['due_date' => '2026-11-28']);

        // 10:00 UTC is already Nov 28 on Kiritimati (UTC+14) and still Nov 27 in Pago Pago (UTC-11, 23:00 on Nov 26).
        $ahead = ['X-Timezone' => 'Pacific/Kiritimati'];
        $behind = ['X-Timezone' => 'Pacific/Pago_Pago'];

        self::assertSame([$nov28], $this->ids($this->api('GET', '/api/tasks?due=today', $user, null, $ahead)));
        self::assertSame([$nov27, $nov26], $this->ids($this->api('GET', '/api/tasks?due=overdue', $user, null, $ahead)));
        self::assertSame([$nov26], $this->ids($this->api('GET', '/api/tasks?due=today', $user, null, $behind)));
        self::assertSame([], $this->ids($this->api('GET', '/api/tasks?due=overdue', $user, null, $behind)));
        // An unknown zone falls back to UTC instead of failing the request.
        self::assertSame([$nov27], $this->ids($this->api('GET', '/api/tasks?due=today', $user, null, ['X-Timezone' => 'Mars/Olympus'])));
    }

    public function testIsOverdueIsComputedInTheViewersTimeZone(): void
    {
        $user = $this->user();
        $this->insertTask($user, ['due_date' => '2026-11-27']);
        $this->insertTask($user, ['due_date' => '2026-11-27', 'status' => 'done']);

        $utc = $this->json($this->api('GET', '/api/tasks?order=asc', $user))['data'];
        $ahead = $this->json($this->api('GET', '/api/tasks?order=asc', $user, null, ['X-Timezone' => 'Pacific/Kiritimati']))['data'];

        self::assertSame([false, false], array_column($utc, 'is_overdue'));
        // Due "today" in UTC is yesterday on Kiritimati: overdue while open, never when done.
        self::assertSame([true, false], array_column($ahead, 'is_overdue'));
    }

    public function testSearchMatchesTitleAndDescriptionCaseInsensitively(): void
    {
        $user = $this->user();
        $title = $this->insertTask($user, ['title' => 'Quarterly REPORT']);
        $description = $this->insertTask($user, ['title' => 'Other', 'description' => 'send the report to Sam']);
        $this->insertTask($user, ['title' => 'Unrelated']);

        self::assertEqualsCanonicalizing([$title, $description], $this->ids($this->api('GET', '/api/tasks?q=report', $user)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function wildcardSearches(): iterable
    {
        yield 'percent' => ['100%', '100% done'];
        yield 'underscore' => ['a_b', 'a_b'];
        yield 'bang' => ['hi!', 'say hi!'];
        yield 'percent only' => ['%', '50% off'];
    }

    #[DataProvider('wildcardSearches')]
    public function testSqlWildcardsInTheSearchTermMatchLiterally(string $term, string $title): void
    {
        $user = $this->user();
        $match = $this->insertTask($user, ['title' => $title]);
        $this->insertTask($user, ['title' => '100 done']);
        $this->insertTask($user, ['title' => 'axb']);
        $this->insertTask($user, ['title' => 'say hi']);
        $this->insertTask($user, ['title' => 'plain']);

        self::assertSame([$match], $this->ids($this->api('GET', '/api/tasks?q=' . rawurlencode($term), $user)));
    }

    public function testFiltersCombineWithAnd(): void
    {
        $user = $this->user();
        $hit = $this->insertTask($user, ['title' => 'Pay rent', 'status' => 'todo', 'priority' => 'high', 'category' => 'finance']);
        $this->insertTask($user, ['title' => 'Pay rent', 'status' => 'done', 'priority' => 'high', 'category' => 'finance']);
        $this->insertTask($user, ['title' => 'Pay rent', 'status' => 'todo', 'priority' => 'low', 'category' => 'finance']);

        self::assertSame([$hit], $this->ids($this->api('GET', '/api/tasks?q=rent&status=todo&priority=high&category=finance', $user)));
    }

    public function testSortByPriorityAndStatusUsesBusinessOrderNotAlphabet(): void
    {
        $user = $this->user();
        $low = $this->insertTask($user, ['priority' => 'low', 'status' => 'done']);
        $urgent = $this->insertTask($user, ['priority' => 'urgent', 'status' => 'todo']);
        $medium = $this->insertTask($user, ['priority' => 'medium', 'status' => 'in-progress']);
        $high = $this->insertTask($user, ['priority' => 'high', 'status' => 'in-progress']);

        self::assertSame([$low, $medium, $high, $urgent], $this->ids($this->api('GET', '/api/tasks?sort=priority&order=asc', $user)));
        self::assertSame([$urgent, $high, $medium, $low], $this->ids($this->api('GET', '/api/tasks?sort=priority&order=desc', $user)));
        self::assertSame([$urgent, $medium, $high, $low], $this->ids($this->api('GET', '/api/tasks?sort=status&order=asc', $user)));
    }

    public function testSortByDueDateAlwaysPutsTasksWithoutADueDateLast(): void
    {
        $user = $this->user();
        $none = $this->insertTask($user, ['due_date' => null]);
        $late = $this->insertTask($user, ['due_date' => '2026-12-20']);
        $soon = $this->insertTask($user, ['due_date' => '2026-12-01']);

        self::assertSame([$soon, $late, $none], $this->ids($this->api('GET', '/api/tasks?sort=due_date&order=asc', $user)));
        self::assertSame([$late, $soon, $none], $this->ids($this->api('GET', '/api/tasks?sort=due_date&order=desc', $user)));
    }

    public function testSortByTitleAndUpdatedAt(): void
    {
        $user = $this->user();
        $b = $this->insertTask($user, ['title' => 'Bravo', 'updated_at' => '2026-11-22 09:00:00']);
        $a = $this->insertTask($user, ['title' => 'alpha', 'updated_at' => '2026-11-23 09:00:00']);
        $c = $this->insertTask($user, ['title' => 'Charlie', 'updated_at' => '2026-11-21 09:00:00']);

        self::assertSame([$a, $b, $c], $this->ids($this->api('GET', '/api/tasks?sort=title&order=asc', $user)));
        self::assertSame([$a, $b, $c], $this->ids($this->api('GET', '/api/tasks?sort=updated_at', $user)));
    }

    public function testSortingByAColumnWithDuplicatesPagesWithoutOverlap(): void
    {
        $user = $this->user();
        $created = [];
        for ($i = 0; $i < 7; ++$i) {
            $created[] = $this->insertTask($user, ['priority' => 'medium']);
        }

        $seen = [];
        foreach ([1, 2, 3, 4] as $page) {
            $seen = [...$seen, ...$this->ids($this->api('GET', "/api/tasks?sort=priority&order=asc&per_page=2&page=$page", $user))];
        }

        self::assertSame($created, $seen);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidQueries(): iterable
    {
        yield 'sort outside the whitelist' => ['sort=password', 'sort'];
        yield 'sql in sort' => ['sort=' . 'created_at;DROP TABLE tasks', 'sort'];
        yield 'bad order' => ['order=sideways', 'order'];
        yield 'bad status' => ['status=todo,finished', 'status'];
        yield 'bad priority' => ['priority=asap', 'priority'];
        yield 'bad category' => ['category=fun', 'category'];
        yield 'bad due' => ['due=later', 'due'];
        yield 'bad scope' => ['scope=everyone', 'scope'];
        yield 'bad owner id' => ['owner_id=abc', 'owner_id'];
        yield 'page zero' => ['page=0', 'page'];
        yield 'page not a number' => ['page=x', 'page'];
        yield 'per_page too large' => ['per_page=101', 'per_page'];
        yield 'per_page zero' => ['per_page=0', 'per_page'];
        yield 'q too long' => ['q=' . 'aaaaaaaaaa' . str_repeat('a', 100), 'q'];
    }

    #[DataProvider('invalidQueries')]
    public function testInvalidQueryParametersAre400(string $query, string $field): void
    {
        $this->assertError($this->api('GET', '/api/tasks?' . $query, $this->user()), 400, 'invalid_query', [$field]);
    }

    public function testPaginationMeta(): void
    {
        $user = $this->user();
        for ($i = 0; $i < 5; ++$i) {
            $this->insertTask($user, ['status' => $i < 3 ? 'todo' : 'done']);
        }

        $body = $this->json($this->api('GET', '/api/tasks?per_page=2&page=3', $user));

        self::assertCount(1, $body['data']);
        self::assertSame(['page' => 3, 'per_page' => 2, 'total' => 5, 'total_pages' => 3], array_diff_key($body['meta'], ['status_counts' => 1]));
    }

    public function testAPageBeyondTheLastIsAnEmptyListNotAnError(): void
    {
        $user = $this->user();
        $this->insertTask($user);

        $body = $this->json($this->api('GET', '/api/tasks?page=50', $user));

        self::assertSame([], $body['data']);
        self::assertSame(1, $body['meta']['total']);
        self::assertSame(1, $body['meta']['total_pages']);
        self::assertSame(50, $body['meta']['page']);
    }

    public function testPerPageAtTheMaximumIsAccepted(): void
    {
        self::assertSame(100, $this->json($this->api('GET', '/api/tasks?per_page=100', $this->user()))['meta']['per_page']);
    }

    public function testStatusCountsIgnoreTheStatusFilterButRespectTheOthers(): void
    {
        $user = $this->user();
        $this->insertTask($user, ['status' => 'todo', 'priority' => 'high']);
        $this->insertTask($user, ['status' => 'todo', 'priority' => 'low']);
        $this->insertTask($user, ['status' => 'done', 'priority' => 'high']);
        $this->insertTask($user, ['status' => 'in-progress', 'priority' => 'high']);
        $this->insertTask($this->user(), ['status' => 'todo', 'priority' => 'high']);

        $body = $this->json($this->api('GET', '/api/tasks?status=todo&priority=high', $user));

        self::assertSame(1, $body['meta']['total']);
        self::assertSame(['todo' => 1, 'in-progress' => 1, 'done' => 1], $body['meta']['status_counts']);
    }

    public function testTotalIsTheSumOfTheSelectedStatuses(): void
    {
        $user = $this->user();
        $this->insertTask($user, ['status' => 'todo']);
        $this->insertTask($user, ['status' => 'in-progress']);
        $this->insertTask($user, ['status' => 'done']);

        $body = $this->json($this->api('GET', '/api/tasks?status=todo,done', $user));

        self::assertSame(2, $body['meta']['total']);
        self::assertCount(2, $body['data']);
    }

    // --- visibility ------------------------------------------------------------------------------------------

    public function testANonAdminCannotUseScopeAllOrOwnerId(): void
    {
        $user = $this->user();
        $other = $this->user();

        $this->assertError($this->api('GET', '/api/tasks?scope=all', $user), 403, 'forbidden');
        $this->assertError($this->api('GET', "/api/tasks?owner_id={$other->id}", $user), 403, 'forbidden');
        self::assertSame(200, $this->api('GET', '/api/tasks?scope=mine', $user)->getStatusCode());
    }

    public function testScopeMineTogetherWithOwnerIdIs400ForEveryone(): void
    {
        $user = $this->user();
        $admin = $this->admin();

        $this->assertError($this->api('GET', "/api/tasks?scope=mine&owner_id={$user->id}", $user), 400, 'invalid_query', ['owner_id']);
        $this->assertError($this->api('GET', "/api/tasks?scope=mine&owner_id={$user->id}", $admin), 400, 'invalid_query', ['owner_id']);
    }

    public function testAnAdminSeesOnlyTheirOwnTasksByDefault(): void
    {
        $admin = $this->admin();
        $mine = $this->insertTask($admin);
        $this->insertTask($this->user());

        self::assertSame([$mine], $this->ids($this->api('GET', '/api/tasks', $admin)));
        self::assertSame([$mine], $this->ids($this->api('GET', '/api/tasks?scope=mine', $admin)));
    }

    public function testAnAdminCanListEveryonesTasksWithOwnerDetails(): void
    {
        $admin = $this->admin();
        $owner = $this->user('Jane');
        $a = $this->insertTask($admin, ['created_at' => '2026-11-01 09:00:00']);
        $b = $this->insertTask($owner, ['created_at' => '2026-11-02 09:00:00']);

        $body = $this->json($this->api('GET', '/api/tasks?scope=all', $admin));

        self::assertSame([$b, $a], array_column($body['data'], 'id'));
        self::assertSame(['id' => $owner->id, 'name' => 'Jane', 'email' => $owner->email], $body['data'][0]['owner']);
        self::assertSame(2, $body['meta']['total']);
    }

    public function testAnAdminCanListOneUsersTasks(): void
    {
        $admin = $this->admin();
        $owner = $this->user();
        $this->insertTask($admin);
        $theirs = $this->insertTask($owner, ['status' => 'done']);
        $this->insertTask($this->user());

        $body = $this->json($this->api('GET', "/api/tasks?owner_id={$owner->id}", $admin));

        self::assertSame([$theirs], array_column($body['data'], 'id'));
        self::assertSame(['todo' => 0, 'in-progress' => 0, 'done' => 1], $body['meta']['status_counts']);
    }

    public function testStatusCountsOfScopeAllCoverEveryone(): void
    {
        $admin = $this->admin();
        $this->insertTask($admin, ['status' => 'todo']);
        $this->insertTask($this->user(), ['status' => 'todo']);
        $this->insertTask($this->user(), ['status' => 'done']);

        $meta = $this->json($this->api('GET', '/api/tasks?scope=all&status=done', $admin))['meta'];

        self::assertSame(['todo' => 2, 'in-progress' => 0, 'done' => 1], $meta['status_counts']);
        self::assertSame(1, $meta['total']);
    }

    public function testAnonymousIs401(): void
    {
        $this->assertError($this->api('GET', '/api/tasks'), 401, 'token_missing');
    }
}
