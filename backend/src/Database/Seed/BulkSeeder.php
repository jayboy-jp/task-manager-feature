<?php

declare(strict_types=1);

namespace App\Database\Seed;

use InvalidArgumentException;
use PDO;
use PDOStatement;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * Fills the schema with a realistic volume for the EXPLAIN evidence in docs/database.md (architecture 9.2).
 *
 * Everything is set-based: one INSERT ... SELECT over a recursive counter per batch, no row-by-row client loop.
 * Every random-looking choice is CRC32(seed, salt, row number) scaled to [0, 1), so the same seed gives the same
 * distribution on every run (only the timestamps move, they are relative to "now"). The SQL is the same as
 * database/perf/seed_bulk.sql, which is the plain-mysql twin of this class.
 */
final class BulkSeeder
{
    public const PASSWORD = 'Bulk@123456';

    /** Argon2id hash of PASSWORD shared by every bulk account: hashing thousands of passwords would take minutes. */
    private const PASSWORD_HASH = '$argon2id$v=19$m=65536,t=4,p=1$UXVGWVUyUVdILzlkTzhGYg$KIRovc0Efu2yBwFwTkjN9TSppof8TDP7Ql5vVJ93eGA';

    private const ADMINS = 3;

    private const SEED = 42;

    private const USER_BATCH = 5000;

    /** Task owners follow rank = users * rand^1.8: a few users own thousands of tasks, most about a hundred. */
    private const TASKS_SQL = <<<'SQL'
INSERT INTO tasks (user_id, title, description, status, priority, category, due_date, completed_at, created_at, updated_at)
WITH RECURSIVE seq (n) AS (SELECT {FROM} UNION ALL SELECT n + 1 FROM seq WHERE n < {TO}),
     owners AS (SELECT id, ROW_NUMBER() OVER (ORDER BY id) AS rn
                FROM users WHERE role_id = 2 AND email LIKE 'bulk%@example.test'),
     r AS (SELECT n,
                  CRC32(CONCAT({SEED}, ':u', n)) / 4294967296 AS ru,
                  CRC32(CONCAT({SEED}, ':s', n)) / 4294967296 AS rs,
                  CRC32(CONCAT({SEED}, ':p', n)) / 4294967296 AS rp,
                  CRC32(CONCAT({SEED}, ':c', n)) / 4294967296 AS rc,
                  CRC32(CONCAT({SEED}, ':d', n)) / 4294967296 AS rd,
                  CRC32(CONCAT({SEED}, ':o', n)) / 4294967296 AS ro,
                  CRC32(CONCAT({SEED}, ':x', n)) / 4294967296 AS rx,
                  CRC32(CONCAT({SEED}, ':j', n)) / 4294967296 AS rj,
                  CRC32(CONCAT({SEED}, ':a', n)) / 4294967296 AS ra,
                  CRC32(CONCAT({SEED}, ':b', n)) / 4294967296 AS rb,
                  CRC32(CONCAT({SEED}, ':e', n)) / 4294967296 AS re,
                  CRC32(CONCAT({SEED}, ':f', n)) / 4294967296 AS rf
           FROM seq),
     k AS (SELECT r.*,
                  1 + FLOOR({USERS} * POW(ru, 1.8)) AS owner_rank,
                  CASE WHEN rs < 0.35 THEN 'todo' WHEN rs < 0.55 THEN 'in-progress' ELSE 'done' END AS status,
                  {NOW} - INTERVAL 365 DAY
                    + INTERVAL ((n - 1) * 31536000 DIV {TASKS} + FLOOR(rj * (31536000 DIV {TASKS}))) SECOND AS created_at
           FROM r)
SELECT o.id,
       CONCAT(ELT(1 + FLOOR(ra * 12), 'Review', 'Prepare', 'Send', 'Update', 'Plan', 'Book', 'Fix', 'Write',
                                      'Call', 'Order', 'Schedule', 'Finish'), ' ',
              ELT(1 + FLOOR(rb * 20), 'quarterly report', 'budget', 'slides', 'invoice', 'groceries', 'passport',
                                      'tax return', 'gym plan', 'project report', 'insurance', 'lease', 'newsletter',
                                      'thesis chapter', 'dentist visit', 'car service', 'team demo', 'expense report',
                                      'reading list', 'garage', 'birthday gift'),
              ' #', n),
       IF(re < 0.4,
          CONCAT(ELT(1 + FLOOR(ra * 6), 'Check the latest numbers first.', 'Ask for feedback before sending.',
                                         'Needs a quiet hour to finish.', 'Waiting on a reply from the vendor.',
                                         'Keep the receipt for the records.', 'Follow up next week if nothing changes.'),
                 ' ',
                 ELT(1 + FLOOR(rb * 6), 'Part of the monthly routine.', 'Linked to the planning notes.',
                                        'Small task, should take under an hour.', 'Blocked until the approval arrives.',
                                        'Do it before the deadline slips.', 'Nice to have, not urgent.'),
                 ' ',
                 ELT(1 + FLOOR(rf * 4), 'Details are in the shared folder.', 'See the checklist for the steps.',
                                        'Double check the dates.', 'Keep this short.')),
          NULL),
       status,
       CASE WHEN rp < 0.15 THEN 'low' WHEN rp < 0.65 THEN 'medium' WHEN rp < 0.90 THEN 'high' ELSE 'urgent' END,
       IF(rc < 0.10, NULL, ELT(1 + FLOOR((rc - 0.10) / 0.90 * 7), 'work', 'personal', 'study', 'health', 'finance', 'home', 'other')),
       IF(rd < 0.30, NULL, DATE(created_at) + INTERVAL (FLOOR((rd - 0.30) / 0.70 * 70) - 10) DAY),
       IF(status = 'done', created_at + INTERVAL FLOOR(rx * TIMESTAMPDIFF(SECOND, created_at, {NOW})) SECOND, NULL),
       created_at,
       IF(status = 'done', created_at + INTERVAL FLOOR(rx * TIMESTAMPDIFF(SECOND, created_at, {NOW})) SECOND, created_at)
FROM k
JOIN owners AS o ON o.rn = k.owner_rank
ORDER BY k.n
SQL;

    private const AUDIT_SQL = <<<'SQL'
INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, before_data, after_data, metadata, ip, user_agent, request_id, created_at)
WITH RECURSIVE seq (n) AS (SELECT {FROM} UNION ALL SELECT n + 1 FROM seq WHERE n < {TO}),
     r AS (SELECT n,
                  CRC32(CONCAT({SEED}, ':aa', n)) / 4294967296 AS ra,
                  CRC32(CONCAT({SEED}, ':ab', n)) / 4294967296 AS rb,
                  CRC32(CONCAT({SEED}, ':ac', n)) / 4294967296 AS rc,
                  CRC32(CONCAT({SEED}, ':ad', n)) / 4294967296 AS rd
           FROM seq),
     k AS (SELECT r.*,
                  ELT(1 + FLOOR(ra * 10), 'task.created', 'task.updated', 'task.updated', 'task.deleted', 'task.updated',
                                          'user.role_changed', 'user.deactivated', 'user.reactivated', 'user.renamed',
                                          'auth.login_lockout') AS action
           FROM r)
SELECT IF(action = 'auth.login_lockout', NULL, ELT(1 + FLOOR(rb * 3), {A1}, {A2}, {A3})),
       action,
       SUBSTRING_INDEX(action, '.', 1),
       IF(action = 'auth.login_lockout', NULL,
          IF(action LIKE 'task.%', {MINT} + FLOOR(rc * ({MAXT} - {MINT} + 1)),
                                   {MINU} + FLOOR(rc * ({MAXU} - {MINU} + 1)))),
       IF(action IN ('task.updated', 'user.role_changed', 'user.renamed'), JSON_OBJECT('field', 'before'), NULL),
       IF(action IN ('task.created', 'task.updated', 'user.role_changed', 'user.renamed'), JSON_OBJECT('field', 'after'), NULL),
       IF(action = 'auth.login_lockout', JSON_OBJECT('seed', 'bulk', 'attempts', 5), JSON_OBJECT('seed', 'bulk')),
       CONCAT('203.0.113.', 1 + FLOOR(rd * 250)),
       ELT(1 + FLOOR(rd * 3), 'Mozilla/5.0 (X11; Linux x86_64) Firefox/130.0', 'Mozilla/5.0 (Macintosh) Safari/17.5',
                              'Mozilla/5.0 (Windows NT 10.0) Chrome/128.0'),
       MD5(CONCAT({SEED}, ':req', n)),
       {NOW} - INTERVAL 180 DAY + INTERVAL ((n - 1) * 15552000 DIV {AUDIT} + FLOOR(rd * (15552000 DIV {AUDIT}))) SECOND
FROM k
ORDER BY n
SQL;

    public function __construct(
        private readonly PDO $pdo,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @param callable(string, int, int): void|null $progress called after every batch with (table, done, total)
     */
    public function seed(int $users, int $tasks, int $auditLogs, int $batch, ?callable $progress = null): BulkSeedResult
    {
        if ($users < 1 || $tasks < 1 || $auditLogs < 0 || $batch < 1) {
            throw new InvalidArgumentException('users, tasks and batch must be at least 1 and audit-logs at least 0.');
        }

        if ($this->scalarInt("SELECT COUNT(*) FROM users WHERE email = 'bulkadmin1@example.test'") > 0) {
            throw new RuntimeException('Bulk data is already present. Delete the bulk*@example.test users first (their tasks cascade).');
        }

        // The recursive counter needs a depth of one batch; the server default of 1000 would cap --batch.
        $this->pdo->exec('SET SESSION cte_max_recursion_depth = ' . (max(self::USER_BATCH, $batch) + 1));
        $now = $this->pdo->quote($this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'));
        $hash = $this->pdo->quote(self::PASSWORD_HASH);

        $this->insertUsers($users, $now, $hash);
        $this->batched('tasks', $tasks, $batch, $progress, fn (int $from, int $to): string => $this->fill(self::TASKS_SQL, [
            '{FROM}' => $from, '{TO}' => $to, '{SEED}' => self::SEED, '{USERS}' => $users, '{TASKS}' => $tasks, '{NOW}' => $now,
        ]));

        if ($auditLogs > 0) {
            $this->seedAudit($auditLogs, $batch, $now, $progress);
        }

        // ANALYZE returns a result set, which must be consumed before the next statement.
        $this->read('ANALYZE TABLE users, tasks, audit_logs')->fetchAll();

        return new BulkSeedResult(
            self::ADMINS + $users,
            $tasks,
            $auditLogs,
            $this->scalarInt('SELECT user_id FROM tasks GROUP BY user_id ORDER BY COUNT(*) DESC LIMIT 1'),
            $this->scalarInt('SELECT user_id FROM tasks GROUP BY user_id HAVING COUNT(*) BETWEEN 90 AND 110 LIMIT 1'),
        );
    }

    private function insertUsers(int $users, string $now, string $hash): void
    {
        $this->pdo->exec("INSERT INTO users (role_id, name, email, password_hash, is_active, last_login_at, created_at, updated_at)
            WITH RECURSIVE seq (n) AS (SELECT 1 UNION ALL SELECT n + 1 FROM seq WHERE n < " . self::ADMINS . ")
            SELECT 1, CONCAT('Bulk Admin ', n), CONCAT('bulkadmin', n, '@example.test'), {$hash}, 1,
                   {$now} - INTERVAL n HOUR, {$now} - INTERVAL 400 DAY, {$now} - INTERVAL 400 DAY
            FROM seq");

        $seed = self::SEED;
        $this->batched('users', $users, self::USER_BATCH, null, fn (int $from, int $to): string => "INSERT INTO users
            (role_id, name, email, password_hash, is_active, last_login_at, created_at, updated_at)
            WITH RECURSIVE seq (n) AS (SELECT {$from} UNION ALL SELECT n + 1 FROM seq WHERE n < {$to}),
                 r AS (SELECT n, CRC32(CONCAT({$seed}, ':ul:', n)) / 4294967296 AS rl,
                                 CRC32(CONCAT({$seed}, ':uc:', n)) / 4294967296 AS rc FROM seq)
            SELECT 2, CONCAT('Bulk User ', LPAD(n, 4, '0')), CONCAT('bulk', LPAD(n, 4, '0'), '@example.test'), {$hash},
                   n % 50 <> 0,
                   IF(rl < 0.2, NULL, {$now} - INTERVAL FLOOR(rl * 30 * 86400) SECOND),
                   {$now} - INTERVAL (366 + FLOOR(rc * 60)) DAY,
                   {$now} - INTERVAL (366 + FLOOR(rc * 60)) DAY
            FROM r");
    }

    /** @param callable(string, int, int): void|null $progress */
    private function seedAudit(int $total, int $batch, string $now, ?callable $progress): void
    {
        $admins = $this->read("SELECT id FROM users WHERE email LIKE 'bulkadmin_@example.test' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        $tasks = $this->read('SELECT MIN(id), MAX(id) FROM tasks')->fetch(PDO::FETCH_NUM) ?: [0, 0];
        $users = $this->read("SELECT MIN(id), MAX(id) FROM users WHERE email LIKE 'bulk%@example.test'")->fetch(PDO::FETCH_NUM) ?: [0, 0];

        $this->batched('audit_logs', $total, $batch, $progress, fn (int $from, int $to): string => $this->fill(self::AUDIT_SQL, [
            '{FROM}' => $from, '{TO}' => $to, '{SEED}' => self::SEED, '{AUDIT}' => $total, '{NOW}' => $now,
            '{A1}' => (int) $admins[0], '{A2}' => (int) $admins[1], '{A3}' => (int) $admins[2],
            '{MINT}' => (int) $tasks[0], '{MAXT}' => (int) $tasks[1], '{MINU}' => (int) $users[0], '{MAXU}' => (int) $users[1],
        ]));
    }

    /**
     * Runs one statement per slice of rows (1..total in steps of $batch), one transaction per slice.
     *
     * @param callable(int, int): string $statement SQL for the row numbers from..to
     * @param callable(string, int, int): void|null $progress
     */
    private function batched(string $table, int $total, int $batch, ?callable $progress, callable $statement): void
    {
        for ($from = 1; $from <= $total; $from += $batch) {
            $to = min($from + $batch - 1, $total);
            $this->pdo->beginTransaction();
            $this->pdo->exec($statement($from, $to));
            $this->pdo->commit();

            if ($progress !== null) {
                $progress($table, $to, $total);
            }
        }
    }

    /** @param array<string, int|string> $values numbers are cast, strings are already quoted by the caller */
    private function fill(string $sql, array $values): string
    {
        return strtr($sql, array_map(static fn (int|string $v): string => (string) $v, $values));
    }

    private function scalarInt(string $sql): int
    {
        return (int) $this->read($sql)->fetchColumn();
    }

    private function read(string $sql): PDOStatement
    {
        return $this->pdo->query($sql) ?: throw new RuntimeException('Query failed: ' . $sql);
    }
}
