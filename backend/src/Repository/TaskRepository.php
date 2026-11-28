<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Task;
use App\Domain\TaskCategory;
use App\Domain\TaskPriority;
use App\Domain\TaskStatus;
use App\Http\Pagination;
use App\Support\Time;
use BackedEnum;
use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use PDO;
use PDOStatement;

/**
 * Hand-written SQL for tasks. The statements keep the shapes of docs/queries.sql (Q1, Q2, Q4, Q5, Q6) because the
 * indexes in migration 0002 were designed for exactly those shapes.
 *
 * The repository never decides who may see what: the caller passes an explicit owner restriction in TaskFilter.
 */
final class TaskRepository
{
    private const COLUMNS = <<<'SQL'
        t.id, t.user_id, t.title, t.description, t.status, t.priority, t.category,
        t.due_date, t.completed_at, t.created_at, t.updated_at,
        u.name AS owner_name, u.email AS owner_email
        SQL;

    /** Columns an UPDATE may touch. Anything else is a programming error, not user input. */
    private const UPDATABLE = [
        'title', 'description', 'status', 'priority', 'category', 'due_date', 'completed_at', 'user_id',
    ];

    public function __construct(
        private readonly PDO $pdo,
        private readonly TaskQueryBuilder $queryBuilder,
    ) {
    }

    public function find(int $id): ?Task
    {
        $stmt = $this->pdo->prepare(
            'SELECT ' . self::COLUMNS . ' FROM tasks AS t JOIN users AS u ON u.id = t.user_id WHERE t.id = :id',
        );
        $stmt->bindValue('id', $id, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch();

        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * One page of tasks (Q1/Q2). The owner join is an eq_ref primary-key lookup per returned row.
     *
     * @return list<Task>
     */
    public function search(TaskFilter $filter, TaskSort $sort, Pagination $pagination): array
    {
        [$where, $params] = $this->queryBuilder->where($filter);
        $sql = 'SELECT ' . self::COLUMNS . ' FROM tasks AS t JOIN users AS u ON u.id = t.user_id '
            . $where . ' ' . $this->queryBuilder->orderBy($sort) . ' LIMIT :limit OFFSET :offset';

        $stmt = $this->pdo->prepare($sql);
        $this->bind($stmt, $params);
        $stmt->bindValue('limit', $pagination->perPage, PDO::PARAM_INT);
        $stmt->bindValue('offset', $pagination->offset(), PDO::PARAM_INT);
        $stmt->execute();

        $tasks = [];
        foreach ($stmt->fetchAll() as $row) {
            $tasks[] = $this->hydrate($row);
        }

        return $tasks;
    }

    /**
     * Q4: number of tasks per status under every filter EXCEPT the status one, always with the three keys present.
     * The list total is the sum of the selected statuses, so the list needs no separate COUNT(*).
     *
     * @return array{todo: int, 'in-progress': int, done: int}
     */
    public function statusCounts(TaskFilter $filter): array
    {
        [$where, $params] = $this->queryBuilder->where($filter->withoutStatuses());
        $stmt = $this->pdo->prepare("SELECT t.status, COUNT(*) AS n FROM tasks AS t $where GROUP BY t.status");
        $this->bind($stmt, $params);
        $stmt->execute();

        $counts = ['todo' => 0, 'in-progress' => 0, 'done' => 0];
        foreach ($stmt->fetchAll() as $row) {
            $counts[TaskStatus::from((string) $row['status'])->value] = (int) $row['n'];
        }

        return $counts;
    }

    public function insert(TaskDraft $draft): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tasks (user_id, title, description, status, priority, category, due_date, completed_at) '
            . 'VALUES (:user_id, :title, :description, :status, :priority, :category, :due_date, :completed_at)',
        );
        $stmt->bindValue('user_id', $draft->userId, PDO::PARAM_INT);
        $stmt->bindValue('title', $draft->title);
        $stmt->bindValue('description', $draft->description);
        $stmt->bindValue('status', $draft->status->value);
        $stmt->bindValue('priority', $draft->priority->value);
        $stmt->bindValue('category', $draft->category?->value);
        $stmt->bindValue('due_date', $draft->dueDate);
        $stmt->bindValue('completed_at', $draft->completedAt === null ? null : Time::toDb($draft->completedAt));
        $stmt->execute();

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Updates the given columns. Values may be scalars, null, enums or DateTimeInterface (stored as UTC).
     *
     * @param array<string, scalar|BackedEnum|DateTimeInterface|null> $changes
     */
    public function update(int $id, array $changes): void
    {
        if ($changes === []) {
            return;
        }

        $assignments = [];
        foreach (array_keys($changes) as $column) {
            if (!in_array($column, self::UPDATABLE, true)) {
                throw new InvalidArgumentException("Column \"$column\" cannot be updated.");
            }
            $assignments[] = "$column = :$column";
        }

        $stmt = $this->pdo->prepare('UPDATE tasks SET ' . implode(', ', $assignments) . ' WHERE id = :id');
        foreach ($changes as $column => $value) {
            if ($value instanceof BackedEnum) {
                $value = $value->value;
            } elseif ($value instanceof DateTimeInterface) {
                $value = Time::toDb($value);
            }
            $stmt->bindValue($column, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue('id', $id, PDO::PARAM_INT);
        $stmt->execute();
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM tasks WHERE id = :id');
        $stmt->bindValue('id', $id, PDO::PARAM_INT);
        $stmt->execute();
    }

    /**
     * Q3 step 2: task counts per status for a page of users, in one covering-index aggregation.
     *
     * @param list<int> $userIds
     * @return array<int, array{todo: int, 'in-progress': int, done: int}> every requested id is present
     */
    public function countsByUser(array $userIds): array
    {
        $zero = ['todo' => 0, 'in-progress' => 0, 'done' => 0];
        $result = [];
        foreach ($userIds as $userId) {
            $result[$userId] = $zero;
        }
        if ($userIds === []) {
            return $result;
        }

        $params = [];
        $names = [];
        foreach ($userIds as $i => $userId) {
            $names[] = ':u' . $i;
            $params['u' . $i] = $userId;
        }
        $stmt = $this->pdo->prepare(
            'SELECT t.user_id, t.status, COUNT(*) AS n FROM tasks AS t WHERE t.user_id IN (' . implode(', ', $names)
            . ') GROUP BY t.user_id, t.status',
        );
        $this->bind($stmt, $params);
        $stmt->execute();
        foreach ($stmt->fetchAll() as $row) {
            $userId = (int) $row['user_id'];
            $counts = $result[$userId] ?? $zero;
            $counts[TaskStatus::from((string) $row['status'])->value] = (int) $row['n'];
            $result[$userId] = $counts;
        }

        return $result;
    }

    /**
     * Q5b: every dashboard counter in ONE pass over the scoped rows. `$ownerId` null means everyone.
     * `$today` and `$weekEnd` are Y-m-d days in the viewer's time zone.
     *
     * @return array{total: int, status_todo: int, status_in_progress: int, status_done: int, priority_low: int,
     *     priority_medium: int, priority_high: int, priority_urgent: int, overdue: int, due_today: int,
     *     due_this_week: int}
     */
    public function aggregate(?int $ownerId, string $today, string $weekEnd): array
    {
        $sql = <<<'SQL'
            SELECT COUNT(*)                                                             AS total,
                   COALESCE(SUM(t.status = 'todo'), 0)                                  AS status_todo,
                   COALESCE(SUM(t.status = 'in-progress'), 0)                           AS status_in_progress,
                   COALESCE(SUM(t.status = 'done'), 0)                                  AS status_done,
                   COALESCE(SUM(t.priority = 'low'), 0)                                 AS priority_low,
                   COALESCE(SUM(t.priority = 'medium'), 0)                              AS priority_medium,
                   COALESCE(SUM(t.priority = 'high'), 0)                                AS priority_high,
                   COALESCE(SUM(t.priority = 'urgent'), 0)                              AS priority_urgent,
                   COALESCE(SUM(t.status <> 'done' AND t.due_date < :overdue_before), 0) AS overdue,
                   COALESCE(SUM(t.status <> 'done' AND t.due_date = :due_today), 0)      AS due_today,
                   COALESCE(SUM(t.status <> 'done' AND t.due_date BETWEEN :week_start AND :week_end), 0) AS due_this_week
            FROM tasks AS t
            SQL;
        $params = [
            'overdue_before' => $today,
            'due_today' => $today,
            'week_start' => $today,
            'week_end' => $weekEnd,
        ];
        if ($ownerId !== null) {
            $sql .= ' WHERE t.user_id = :owner_id';
            $params['owner_id'] = $ownerId;
        }

        $stmt = $this->pdo->prepare($sql);
        $this->bind($stmt, $params);
        $stmt->execute();
        /** @var array<string, int|string|null> $row */
        $row = $stmt->fetch();

        // SUM() is DECIMAL (a string in PHP): cast everything.
        return [
            'total' => (int) $row['total'],
            'status_todo' => (int) $row['status_todo'],
            'status_in_progress' => (int) $row['status_in_progress'],
            'status_done' => (int) $row['status_done'],
            'priority_low' => (int) $row['priority_low'],
            'priority_medium' => (int) $row['priority_medium'],
            'priority_high' => (int) $row['priority_high'],
            'priority_urgent' => (int) $row['priority_urgent'],
            'overdue' => (int) $row['overdue'],
            'due_today' => (int) $row['due_today'],
            'due_this_week' => (int) $row['due_this_week'],
        ];
    }

    /**
     * Q6: completions per calendar day in the viewer's time zone since `$sinceUtc`. completed_at is NULL unless the
     * status is done (CHECK constraint), so no status predicate is needed. Days without completions are absent: the
     * service zero-fills them.
     *
     * @return array<string, int> Y-m-d => count
     */
    public function completedPerDay(?int $ownerId, DateTimeImmutable $sinceUtc, int $offsetSeconds): array
    {
        $sql = 'SELECT DATE(t.completed_at + INTERVAL :offset_seconds SECOND) AS day, COUNT(*) AS n '
            . 'FROM tasks AS t WHERE t.completed_at >= :since';
        $params = ['offset_seconds' => $offsetSeconds, 'since' => Time::toDb($sinceUtc)];
        if ($ownerId !== null) {
            $sql .= ' AND t.user_id = :owner_id';
            $params['owner_id'] = $ownerId;
        }

        $stmt = $this->pdo->prepare($sql . ' GROUP BY day');
        $this->bind($stmt, $params);
        $stmt->execute();

        $days = [];
        foreach ($stmt->fetchAll() as $row) {
            $days[(string) $row['day']] = (int) $row['n'];
        }

        return $days;
    }

    /** @param array<string, int|string> $params */
    private function bind(PDOStatement $stmt, array $params): void
    {
        foreach ($params as $name => $value) {
            $stmt->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): Task
    {
        $description = $row['description'];
        $category = $row['category'];
        $dueDate = $row['due_date'];

        return new Task(
            id: (int) $row['id'],
            userId: (int) $row['user_id'],
            title: (string) $row['title'],
            description: $description === null ? null : (string) $description,
            status: TaskStatus::from((string) $row['status']),
            priority: TaskPriority::from((string) $row['priority']),
            category: $category === null ? null : TaskCategory::from((string) $category),
            dueDate: $dueDate === null ? null : (string) $dueDate,
            completedAt: Time::fromDb($row['completed_at'] === null ? null : (string) $row['completed_at']),
            createdAt: Time::fromDb((string) $row['created_at']) ?? throw new \UnexpectedValueException('created_at is NULL'),
            updatedAt: Time::fromDb((string) $row['updated_at']) ?? throw new \UnexpectedValueException('updated_at is NULL'),
            ownerName: (string) $row['owner_name'],
            ownerEmail: (string) $row['owner_email'],
        );
    }
}
