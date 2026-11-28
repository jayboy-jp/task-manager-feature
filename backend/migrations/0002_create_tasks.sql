-- =============================================================================
-- 0002_create_tasks.sql
--
-- The tasks table and the index set that serves the queries the application
-- really runs. The queries are numbered Q1..Q8 and written out in
-- docs/queries.sql. EXPLAIN evidence for them is in docs/database.md.
--
-- Q1  A user's task list: optional status filter, newest first, LIMIT/OFFSET.
-- Q2  Admin "all tasks" list joined to the owner (name, email), with status,
--     owner and text-search filters, same default order.
-- Q3  Task counts per user and status (admin users page).
-- Q4  Status counts for one user (or everyone) under the other list filters.
--     They drive the tab badges and give the list total without a second COUNT.
-- Q5  Overdue / due-soon tasks and the stats card counters.
-- Q6  Tasks completed per day for the last 14 days (one user, or everyone).
-- (Q7 refresh tokens is in 0003, Q8 audit log is in 0004.)
--
-- Column design
--   * status, priority and category are ENUMs. They are stored in 1 byte, the
--     database rejects any other value, and ORDER BY priority sorts by the
--     declaration order below (low < medium < high < urgent) which is exactly
--     the business order. A varchar would sort alphabetically
--     (high, low, medium, urgent), which is wrong. The cost is that adding a
--     value needs an ALTER, which MySQL performs instantly when the value is
--     appended at the end of the list.
--   * description is TEXT with a CHECK for the 5000 character limit (TEXT has
--     no length of its own). InnoDB's DYNAMIC row format keeps long TEXT values
--     off-page, which keeps the clustered rows that the list queries read
--     compact.
--   * due_date is a DATE (a calendar day, no time zone). completed_at is a
--     UTC DATETIME.
--   * chk_tasks_completed_at makes the invariant "completed_at is set if and
--     only if status is done" a database guarantee instead of a convention.
--     The application sets and clears completed_at when the status changes.
--
-- Foreign key
--   * user_id -> users(id) ON DELETE CASCADE: tasks are personal data owned by
--     the user, so removing a user (an operator action, there is no API for it)
--     removes their tasks rather than leaving orphans or blocking the delete.
--     ON UPDATE CASCADE is the conventional companion (ids never change).
--
-- Indexes (every index is justified, MySQL also appends the primary key to every
-- secondary index entry, so (user_id, created_at) already ends in id)
--
--   idx_tasks_user_status_created (user_id, status, created_at, id)
--     * Q3 and Q4 (its main job): GROUP BY user_id, status is answered from the
--       index alone (EXPLAIN shows "Covering index"), counting entries without
--       touching table rows. Measured on 200,000 tasks: Q3 for a page of 20 users
--       6 ms against 40 ms without it, Q4 for the heaviest user 0.9 ms against
--       7 ms.
--     * Q1 with ONE status: equality on user_id and status, then the rows are
--       already in (created_at, id) order, read backwards for DESC, so there is
--       no filesort and LIMIT stops after one page. This matters most for rare
--       statuses, for common ones the ordered index below is nearly as fast.
--     * It is also the foreign key index for user_id (leftmost column), so no
--       separate user_id index exists.
--
--   idx_tasks_user_created (user_id, created_at, id)
--     * Q1 without a status filter (the default "All" tab, the most frequent
--       request): equality on user_id, rows already ordered, no filesort.
--       For a user with a few hundred tasks the optimizer may equally choose the
--       four-column index above and sort them (about 0.3 ms). For a heavy user
--       this index wins clearly (0.08 ms against 2.7 ms) and it stops the
--       planner from walking idx_tasks_created and filtering by owner.
--     * Q2 when the admin filters by one owner (same shape as Q1).
--
--   idx_tasks_created (created_at, id)
--     * Q2 for the admin "everyone" list without an owner filter: newest first
--       straight off the index, LIMIT reads 20 entries instead of sorting every
--       task (0.13 ms against 199 ms without it at 200,000 tasks). Status and
--       search filters stay cheap on top of it because a page of matches is found
--       within a few hundred entries.
--
--   idx_tasks_completed (completed_at, user_id)
--     * Q6: a range scan over only the last 14 days of completions. The index
--       is covering (user_id is the second column), so the "everyone" chart
--       reads no table rows at all (8 ms against 51 ms for a table scan). NULLs
--       (open tasks) are not in the range, so only completed tasks are touched.
--       The per-user chart uses the user_id prefix of the indexes above, which is
--       cheaper for one user's rows.
--
-- Candidate indexes rejected
--   * (status) or (priority): three or four distinct values, the optimizer would
--     never choose them over a user_id range, and every status change would
--     rewrite them.
--   * (user_id, status, due_date) or (user_id, due_date) for Q5: Q5 always runs
--     inside one user's rows, which the user_id prefix of the indexes above
--     already isolates (tens to a few thousand rows). Measured on 200,000 tasks,
--     the overdue list of the heaviest user (2,920 tasks) takes about 0.5 ms and
--     the single-pass stats aggregate about 9 ms, a typical user's about 0.35 ms.
--     An extra index would be maintained on every insert and status change for no
--     measurable gain. The admin "everyone" aggregate is one table scan (about
--     0.2 s at 200,000 tasks), acceptable for an admin-only screen. Revisit with
--     a (status, due_date) index if that global count ever becomes hot.
--   * (status, created_at, id) for the admin list with a status filter: not
--     needed, idx_tasks_created finds a page quickly for every status.
--   * (priority, id) / (updated_at, id) / (due_date, id) for ORDER BY on those
--     columns across everyone: those sorts are rare and admin-only, per-user
--     sorts operate on one user's rows. Only the default order is indexed.
--   * FULLTEXT (title, description): search is a LIKE '%term%' with escaped
--     wildcards on purpose. A FULLTEXT index tokenizes words, applies stop
--     words and minimum token sizes, and would change what users can find.
--     Search runs inside the owner's rows, or is an admin-only scan.
--   * Descending index definitions (created_at DESC): InnoDB reads an ascending
--     index backwards at the same speed for these access patterns.
-- =============================================================================

CREATE TABLE IF NOT EXISTS tasks (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      BIGINT UNSIGNED NOT NULL COMMENT 'Owner, FK users.id',
  title        VARCHAR(200)    NOT NULL,
  description  TEXT            NULL     DEFAULT NULL COMMENT 'At most 5000 characters (CHECK)',
  status       ENUM('todo', 'in-progress', 'done')              NOT NULL DEFAULT 'todo',
  priority     ENUM('low', 'medium', 'high', 'urgent')          NOT NULL DEFAULT 'medium' COMMENT 'Declared in ascending business order, so ORDER BY priority is meaningful',
  category     ENUM('work', 'personal', 'study', 'health', 'finance', 'home', 'other') NULL DEFAULT NULL,
  due_date     DATE            NULL     DEFAULT NULL COMMENT 'Calendar day, no time zone',
  completed_at DATETIME        NULL     DEFAULT NULL COMMENT 'UTC. Set when status becomes done, cleared when it leaves done',
  created_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC',
  updated_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'UTC',
  PRIMARY KEY (id),
  KEY idx_tasks_user_status_created (user_id, status, created_at, id),
  KEY idx_tasks_user_created (user_id, created_at, id),
  KEY idx_tasks_created (created_at, id),
  KEY idx_tasks_completed (completed_at, user_id),
  CONSTRAINT fk_tasks_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT chk_tasks_title_not_blank CHECK (CHAR_LENGTH(TRIM(title)) > 0),
  CONSTRAINT chk_tasks_description_length CHECK (description IS NULL OR CHAR_LENGTH(description) <= 5000),
  CONSTRAINT chk_tasks_completed_at CHECK ((status = 'done') = (completed_at IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='Tasks, each owned by exactly one user';
