-- =============================================================================
-- seed_bulk.sql: plain-SQL twin of `php bin/console seed:bulk`
--
-- Fills the schema with realistic volume (default 2,000 users, 200,000 tasks,
-- 20,000 audit rows) so that the EXPLAIN output in docs/database.md can be
-- reproduced with nothing but the mysql client:
--
--   mysql -h 127.0.0.1 -u root -p taskmanager < backend/database/perf/seed_bulk.sql
--
-- Change the counts by editing the "Parameters" block below. The PHP command
-- uses the same expressions (src/Database/Seed/BulkSeeder.php), so both give the
-- same distributions.
--
-- Properties
--   * Deterministic. Every random-looking choice is CRC32(seed, salt, row number)
--     scaled to [0, 1), so the same @seed gives the same status / priority /
--     owner / title for every row on every run. Only the timestamps move,
--     because they are relative to "now" (the run time).
--   * Set-based. One INSERT ... SELECT per table over a recursive CTE counter,
--     no row-by-row client loop. (The PHP command splits the same statements
--     into batches to keep each transaction small on a tiny server.)
--   * Realistic skew. Task owners follow rank = users * rand^1.8, so a few
--     users own thousands of tasks and most own about a hundred. That is what
--     makes "heavy user" and "typical user" plans differ.
--   * Never touches demo accounts. Bulk accounts are bulkNNNN@example.test
--     (role user) and bulkadmin1..3@example.test (role admin, the audit actors).
--     Every account uses the password Bulk@123456 (one shared Argon2id hash).
--   * Refuses to run twice: re-running needs the cleanup block at the end.
--   * NEVER run this against a production database.
-- =============================================================================

SET time_zone = '+00:00';
SET SESSION cte_max_recursion_depth = 4294967295;

-- Parameters -------------------------------------------------------------------
SET @users      = 2000;
SET @tasks      = 200000;
SET @audit_logs = 20000;
SET @seed       = 42;
SET @now        = UTC_TIMESTAMP();
SET @hash       = '$argon2id$v=19$m=65536,t=4,p=1$UXVGWVUyUVdILzlkTzhGYg$KIRovc0Efu2yBwFwTkjN9TSppof8TDP7Ql5vVJ93eGA';

-- Users: 3 admins (audit actors) then @users regular accounts -------------------
INSERT INTO users (role_id, name, email, password_hash, is_active, last_login_at, created_at, updated_at)
WITH RECURSIVE seq (n) AS (SELECT 1 UNION ALL SELECT n + 1 FROM seq WHERE n < 3)
SELECT 1, CONCAT('Bulk Admin ', n), CONCAT('bulkadmin', n, '@example.test'), @hash, 1,
       @now - INTERVAL n HOUR, @now - INTERVAL 400 DAY, @now - INTERVAL 400 DAY
FROM seq;

INSERT INTO users (role_id, name, email, password_hash, is_active, last_login_at, created_at, updated_at)
WITH RECURSIVE seq (n) AS (SELECT 1 UNION ALL SELECT n + 1 FROM seq WHERE n < @users),
     r AS (SELECT n,
                  CRC32(CONCAT(@seed, ':ul:', n)) / 4294967296 AS rl,
                  CRC32(CONCAT(@seed, ':uc:', n)) / 4294967296 AS rc
           FROM seq)
SELECT 2,
       CONCAT('Bulk User ', LPAD(n, 4, '0')),
       CONCAT('bulk', LPAD(n, 4, '0'), '@example.test'),
       @hash,
       n % 50 <> 0,                                                  -- every 50th is inactive
       IF(rl < 0.2, NULL, @now - INTERVAL FLOOR(rl * 30 * 86400) SECOND),
       @now - INTERVAL (366 + FLOOR(rc * 60)) DAY,                   -- older than every task
       @now - INTERVAL (366 + FLOOR(rc * 60)) DAY
FROM r;

-- Tasks ------------------------------------------------------------------------
-- created_at grows with the row number across the last 365 days (like real
-- auto-increment ids), a per-row jitter stays inside its slot. Done tasks get a
-- completed_at between creation and now, which satisfies chk_tasks_completed_at.
INSERT INTO tasks (user_id, title, description, status, priority, category, due_date, completed_at, created_at, updated_at)
WITH RECURSIVE seq (n) AS (SELECT 1 UNION ALL SELECT n + 1 FROM seq WHERE n < @tasks),
     owners AS (SELECT id, ROW_NUMBER() OVER (ORDER BY id) AS rn
                FROM users WHERE role_id = 2 AND email LIKE 'bulk%@example.test'),
     r AS (SELECT n,
                  CRC32(CONCAT(@seed, ':u', n)) / 4294967296 AS ru,
                  CRC32(CONCAT(@seed, ':s', n)) / 4294967296 AS rs,
                  CRC32(CONCAT(@seed, ':p', n)) / 4294967296 AS rp,
                  CRC32(CONCAT(@seed, ':c', n)) / 4294967296 AS rc,
                  CRC32(CONCAT(@seed, ':d', n)) / 4294967296 AS rd,
                  CRC32(CONCAT(@seed, ':o', n)) / 4294967296 AS ro,
                  CRC32(CONCAT(@seed, ':x', n)) / 4294967296 AS rx,
                  CRC32(CONCAT(@seed, ':j', n)) / 4294967296 AS rj,
                  CRC32(CONCAT(@seed, ':a', n)) / 4294967296 AS ra,
                  CRC32(CONCAT(@seed, ':b', n)) / 4294967296 AS rb,
                  CRC32(CONCAT(@seed, ':e', n)) / 4294967296 AS re,
                  CRC32(CONCAT(@seed, ':f', n)) / 4294967296 AS rf
           FROM seq),
     k AS (SELECT r.*,
                  1 + FLOOR(@users * POW(ru, 1.8)) AS owner_rank,
                  CASE WHEN rs < 0.35 THEN 'todo' WHEN rs < 0.55 THEN 'in-progress' ELSE 'done' END AS status,
                  @now - INTERVAL 365 DAY
                    + INTERVAL ((n - 1) * 31536000 DIV @tasks + FLOOR(rj * (31536000 DIV @tasks))) SECOND AS created_at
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
       IF(status = 'done', created_at + INTERVAL FLOOR(rx * TIMESTAMPDIFF(SECOND, created_at, @now)) SECOND, NULL),
       created_at,
       IF(status = 'done', created_at + INTERVAL FLOOR(rx * TIMESTAMPDIFF(SECOND, created_at, @now)) SECOND, created_at)
FROM k
JOIN owners AS o ON o.rn = k.owner_rank
ORDER BY k.n;

-- Audit log: spread over the last 180 days, written by the three bulk admins -------
SET @admin1 = (SELECT id FROM users WHERE email = 'bulkadmin1@example.test');
SET @admin2 = (SELECT id FROM users WHERE email = 'bulkadmin2@example.test');
SET @admin3 = (SELECT id FROM users WHERE email = 'bulkadmin3@example.test');
SET @min_task = (SELECT MIN(id) FROM tasks);
SET @max_task = (SELECT MAX(id) FROM tasks);
SET @min_user = (SELECT MIN(id) FROM users WHERE email LIKE 'bulk%@example.test');
SET @max_user = (SELECT MAX(id) FROM users WHERE email LIKE 'bulk%@example.test');

INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, before_data, after_data, metadata, ip, user_agent, request_id, created_at)
WITH RECURSIVE seq (n) AS (SELECT 1 UNION ALL SELECT n + 1 FROM seq WHERE n < @audit_logs),
     r AS (SELECT n,
                  CRC32(CONCAT(@seed, ':aa', n)) / 4294967296 AS ra,
                  CRC32(CONCAT(@seed, ':ab', n)) / 4294967296 AS rb,
                  CRC32(CONCAT(@seed, ':ac', n)) / 4294967296 AS rc,
                  CRC32(CONCAT(@seed, ':ad', n)) / 4294967296 AS rd
           FROM seq),
     k AS (SELECT r.*,
                  ELT(1 + FLOOR(ra * 10), 'task.created', 'task.updated', 'task.updated', 'task.deleted', 'task.updated',
                                          'user.role_changed', 'user.deactivated', 'user.reactivated', 'user.renamed',
                                          'auth.login_lockout') AS action
           FROM r)
SELECT IF(action = 'auth.login_lockout', NULL, ELT(1 + FLOOR(rb * 3), @admin1, @admin2, @admin3)),
       action,
       SUBSTRING_INDEX(action, '.', 1),
       IF(action = 'auth.login_lockout', NULL,
          IF(action LIKE 'task.%', @min_task + FLOOR(rc * (@max_task - @min_task + 1)),
                                   @min_user + FLOOR(rc * (@max_user - @min_user + 1)))),
       IF(action IN ('task.updated', 'user.role_changed', 'user.renamed'), JSON_OBJECT('field', 'before'), NULL),
       IF(action IN ('task.created', 'task.updated', 'user.role_changed', 'user.renamed'), JSON_OBJECT('field', 'after'), NULL),
       IF(action = 'auth.login_lockout', JSON_OBJECT('seed', 'bulk', 'attempts', 5), JSON_OBJECT('seed', 'bulk')),
       CONCAT('203.0.113.', 1 + FLOOR(rd * 250)),
       ELT(1 + FLOOR(rd * 3), 'Mozilla/5.0 (X11; Linux x86_64) Firefox/130.0', 'Mozilla/5.0 (Macintosh) Safari/17.5', 'Mozilla/5.0 (Windows NT 10.0) Chrome/128.0'),
       MD5(CONCAT(@seed, ':req', n)),
       @now - INTERVAL 180 DAY + INTERVAL ((n - 1) * 15552000 DIV @audit_logs + FLOOR(rd * (15552000 DIV @audit_logs))) SECOND
FROM k
ORDER BY n;

-- Fresh optimizer statistics, otherwise EXPLAIN row estimates are stale.
ANALYZE TABLE users, tasks, audit_logs;

-- Summary ----------------------------------------------------------------------
SELECT (SELECT COUNT(*) FROM users)      AS users,
       (SELECT COUNT(*) FROM tasks)      AS tasks,
       (SELECT COUNT(*) FROM audit_logs) AS audit_logs;

-- Cleanup (run by hand to remove everything this script created) ------------------
-- DELETE FROM audit_logs WHERE JSON_EXTRACT(metadata, '$.seed') = 'bulk';
-- DELETE FROM users WHERE email LIKE 'bulk%@example.test';   -- tasks cascade
