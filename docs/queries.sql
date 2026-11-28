-- =============================================================================
-- queries.sql: the queries the application really runs, with EXPLAIN
--
-- This file is both the reference for the repository classes (they MUST keep
-- these shapes, otherwise the indexes in backend/migrations/0002..0006 stop
-- matching) and a runnable script that reproduces the evidence in
-- docs/database.md.
--
-- Run it against a database filled by the perf seeder:
--
--   docker compose exec api php bin/console seed:bulk
--   docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < docs/queries.sql
--
-- Conventions
--   * User variables (@user_id, @today, ...) stand in for the PDO placeholders
--     the repositories bind (MySQL plans user variables and prepared-statement
--     parameters the same way as constants).
--   * Optional filters are shown as comments starting with "-- optional:". The
--     repositories add only the predicates that are present, they never use the
--     "(:x IS NULL OR col = :x)" pattern, which defeats index use.
--   * EXPLAIN ANALYZE executes the statement and shows real row counts and
--     timings. Statements that modify data use plain EXPLAIN.
--   * LIKE patterns are built as '%' + term with ! % _ escaped by '!' + '%' and
--     compared with ESCAPE '!'. The escape character is explicit so the result
--     does not depend on the NO_BACKSLASH_ESCAPES SQL mode.
--   * All times are UTC (the application sets time_zone = '+00:00').
-- =============================================================================

SET time_zone = '+00:00';

-- Parameters ------------------------------------------------------------------
-- heavy user  : the user with the most tasks (worst case for per-user queries)
-- typical user: a user with roughly the average number of tasks
SET @heavy_user   = (SELECT user_id FROM tasks GROUP BY user_id ORDER BY COUNT(*) DESC LIMIT 1);
SET @typical_user = (SELECT user_id FROM tasks GROUP BY user_id HAVING COUNT(*) BETWEEN 90 AND 110 LIMIT 1);
-- an admin that wrote audit rows (ids depend on what else was seeded, so look it up)
SET @admin        = (SELECT actor_id FROM audit_logs WHERE actor_id IS NOT NULL GROUP BY actor_id ORDER BY COUNT(*) DESC LIMIT 1);
SET @today        = UTC_DATE();
SET @week_end     = UTC_DATE() + INTERVAL 6 DAY;
SET @since        = UTC_TIMESTAMP() - INTERVAL 14 DAY;
SET @tz_offset    = 19800;  -- seconds east of UTC for the viewer's time zone (Asia/Kolkata here)
SET @per_page     = 20;
SET @offset       = 0;
SET @like         = '%report%';

-- =============================================================================
-- A. Authentication path
-- =============================================================================

-- A1. Every authenticated request: load the user and the CURRENT role by primary
--     key, so demotion and deactivation take effect immediately.
--     Index: PRIMARY on users, PRIMARY on roles (both const lookups).
EXPLAIN
SELECT u.id, u.name, u.email, u.password_hash, u.is_active, u.tokens_valid_after,
       u.last_login_at, u.created_at, u.updated_at, r.name AS role
FROM users AS u
JOIN roles AS r ON r.id = u.role_id
WHERE u.id = @typical_user;

-- A2. Login: lookup by e-mail. Index: uq_users_email.
EXPLAIN
SELECT u.id, u.name, u.email, u.password_hash, u.is_active, u.tokens_valid_after, r.name AS role
FROM users AS u
JOIN roles AS r ON r.id = u.role_id
WHERE u.email = 'bulk0100@example.test';

-- A3. "Last active admin" safeguard: lock the active admins inside the
--     transaction that changes a role or deactivates a user. Reading a handful
--     of rows through the index and locking only those.
--     Index: idx_users_role_active (role_id, is_active).
EXPLAIN
SELECT id FROM users WHERE role_id = 1 AND is_active = 1 FOR UPDATE;

-- =============================================================================
-- Q1. A user's task list: optional status filter, newest first, one page
--     Indexes: idx_tasks_user_created (no status filter, ordered, no filesort)
--              idx_tasks_user_status_created (one status, ordered, no filesort)
-- =============================================================================

-- Q1a. Default "All" tab.
EXPLAIN ANALYZE
SELECT t.id, t.user_id, t.title, t.description, t.status, t.priority, t.category,
       t.due_date, t.completed_at, t.created_at, t.updated_at,
       u.name AS owner_name, u.email AS owner_email
FROM tasks AS t
JOIN users AS u ON u.id = t.user_id
WHERE t.user_id = @heavy_user
-- optional: AND t.status IN ('in-progress')
ORDER BY t.created_at DESC, t.id DESC
LIMIT 20 OFFSET 0;

-- Q1b. One status tab.
EXPLAIN ANALYZE
SELECT t.id, t.user_id, t.title, t.description, t.status, t.priority, t.category,
       t.due_date, t.completed_at, t.created_at, t.updated_at,
       u.name AS owner_name, u.email AS owner_email
FROM tasks AS t
JOIN users AS u ON u.id = t.user_id
WHERE t.user_id = @heavy_user
  AND t.status IN ('in-progress')
ORDER BY t.created_at DESC, t.id DESC
LIMIT 20 OFFSET 0;

-- Q1c. Several statuses (?status=todo,in-progress): the one plan with a sort.
--      It sorts only the matching rows of ONE user (bounded by that user's tasks).
EXPLAIN ANALYZE
SELECT t.id, t.user_id, t.title, t.description, t.status, t.priority, t.category,
       t.due_date, t.completed_at, t.created_at, t.updated_at,
       u.name AS owner_name, u.email AS owner_email
FROM tasks AS t
JOIN users AS u ON u.id = t.user_id
WHERE t.user_id = @heavy_user
  AND t.status IN ('todo', 'in-progress')
ORDER BY t.created_at DESC, t.id DESC
LIMIT 20 OFFSET 0;

-- =============================================================================
-- Q2. Admin "all tasks" list joined to the owner
--     Indexes: idx_tasks_created (everyone), idx_tasks_user_* (one owner),
--              PRIMARY on users for the owner join (eq_ref, one lookup per row)
-- =============================================================================

-- Q2a. Everyone, newest first, with a status filter and a text search.
EXPLAIN ANALYZE
SELECT t.id, t.user_id, t.title, t.description, t.status, t.priority, t.category,
       t.due_date, t.completed_at, t.created_at, t.updated_at,
       u.name AS owner_name, u.email AS owner_email
FROM tasks AS t
JOIN users AS u ON u.id = t.user_id
WHERE t.status IN ('todo', 'in-progress')
  AND (t.title LIKE @like ESCAPE '!' OR t.description LIKE @like ESCAPE '!')
ORDER BY t.created_at DESC, t.id DESC
LIMIT 20 OFFSET 0;

-- Q2b. One owner (?owner_id=...): same plan as Q1.
EXPLAIN ANALYZE
SELECT t.id, t.user_id, t.title, t.description, t.status, t.priority, t.category,
       t.due_date, t.completed_at, t.created_at, t.updated_at,
       u.name AS owner_name, u.email AS owner_email
FROM tasks AS t
JOIN users AS u ON u.id = t.user_id
WHERE t.user_id = @heavy_user
  AND t.status IN ('done')
ORDER BY t.created_at DESC, t.id DESC
LIMIT 20 OFFSET 0;

-- Q2c. Known cost: sorting everyone by a column other than created_at has no
--      ordered index, so it scans and sorts. Admin-only (scope=all) and rare.
EXPLAIN ANALYZE
SELECT t.id, t.user_id, t.title, t.status, t.priority, u.name AS owner_name
FROM tasks AS t
JOIN users AS u ON u.id = t.user_id
ORDER BY t.priority DESC, t.id DESC
LIMIT 20 OFFSET 0;

-- =============================================================================
-- Q3. Task counts per user and status (admin users page)
--     Two steps: page the users first, then aggregate only that page. This avoids
--     aggregating every user, or a correlated subquery per row.
--     Index: idx_tasks_user_status_created, covering ("Using index").
-- =============================================================================

-- Step 1: the page of users (a few thousand rows at most, filesort is fine).
EXPLAIN ANALYZE
SELECT u.id, u.name, u.email, r.name AS role, u.is_active, u.created_at, u.last_login_at
FROM users AS u
JOIN roles AS r ON r.id = u.role_id
-- optional: WHERE u.role_id = 2 AND u.is_active = 1 AND (u.name LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!')
ORDER BY u.created_at DESC, u.id DESC
LIMIT 20 OFFSET 0;

-- Step 2: counts for the ids returned by step 1 (a list literal, as PDO binds it).
SELECT GROUP_CONCAT(id) INTO @page_ids
FROM (SELECT id FROM users ORDER BY created_at DESC, id DESC LIMIT 20) AS page;
SET @q3 = CONCAT(
  'EXPLAIN ANALYZE SELECT t.user_id, t.status, COUNT(*) AS n ',
  'FROM tasks AS t WHERE t.user_id IN (', @page_ids, ') ',
  'GROUP BY t.user_id, t.status');
PREPARE q3 FROM @q3;
EXECUTE q3;
DEALLOCATE PREPARE q3;

-- =============================================================================
-- Q4. Status counts under the other list filters (tab badges and list total)
--     Run with the SAME predicates as the list except the status predicate. The
--     list total is the sum of the counts of the selected statuses, so the list
--     needs no separate COUNT(*).
--     Index: idx_tasks_user_status_created, covering when only user_id is given.
-- =============================================================================

-- Q4a. One user, no other filter: index-only.
EXPLAIN ANALYZE
SELECT t.status, COUNT(*) AS n
FROM tasks AS t
WHERE t.user_id = @heavy_user
GROUP BY t.status;

-- Q4b. One user with other filters: reads the user's rows only.
EXPLAIN ANALYZE
SELECT t.status, COUNT(*) AS n
FROM tasks AS t
WHERE t.user_id = @typical_user
  AND t.priority IN ('high', 'urgent')
  AND (t.title LIKE @like ESCAPE '!' OR t.description LIKE @like ESCAPE '!')
GROUP BY t.status;

-- Q4c. Everyone (admin scope=all): an index-only scan of the whole table, the
--      most expensive count. Linear in the number of tasks, admin-only.
EXPLAIN ANALYZE
SELECT t.status, COUNT(*) AS n
FROM tasks AS t
GROUP BY t.status;

-- =============================================================================
-- Q5. Overdue and due-soon tasks, and the stats counters
--     Always evaluated inside one user's rows (or one admin-wide pass), so the
--     user_id indexes are enough and no due_date index is kept (see 0002).
-- =============================================================================

-- Q5a. The list filter ?due=overdue (today and week are the same shape):
--      open tasks whose due date is before today.
EXPLAIN ANALYZE
SELECT t.id, t.user_id, t.title, t.description, t.status, t.priority, t.category,
       t.due_date, t.completed_at, t.created_at, t.updated_at,
       u.name AS owner_name, u.email AS owner_email
FROM tasks AS t
JOIN users AS u ON u.id = t.user_id
WHERE t.user_id = @heavy_user
  AND t.status <> 'done'
  AND t.due_date < @today
-- ?due=today : AND t.due_date = @today
-- ?due=week  : AND t.due_date BETWEEN @today AND @week_end
-- ?due=none  : AND t.due_date IS NULL (any status, no "<> 'done'" predicate)
ORDER BY t.created_at DESC, t.id DESC
LIMIT 20 OFFSET 0;

-- Q5b. GET /api/tasks/stats: ONE conditional-aggregation pass computes the
--      totals, the status and priority breakdowns and the three due counters.
--      Optional scope: WHERE t.user_id = @user_id (omit for admin scope=all).
EXPLAIN ANALYZE
SELECT COUNT(*)                                                       AS total,
       COALESCE(SUM(t.status = 'todo'), 0)                            AS status_todo,
       COALESCE(SUM(t.status = 'in-progress'), 0)                     AS status_in_progress,
       COALESCE(SUM(t.status = 'done'), 0)                            AS status_done,
       COALESCE(SUM(t.priority = 'low'), 0)                           AS priority_low,
       COALESCE(SUM(t.priority = 'medium'), 0)                        AS priority_medium,
       COALESCE(SUM(t.priority = 'high'), 0)                          AS priority_high,
       COALESCE(SUM(t.priority = 'urgent'), 0)                        AS priority_urgent,
       COALESCE(SUM(t.status <> 'done' AND t.due_date < @today), 0)   AS overdue,
       COALESCE(SUM(t.status <> 'done' AND t.due_date = @today), 0)   AS due_today,
       COALESCE(SUM(t.status <> 'done' AND t.due_date BETWEEN @today AND @week_end), 0) AS due_this_week
FROM tasks AS t
WHERE t.user_id = @heavy_user;

-- =============================================================================
-- Q6. Tasks completed per day, last 14 days (one user, or everyone)
--     completed_at is NULL unless status = done (CHECK), so no status predicate
--     is needed. @since is midnight of (today - 13 days) in the viewer's time
--     zone converted to UTC, @tz_offset shifts each timestamp into the viewer's
--     calendar day. The application zero-fills missing days.
--     Index: idx_tasks_completed (completed_at, user_id): a covering range scan
--     over only the last 14 days for the "everyone" variant. The per-user
--     variant uses the user_id prefix of the other indexes, which is cheaper
--     for one user's rows.
-- =============================================================================

-- Q6a. One user.
EXPLAIN ANALYZE
SELECT DATE(t.completed_at + INTERVAL @tz_offset SECOND) AS day, COUNT(*) AS n
FROM tasks AS t
WHERE t.user_id = @typical_user
  AND t.completed_at >= @since
GROUP BY day;

-- Q6b. Everyone (admin scope=all).
EXPLAIN ANALYZE
SELECT DATE(t.completed_at + INTERVAL @tz_offset SECOND) AS day, COUNT(*) AS n
FROM tasks AS t
WHERE t.completed_at >= @since
GROUP BY day;

-- =============================================================================
-- Q7. Refresh tokens
-- =============================================================================

-- Q7a. Lookup on every refresh. Index: uq_refresh_tokens_hash (const).
EXPLAIN
SELECT id, user_id, family_id, expires_at, family_expires_at, rotated_at, revoked_at
FROM refresh_tokens
WHERE token_hash = SHA2('example-token', 256);

-- Q7b. Reuse detection revokes the whole family. Index: idx_refresh_tokens_user_family.
EXPLAIN
UPDATE refresh_tokens SET revoked_at = UTC_TIMESTAMP()
WHERE user_id = @typical_user AND family_id = MD5('example-family') AND revoked_at IS NULL;

-- Q7c. Logout-all / password change / deactivation revoke every token of a user.
--      Index: idx_refresh_tokens_user_family (leftmost column user_id).
EXPLAIN
UPDATE refresh_tokens SET revoked_at = UTC_TIMESTAMP()
WHERE user_id = @typical_user AND revoked_at IS NULL;

-- Q7d. Purge (tokens:purge). Index: idx_refresh_tokens_expires. When most rows
--      qualify the optimizer correctly prefers a scan, in production only the
--      recently expired sliver matches and the index confines the delete to it.
EXPLAIN
DELETE FROM refresh_tokens WHERE expires_at < UTC_TIMESTAMP() - INTERVAL 1 DAY;

-- =============================================================================
-- Q8. Audit log, newest first, with optional filters
--     Indexes: idx_audit_logs_created (no filter / date range),
--              idx_audit_logs_actor_created (actor filter).
--     Filters on action / entity_type walk idx_audit_logs_created newest first
--     and stop after one page (see 0004 for why they have no index).
-- =============================================================================

-- Q8a. No filter.
EXPLAIN ANALYZE
SELECT a.id, a.actor_id, u.name AS actor_name, u.email AS actor_email, a.action,
       a.entity_type, a.entity_id, a.before_data, a.after_data, a.metadata,
       a.ip, a.user_agent, a.request_id, a.created_at
FROM audit_logs AS a
LEFT JOIN users AS u ON u.id = a.actor_id
ORDER BY a.created_at DESC, a.id DESC
LIMIT 20 OFFSET 0;

-- Q8b. Actor and date range (to is exclusive here: the application converts an
--      inclusive date-only "to" into the next midnight).
EXPLAIN ANALYZE
SELECT a.id, a.actor_id, u.name AS actor_name, u.email AS actor_email, a.action,
       a.entity_type, a.entity_id, a.before_data, a.after_data, a.metadata,
       a.ip, a.user_agent, a.request_id, a.created_at
FROM audit_logs AS a
LEFT JOIN users AS u ON u.id = a.actor_id
WHERE a.actor_id = @admin
  AND a.created_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY
  AND a.created_at <  UTC_TIMESTAMP()
ORDER BY a.created_at DESC, a.id DESC
LIMIT 20 OFFSET 0;

-- Q8c. Action filter.
EXPLAIN ANALYZE
SELECT a.id, a.actor_id, u.name AS actor_name, u.email AS actor_email, a.action,
       a.entity_type, a.entity_id, a.before_data, a.after_data, a.metadata,
       a.ip, a.user_agent, a.request_id, a.created_at
FROM audit_logs AS a
LEFT JOIN users AS u ON u.id = a.actor_id
WHERE a.action = 'task.deleted'
ORDER BY a.created_at DESC, a.id DESC
LIMIT 20 OFFSET 0;

-- Q8d. Total for the pagination meta (same predicates, no ORDER BY / LIMIT).
EXPLAIN ANALYZE
SELECT COUNT(*) AS total FROM audit_logs AS a WHERE a.actor_id = @admin;
