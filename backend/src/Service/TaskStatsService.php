<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\User;
use App\Policy\TaskPolicy;
use App\Repository\TaskRepository;
use App\Support\RequestContext;
use App\Support\Time;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/**
 * The numbers behind the dashboard (GET /tasks/stats). Two queries in total: one conditional-aggregation pass
 * (docs/queries.sql Q5b) and one grouped count of completions per day (Q6). Day boundaries follow the viewer's
 * time zone.
 */
final class TaskStatsService
{
    private const int DAYS = 14;

    public function __construct(
        private readonly TaskRepository $tasks,
        private readonly TaskPolicy $policy,
        private readonly ClockInterface $clock,
        private readonly RequestContext $context,
    ) {
    }

    /**
     * @return array{total: int, by_status: array{todo: int, 'in-progress': int, done: int},
     *     by_priority: array{low: int, medium: int, high: int, urgent: int}, overdue: int, due_today: int,
     *     due_this_week: int, completed_per_day: list<array{date: string, count: int}>, completion_rate: float}
     */
    public function stats(User $actor, ?string $scope, ?int $ownerId): array
    {
        $visibleOwnerId = $this->policy->visibleOwnerId($actor, $scope, $ownerId);
        $zone = $this->context->timezone;

        $today = Time::today($this->clock, $zone);
        $todayStart = new DateTimeImmutable($today . ' 00:00:00', $zone);
        $weekEnd = $todayStart->add(new DateInterval('P6D'))->format('Y-m-d');
        $firstDay = $todayStart->sub(new DateInterval('P' . (self::DAYS - 1) . 'D'));

        $counts = $this->tasks->aggregate($visibleOwnerId, $today, $weekEnd);
        // The UTC offset in force at the end of today; the 14-day window is short enough that a DST change inside
        // it shifts at most the boundary hour of a completion, which the dashboard does not need to resolve.
        $completions = $this->tasks->completedPerDay(
            $visibleOwnerId,
            $firstDay->setTimezone(new DateTimeZone('UTC')),
            $zone->getOffset($this->clock->now()),
        );

        $perDay = [];
        for ($i = 0; $i < self::DAYS; $i++) {
            $date = $firstDay->add(new DateInterval('P' . $i . 'D'))->format('Y-m-d');
            $perDay[] = ['date' => $date, 'count' => $completions[$date] ?? 0];
        }

        return [
            'total' => $counts['total'],
            'by_status' => [
                'todo' => $counts['status_todo'],
                'in-progress' => $counts['status_in_progress'],
                'done' => $counts['status_done'],
            ],
            'by_priority' => [
                'low' => $counts['priority_low'],
                'medium' => $counts['priority_medium'],
                'high' => $counts['priority_high'],
                'urgent' => $counts['priority_urgent'],
            ],
            'overdue' => $counts['overdue'],
            'due_today' => $counts['due_today'],
            'due_this_week' => $counts['due_this_week'],
            'completed_per_day' => $perDay,
            'completion_rate' => $counts['total'] === 0 ? 0.0 : round($counts['status_done'] / $counts['total'], 4),
        ];
    }
}
