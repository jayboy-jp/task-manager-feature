<?php

declare(strict_types=1);

namespace Tests\Integration\Repository;

use App\Domain\DueFilter;
use App\Domain\SortDirection;
use App\Domain\TaskCategory;
use App\Domain\TaskPriority;
use App\Domain\TaskSortField;
use App\Domain\TaskStatus;
use App\Repository\TaskFilter;
use App\Repository\TaskQueryBuilder;
use App\Repository\TaskSort;
use Tests\Support\IntegrationTestCase;

/**
 * EXPLAINs the statements of docs/queries.sql (Q1, Q2, Q4) as TaskQueryBuilder produces them, against a table big
 * enough for the optimizer to behave like it does in production (1 000 users, 12 000 tasks, half of them owned by one heavy user). It guards the claim
 * that the documented indexes serve the documented shapes, and records the two shapes that are KNOWN to sort.
 */
final class TaskQueryPlanTest extends IntegrationTestCase
{
    private const SELECT = 'SELECT t.id, t.user_id, t.title, t.description, t.status, t.priority, t.category, t.due_date, '
        . 't.completed_at, t.created_at, t.updated_at, u.name AS owner_name, u.email AS owner_email '
        . 'FROM tasks AS t JOIN users AS u ON u.id = t.user_id';

    /** The user who owns half of all tasks (@heavy_user of docs/queries.sql). */
    private int $firstUserId;

    private function seed(): void
    {
        $this->pdo->exec('SET SESSION cte_max_recursion_depth = 20000');
        $this->pdo->exec(
            "INSERT INTO users (name, email, password_hash, role_id)
             WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 1000)
             SELECT CONCAT('u', i), CONCAT('u', i, '@plan.test'), 'x', 2 FROM n",
        );
        $this->firstUserId = (int) $this->scalar('SELECT MIN(id) FROM users');
        $this->pdo->exec(
            "INSERT INTO tasks (user_id, title, description, status, priority, created_at, updated_at, completed_at)
             WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 12000)
             SELECT IF(i MOD 2 = 0, {$this->firstUserId}, {$this->firstUserId} + 1 + (i MOD 999)), CONCAT('Task ', i), 'text',
                    ELT(1 + (i MOD 3), 'todo', 'in-progress', 'done'), ELT(1 + (i MOD 4), 'low', 'medium', 'high', 'urgent'),
                    TIMESTAMPADD(MINUTE, i, '2026-01-01'), '2026-01-01', IF(i MOD 3 = 2, '2026-02-01', NULL)
             FROM n",
        );
        // ANALYZE returns a result set that must be consumed before the next statement.
        $this->column('ANALYZE TABLE users, tasks');
    }

    /**
     * @param array<string, int|string> $params
     *
     * @return array{table: array<string, array<string, mixed>>, extra: string}
     */
    private function explain(string $sql, array $params): array
    {
        $statement = $this->pdo->prepare('EXPLAIN ' . $sql);
        $statement->execute($params);
        $tables = [];
        $extra = [];
        foreach ($statement->fetchAll() as $row) {
            $tables[(string) $row['table']] = $row;
            $extra[] = (string) $row['Extra'];
        }

        return ['table' => $tables, 'extra' => implode(' | ', $extra)];
    }

    private function listSql(TaskFilter $filter, TaskSort $sort): string
    {
        $builder = new TaskQueryBuilder();

        return self::SELECT . ' ' . $builder->where($filter)[0] . ' ' . $builder->orderBy($sort) . ' LIMIT 20 OFFSET 0';
    }

    /** @param list<TaskStatus> $statuses */
    private function filter(?int $owner, array $statuses = []): TaskFilter
    {
        return new TaskFilter($owner, '2026-11-27', '2026-12-03', $statuses);
    }

    public function testTheDocumentedShapesUseTheDocumentedIndexes(): void
    {
        $this->seed();
        $builder = new TaskQueryBuilder();
        $newest = new TaskSort(TaskSortField::CreatedAt, SortDirection::Desc);
        $owner = $this->firstUserId;

        // Q1a: one user, newest first. Ordered straight from an index, whichever one the optimizer prefers for a
        // user who owns half of the table (the user's own index, or idx_tasks_created filtered by user).
        $filter = $this->filter($owner);
        $plan = $this->explain($this->listSql($filter, $newest), $builder->where($filter)[1]);
        self::assertContains($plan['table']['t']['key'], ['idx_tasks_user_created', 'idx_tasks_created'], json_encode($plan, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('filesort', $plan['extra']);

        // Q1b: one user, one status.
        $filter = $this->filter($owner, [TaskStatus::InProgress]);
        $plan = $this->explain($this->listSql($filter, $newest), $builder->where($filter)[1]);
        self::assertContains($plan['table']['t']['key'], ['idx_tasks_user_status_created', 'idx_tasks_created'], json_encode($plan, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('filesort', $plan['extra']);

        // Q2a: everyone, status filter and text search. Walks idx_tasks_created backwards and stops after a page,
        // the owner is one primary-key lookup per returned row.
        $filter = new TaskFilter(null, '2026-11-27', '2026-12-03', [TaskStatus::Todo, TaskStatus::InProgress], search: 'Task 1');
        $plan = $this->explain($this->listSql($filter, $newest), $builder->where($filter)[1]);
        self::assertSame('idx_tasks_created', $plan['table']['t']['key'], json_encode($plan, JSON_THROW_ON_ERROR));
        self::assertSame('eq_ref', $plan['table']['u']['type']);
        self::assertStringNotContainsString('filesort', $plan['extra']);

        // Q4a: the tab badges of one user are answered from the covering index alone.
        $filter = $this->filter($owner);
        [$where, $params] = $builder->where($filter->withoutStatuses());
        $plan = $this->explain("SELECT t.status, COUNT(*) AS n FROM tasks AS t $where GROUP BY t.status", $params);
        self::assertSame('idx_tasks_user_status_created', $plan['table']['t']['key'], json_encode($plan, JSON_THROW_ON_ERROR));
        self::assertStringContainsString('Using index', $plan['extra']);
    }

    public function testTheKnownCostsAreAsDocumented(): void
    {
        $this->seed();
        $builder = new TaskQueryBuilder();
        $typicalUser = $this->firstUserId + 1;

        // Q1c: several statuses of one user cannot be both filtered and ordered by one index, so MySQL sorts the
        // rows of that single user (bounded by that user's task count). Documented in docs/queries.sql.
        $filter = $this->filter($typicalUser, [TaskStatus::Todo, TaskStatus::InProgress]);
        $plan = $this->explain($this->listSql($filter, new TaskSort()), $builder->where($filter)[1]);
        self::assertLessThan(100, (int) $plan['table']['t']['rows'], 'only that one user\'s rows are read');

        // Q2c: sorting everyone by a column without an ordered index scans and sorts (admin scope=all only).
        $filter = $this->filter(null);
        $plan = $this->explain($this->listSql($filter, new TaskSort(TaskSortField::Priority, SortDirection::Desc)), []);
        self::assertStringContainsString('filesort', $plan['extra']);
    }

    public function testEveryFilterPredicateIsABoundParameterAndNeverTextFromTheRequest(): void
    {
        $filter = new TaskFilter(
            7,
            '2026-11-27',
            '2026-12-03',
            [TaskStatus::Todo],
            [TaskPriority::High],
            [TaskCategory::Work],
            true,
            "'; DROP TABLE tasks; --",
            DueFilter::Week,
        );

        [$where, $params] = (new TaskQueryBuilder())->where($filter);

        self::assertStringNotContainsString('DROP', $where);
        self::assertStringNotContainsString('2026-11-27', $where);
        self::assertStringContainsString("ESCAPE '!'", $where);
        self::assertSame(1, preg_match_all('/:due_today\b/', $where), 'native prepared statements need every placeholder name exactly once');
        self::assertContains('%\'; DROP TABLE tasks; --%', $params);
    }
}
