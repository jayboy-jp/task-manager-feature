-- =============================================================================
-- 0006_add_tasks_status_created_index.sql
--
-- Additive index found by measuring docs/queries.sql on the 200,000-task perf
-- data set (docs/database.md, tuning journal entry 1).
--
-- The admin "all tasks" list filtered to ONE status and ordered newest first
-- walked idx_tasks_created backwards and tested the status of every row until
-- it had a page. That is instant for page 1 while the status is common, but it
-- reads (and joins to users) every skipped row of the wrong status for a deep
-- page: OFFSET 20000 on "todo" took 115 ms, "in-progress" at OFFSET 10000 took
-- 96 ms. With (status, created_at, id) only rows of the wanted status are read:
-- 56 ms for both. The "count everyone by status" scan (Q4c) also becomes a
-- streaming GROUP BY over a smaller covering index instead of a temporary
-- table: 190 ms -> 48 ms. A status that is rare in production would no longer
-- walk the whole table either.
--
-- Cost: about 4.5 MB per 200,000 rows and one more index entry per task insert
-- and per change of status or created_at. Tasks are read far more than written.
-- Measured and rejected alternatives are listed in docs/database.md.
-- =============================================================================

ALTER TABLE tasks
  ADD KEY idx_tasks_status_created (status, created_at, id);
