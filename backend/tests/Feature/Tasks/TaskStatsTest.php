<?php

declare(strict_types=1);

namespace Tests\Feature\Tasks;

use App\Domain\User;
use Tests\Support\ApiTestCase;

/** GET /api/tasks/stats against a hand-computed fixture. "Today" is 2026-11-27 10:00 UTC. */
final class TaskStatsTest extends ApiTestCase
{
    private function fixture(User $owner): void
    {
        $this->insertTask($owner, ['status' => 'todo', 'priority' => 'low', 'due_date' => '2026-11-26']);          // overdue
        $this->insertTask($owner, ['status' => 'in-progress', 'priority' => 'medium', 'due_date' => '2026-11-27']); // today
        $this->insertTask($owner, ['status' => 'todo', 'priority' => 'high', 'due_date' => '2026-12-03']);         // last day of the week
        $this->insertTask($owner, ['status' => 'todo', 'priority' => 'urgent', 'due_date' => '2026-12-04']);       // next week
        $this->insertTask($owner, ['status' => 'done', 'priority' => 'high', 'due_date' => '2026-11-01', 'completed_at' => '2026-11-27 08:00:00']);
        $this->insertTask($owner, ['status' => 'done', 'priority' => 'low', 'completed_at' => '2026-11-14 23:30:00']);   // first day of the window
        $this->insertTask($owner, ['status' => 'done', 'priority' => 'medium', 'completed_at' => '2026-11-13 23:59:59']); // just outside
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<string, mixed>
     */
    private function stats(?User $user, string $query = '', array $headers = []): array
    {
        return $this->data($this->api('GET', '/api/tasks/stats' . $query, $user, null, $headers));
    }

    public function testCountersMatchTheFixture(): void
    {
        $user = $this->user();
        $this->fixture($user);
        $this->fixture($this->user());

        $stats = $this->stats($user);

        self::assertSame(7, $stats['total']);
        self::assertSame(['todo' => 3, 'in-progress' => 1, 'done' => 3], $stats['by_status']);
        self::assertSame(['low' => 2, 'medium' => 2, 'high' => 2, 'urgent' => 1], $stats['by_priority']);
        self::assertSame(1, $stats['overdue']);
        self::assertSame(1, $stats['due_today']);
        self::assertSame(2, $stats['due_this_week']);
        self::assertSame(0.4286, $stats['completion_rate']);
    }

    public function testCompletedPerDayHasFourteenDaysOldestFirstEndingToday(): void
    {
        $user = $this->user();
        $this->fixture($user);

        $days = $this->stats($user)['completed_per_day'];

        self::assertCount(14, $days);
        self::assertSame(['date' => '2026-11-14', 'count' => 1], $days[0]);
        self::assertSame(['date' => '2026-11-27', 'count' => 1], $days[13]);
        self::assertSame(2, array_sum(array_column($days, 'count')));
        self::assertSame(range(14, 27), array_map(static fn (string $d): int => (int) substr($d, 8), array_column($days, 'date')));
    }

    public function testDayBoundariesFollowTheViewersTimeZone(): void
    {
        $user = $this->user();
        $this->fixture($user);

        $stats = $this->stats($user, '', ['X-Timezone' => 'Pacific/Kiritimati']); // UTC+14: it is already 2026-11-28

        self::assertSame(2, $stats['overdue']);
        self::assertSame(0, $stats['due_today']);
        self::assertSame(2, $stats['due_this_week']);
        $days = $stats['completed_per_day'];
        self::assertSame('2026-11-15', $days[0]['date']);
        self::assertSame('2026-11-28', $days[13]['date']);
        self::assertSame(1, $days[0]['count'], '23:30 UTC on Nov 14 is Nov 15 on Kiritimati');
        self::assertSame(1, $days[12]['count'], '08:00 UTC on Nov 27 is 22:00 the same day');
        self::assertSame(2, array_sum(array_column($days, 'count')), 'the task completed just before the window stays outside');
    }

    public function testNoTasksGivesZerosAndAZeroRate(): void
    {
        $stats = $this->stats($this->user());

        self::assertSame(0, $stats['total']);
        self::assertSame(['todo' => 0, 'in-progress' => 0, 'done' => 0], $stats['by_status']);
        self::assertSame(0.0, $stats['completion_rate']);
        self::assertCount(14, $stats['completed_per_day']);
        self::assertSame(0, array_sum(array_column($stats['completed_per_day'], 'count')));
    }

    public function testACompletedTaskThatIsReopenedNoLongerCountsAsCompleted(): void
    {
        $user = $this->user();
        $id = $this->insertTask($user, ['status' => 'done', 'completed_at' => '2026-11-27 08:00:00']);
        $this->api('PATCH', "/api/tasks/$id", $user, ['status' => 'todo']);

        self::assertSame(0, array_sum(array_column($this->stats($user)['completed_per_day'], 'count')));
    }

    public function testAnAdminDefaultsToTheirOwnTasksAndCanWidenTheScope(): void
    {
        $admin = $this->admin();
        $other = $this->user();
        $this->insertTask($admin, ['status' => 'done']);
        $this->insertTask($other, ['status' => 'todo']);
        $this->insertTask($other, ['status' => 'todo']);

        self::assertSame(1, $this->stats($admin)['total']);
        self::assertSame(1, $this->stats($admin, '?scope=mine')['total']);
        $all = $this->stats($admin, '?scope=all');
        self::assertSame(3, $all['total']);
        self::assertSame(['todo' => 2, 'in-progress' => 0, 'done' => 1], $all['by_status']);
        self::assertSame(0.3333, $all['completion_rate']);
        self::assertSame(2, $this->stats($admin, "?owner_id={$other->id}")['total']);
    }

    public function testVisibilityRulesMatchTheTaskList(): void
    {
        $user = $this->user();
        $other = $this->user();

        $this->assertError($this->api('GET', '/api/tasks/stats?scope=all', $user), 403, 'forbidden');
        $this->assertError($this->api('GET', "/api/tasks/stats?owner_id={$other->id}", $user), 403, 'forbidden');
        $this->assertError($this->api('GET', "/api/tasks/stats?scope=mine&owner_id={$other->id}", $user), 400, 'invalid_query', ['owner_id']);
        $this->assertError($this->api('GET', '/api/tasks/stats?scope=nobody', $user), 400, 'invalid_query', ['scope']);
        $this->assertError($this->api('GET', '/api/tasks/stats'), 401, 'token_missing');
    }

    public function testStatsIsNotTreatedAsATaskId(): void
    {
        self::assertSame(200, $this->api('GET', '/api/tasks/stats', $this->user())->getStatusCode());
    }
}
