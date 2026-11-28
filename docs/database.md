# Database design and query optimization (Task 3)

MySQL 8.4 (written to work on 8.0.16 or newer), InnoDB, `utf8mb4` / `utf8mb4_0900_ai_ci`, every timestamp in UTC.

* Schema: [`backend/migrations/0001` to `0006`](../backend/migrations), applied by `php bin/console migrate`.
  Every table, constraint and index is explained in a comment in the file that creates it.
* Queries: [`docs/queries.sql`](queries.sql), the exact statements the repositories run, each with `EXPLAIN`. It is a
  runnable script.
* Data: `php bin/console seed:bulk` (2,000 users, 200,000 tasks, 20,000 audit rows), or the plain-SQL twin
  [`backend/database/perf/seed_bulk.sql`](../backend/database/perf/README.md).
* This document: the reasoning, the **measured** plans, what was tried and rejected, and the honest limits. Every
  plan and every timing below was captured from a real run on the data described in section 7.1, nothing is
  estimated. The rest of the document (sections 1 to 4) is design; sections 5 to 9 are evidence.

## 1. Entity relationship diagram

```mermaid
erDiagram
    roles ||--o{ users : "role_id (RESTRICT)"
    users ||--o{ tasks : "user_id (CASCADE)"
    users ||--o{ refresh_tokens : "user_id (CASCADE)"
    users ||--o{ password_reset_tokens : "user_id (CASCADE)"
    users |o--o{ audit_logs : "actor_id (SET NULL)"

    roles {
        tinyint id PK "1 admin, 2 user"
        varchar name UK
        varchar description
    }
    users {
        bigint id PK
        tinyint role_id FK "default 2"
        varchar name
        varchar email UK "lower-cased, 254"
        varchar password_hash "Argon2id"
        tinyint is_active
        datetime tokens_valid_after "NULL"
        datetime last_login_at "NULL"
        datetime created_at
        datetime updated_at
    }
    tasks {
        bigint id PK
        bigint user_id FK
        varchar title "200"
        text description "NULL, max 5000"
        enum status "todo, in-progress, done"
        enum priority "low..urgent"
        enum category "NULL"
        date due_date "NULL"
        datetime completed_at "NULL iff not done"
        datetime created_at
        datetime updated_at
    }
    refresh_tokens {
        bigint id PK
        bigint user_id FK
        char family_id "ascii_bin 32"
        char token_hash UK "SHA-256 hex"
        datetime expires_at
        datetime family_expires_at
        datetime rotated_at "NULL"
        datetime revoked_at "NULL"
    }
    password_reset_tokens {
        bigint id PK
        bigint user_id FK
        char token_hash UK
        datetime expires_at
        datetime used_at "NULL"
    }
    audit_logs {
        bigint id PK
        bigint actor_id FK "NULL"
        varchar action "dotted event name"
        varchar entity_type
        bigint entity_id "NULL"
        json before_data "NULL"
        json after_data "NULL"
        json metadata "NULL"
        datetime created_at
    }
    rate_limits {
        varchar bucket PK
        char subject_hash PK
        int window_start PK
        int hits
    }
```

`rate_limits` has no relationships on purpose: it is a counter table keyed by a hashed subject (IP, IP+e-mail, user id).

## 2. Tables, constraints and why

| Table | Key decisions |
|---|---|
| `roles` | Lookup with fixed ids (1 admin, 2 user), seeded by the migration itself. A table instead of an ENUM on `users` so a role can carry a description and a future permission set without `ALTER`ing the biggest table. |
| `users` | `email` is `UNIQUE` on a case-insensitive collation: the database, not the application, prevents duplicate registrations even under a race. `role_id` **defaults to 2** so a forgotten column can never create an administrator. `is_active` is a soft switch (deactivating keeps tasks and the audit trail). `tokens_valid_after` makes "log out everywhere", password change and deactivation take effect immediately: every access token carries `iat` and is rejected when older than this instant. CHECKs reject blank names and e-mails and non-boolean `is_active`. |
| `tasks` | Three ENUMs (`status`, `priority`, `category`), `due_date` as a `DATE` (a calendar day, no time zone), `completed_at` as a UTC `DATETIME`. `chk_tasks_completed_at` makes "`completed_at` is set if and only if `status = 'done'`" a database guarantee. `description` is `TEXT` with a 5,000 character CHECK (TEXT has no length of its own); InnoDB keeps long values off-page, so the clustered rows the list queries scan stay compact. |
| `refresh_tokens` | Only the SHA-256 of the secret is stored (a leaked table cannot be replayed). `family_id` groups every rotation of one login so reuse of a rotated token revokes the whole family. `expires_at <= family_expires_at` (CHECK) means a sliding expiry can never extend the absolute session cap. Hash columns are `ascii_bin` so the unique index is small and comparisons are exact. |
| `password_reset_tokens` | Same hashing, single use (`used_at`), `expires_at > created_at` CHECK. |
| `audit_logs` | Append-only. `action` is a `VARCHAR`, not an ENUM, so the audited event set can grow without DDL (the valid values are the cases of `App\Domain\AuditAction`). `before_data`/`after_data` hold only the changed fields (a full snapshot for deletes) as JSON. `ip` is `VARCHAR(45)`, the longest textual IPv6 address. |
| `rate_limits` | Fixed-window counters, one atomic `INSERT ... ON DUPLICATE KEY UPDATE` per check, so the API needs no Redis. Primary key `(bucket, subject_hash, window_start)` is the only lookup path. |

### 2.1 Foreign keys: ON DELETE / ON UPDATE

| Foreign key | ON DELETE | Reason |
|---|---|---|
| `users.role_id` -> `roles.id` | `RESTRICT` | A role that is still assigned can never be deleted. |
| `tasks.user_id` -> `users.id` | `CASCADE` | Tasks are personal data owned by one user. Deleting a user (an operator action, there is no API for it) removes the tasks instead of leaving orphans or blocking the delete. |
| `refresh_tokens.user_id`, `password_reset_tokens.user_id` | `CASCADE` | Credentials are worthless without the account. |
| `audit_logs.actor_id` -> `users.id` | `SET NULL` | The log must outlive the account that produced it, and some events (a lockout) have no actor at all, so the column is nullable. |
| all | `ON UPDATE CASCADE` | The conventional companion; ids never change in practice. |

Users are normally *deactivated*, never deleted, which is what keeps the audit trail and the tasks intact.

### 2.2 Charset, collation and ENUMs

* `utf8mb4` everywhere (real UTF-8, emoji safe) with `utf8mb4_0900_ai_ci`: accent- and case-insensitive, so
  `LIKE` search finds `Cafe` for `café` and the e-mail unique key rejects `A@x.com` after `a@x.com`. The application
  also lower-cases e-mails, the collation is the safety net.
* Token hashes and `family_id` are `ascii_bin`: they are hex strings compared exactly, and one byte per character
  keeps the unique index at 64 bytes instead of 256.
* ENUM versus lookup table versus `VARCHAR` for `status`/`priority`/`category`: an ENUM is 1 byte, rejects invalid
  values in the database, and **sorts by declaration order**, so `ORDER BY priority` is `low < medium < high < urgent`
  (a `VARCHAR` sorts alphabetically: high, low, medium, urgent, which is wrong). The price is that adding a value needs
  an `ALTER`, instant when the value is appended at the end. The sets are closed business vocabularies mirrored by PHP
  enums, so an ENUM is the right trade; `audit_logs.action` is the opposite case (open set), hence `VARCHAR`.
* All times are stored in UTC (the connection sets `time_zone = '+00:00'`); `due_date` is a plain `DATE`, and the
  "per-day" statistics shift timestamps by the viewer's offset in the query (Q6).

## 3. Index catalogue

Index sizes are measured (`mysql.innodb_index_stats`) on 200,000 tasks; the clustered `PRIMARY` of `tasks` is
24.6 MB for comparison. MySQL appends the primary key to every secondary index entry, so `(user_id, created_at)`
already ends in `id`.

| Index | Columns | Size | Serves (query) | Evidence |
|---|---|---|---|---|
| `tasks.PRIMARY` | `id` | 24.6 MB | clustered rows; join target from `audit_logs.entity_id`, owner lookups | |
| `idx_tasks_user_status_created` | `user_id, status, created_at, id` | 9.5 MB | **Q1b** one status tab (equality on user and status, rows come out ordered, `LIMIT` stops after a page); **Q3/Q4** `GROUP BY user_id, status` from the index alone ("Covering index"); the FK index for `user_id` | §5.2, §5.4, §5.5, §6.4 |
| `idx_tasks_user_created` | `user_id, created_at, id` | 9.5 MB | **Q1a** the default "All" tab, the most frequent request: no sort at all; Q2b owner filter; Q5a lists | §5.2, §6.4 |
| `idx_tasks_created` | `created_at, id` | 4.5 MB | **Q2a** admin "everyone" list: newest first straight off the index, filters are applied while walking and a page is found within a few hundred entries | §5.3, §6.4 |
| `idx_tasks_status_created` (migration 0006) | `status, created_at, id` | 4.5 MB | deep pages of the admin list filtered by one status, and the "count everyone by status" scan (Q4c) | §6.1 |
| `idx_tasks_completed` | `completed_at, user_id` | 8.5 MB | **Q6b** completions per day for everyone: a covering range scan over only the last 14 days | §5.7, §6.4 |
| `users.PRIMARY` | `id` | 0.4 MB | **A1** every authenticated request (`const`), every owner join (`eq_ref`) | §5.1 |
| `uq_users_email` | `email` | 0.1 MB | **A2** login lookup and duplicate protection | §5.1 |
| `idx_users_role_active` | `role_id, is_active` | 0.1 MB | **A3** "last active admin" lock (covering), the admin user filter, and the FK on `role_id` (so no separate `role_id` index exists) | §5.1 |
| `uq_refresh_tokens_hash` | `token_hash` | | **Q7a** lookup on every refresh | §5.8 |
| `idx_refresh_tokens_user_family` | `user_id, family_id` | | **Q7b/Q7c** revoke a family or all tokens of a user; FK index | §5.8 |
| `idx_refresh_tokens_expires` | `expires_at` | | **Q7d** purge turns into a range delete when only an expired sliver qualifies | §5.8 |
| `uq_password_reset_tokens_hash`, `idx_password_reset_tokens_user`, `idx_password_reset_tokens_expires` | | | token lookup, "invalidate this user's older tokens", purge | |
| `idx_audit_logs_created` | `created_at, id` | 0.4 MB | **Q8a** unfiltered / date-range list newest first, and every filter that is not the actor (the walk stops after one page) | §5.9 |
| `idx_audit_logs_actor_created` | `actor_id, created_at, id` | 1.5 MB | **Q8b/Q8d** "what did this admin do"; FK index | §5.9 |
| `rate_limits.PRIMARY`, `idx_rate_limits_window` | `(bucket, subject_hash, window_start)`, `window_start` | | the single upsert lookup; the purge | |

Why composite indexes put `id` last: it makes the sort key unique, which is what makes pagination deterministic (the
repositories always `ORDER BY ..., id`), and because InnoDB stores the primary key in every secondary entry it costs
nothing.

Rule of thumb used throughout: equality columns first (`user_id`, `status`), then the sort column (`created_at`), so
the index delivers rows already ordered and `LIMIT` can stop early.

## 4. Test data and environment

### 4.1 The data set

`php bin/console seed:bulk` (class `App\Database\Seed\BulkSeeder`, plain-SQL twin `backend/database/perf/seed_bulk.sql`)
loads the default volume in about 10 seconds: set-based `INSERT ... SELECT` over a recursive counter, 1,000 rows per
statement, deterministic (every random-looking value is `CRC32(seed, salt, row number)`). It refuses to run in
production. Distributions are deliberately uneven, because uniform data hides every interesting plan:

| What | Measured in `tm_perf` |
|---|---|
| Rows | 2,003 users (3 admins), 200,000 tasks, 20,000 audit rows |
| Tasks per user | skewed (`rank = users * rand^1.8`): heaviest user **2,909** tasks (id 7), minimum 38, average **100**; "typical user" (id 297) has 110 |
| Status | todo 69,843 (35 %), in-progress 40,063 (20 %), done 90,094 (45 %) |
| Open and overdue | 68,259 open tasks are overdue (the synthetic backlog is neglected on purpose), 60,094 tasks have no due date |
| Dates | `created_at` over the last 365 days; `completed_at` between creation and now |
| Table sizes | `tasks` 24.6 MB data + 32.1 MB indexes, `audit_logs` 4.5 MB + 1.9 MB, `users` 0.4 MB + 0.2 MB |
| Refresh tokens | 50,000 rows added by hand for Q7 (a third revoked, about half expired) |

### 4.2 Environment caveat (read before quoting any number)

The server is a MySQL 8.4.13 container capped at **640 MB RAM with a 96 MB InnoDB buffer pool**, sharing a laptop with
other work. The data (about 60 MB) fits in the buffer pool, so the numbers below are *warm-cache, small-machine*
numbers. Treat them as **relative**: the ratio between two plans (0.08 ms against 100 ms, a sort against an index walk,
rows read against rows returned) is the evidence, the absolute milliseconds are not a benchmark. The first execution
after other tables evicted pages is slower (for example Q1c took 50 ms cold and 4 ms warm); the catalogue shows the
second, warm run of `docs/queries.sql`. Row estimates in the plans come from `ANALYZE TABLE` run by the seeder.

`EXPLAIN ANALYZE` plans are printed as MySQL emits them. Lines longer than 220 characters (long `index condition`
tails) are cut with `...`; nothing else is edited. Plain `EXPLAIN` is used for `UPDATE`/`DELETE`, which
`EXPLAIN ANALYZE` cannot run.

## 5. The query catalogue (real plans)

The statement text is in [`docs/queries.sql`](queries.sql) under the same label. `@heavy_user` = id 7 (2,909 tasks),
`@typical_user` = id 297 (110 tasks). How to read a plan: indentation is nesting, the innermost line runs first;
`actual time=a..b` is milliseconds to the first and to the last row, `rows=` is rows actually produced, `loops=` how many
times the node ran. **Reading a plan means comparing the rows each node reads with the rows the query returns.**

### 5.1 Authentication path

`A1` (every authenticated request, user and role by primary key) and `A2` (login by e-mail):

```
id select_type table type possible_keys key key_len ref rows Extra
1 SIMPLE u const PRIMARY,idx_users_role_active PRIMARY 8 const 1 NULL
1 SIMPLE r const PRIMARY PRIMARY 1 const 1 NULL
id select_type table type possible_keys key key_len ref rows Extra
1 SIMPLE u const uq_users_email,idx_users_role_active uq_users_email 1018 const 1 NULL
1 SIMPLE r const PRIMARY PRIMARY 1 const 1 NULL
```

All four lookups are `const`: resolved at plan time through a unique key, one row each. Nothing to tune.

`A3`, the "last active admin" lock (`SELECT id FROM users WHERE role_id = 1 AND is_active = 1 FOR UPDATE`):

```
id select_type table type possible_keys key key_len ref rows Extra
1 SIMPLE users ref idx_users_role_active idx_users_role_active 2 const,const 3 Using index
```

A covering lookup in `idx_users_role_active` that finds the 3 admins among 2,003 users and locks only those index
entries (so two concurrent demotions serialise, and nothing else is blocked).

### 5.2 Q1, a user's task list (the hot path)

**Q1a**, default "All" tab, heaviest user, newest first, page 1:

```
-> Limit: 20 row(s)  (cost=1018 rows=20) (actual time=0.0169..0.0811 rows=20 loops=1)
    -> Index range scan on t using idx_tasks_user_created over (user_id = 7) (reverse), with index condition: (t.user_id = <cache>((@heavy_user)))  (cost=1018 rows=2909) (actual time=0.0156..0.0783 rows=20 loops=1)
```

`Index range scan ... (reverse)` on `idx_tasks_user_created`: the rows of user 7 are already in `(created_at, id)`
order, MySQL walks the index backwards and the `Limit` node stops after **20 rows** (`rows=20`), although the user owns
2,909. No sort node, 0.08 ms. This is what the index is for: the work is constant no matter how many tasks the user
has.

**Q1b**, one status tab:

```
-> Limit: 20 row(s)  (cost=519 rows=20) (actual time=0.0237..0.0825 rows=20 loops=1)
    -> Filter: (t.`status` = 'in-progress')  (cost=519 rows=1482) (actual time=0.0231..0.0803 rows=20 loops=1)
        -> Index lookup on t using idx_tasks_user_status_created (user_id=(@heavy_user), status='in-progress') (reverse)  (cost=519 rows=1482) (actual time=0.0218..0.074 rows=20 loops=1)
```

Equality on `(user_id, status)` in `idx_tasks_user_status_created`, rows already ordered, 20 rows read, 0.08 ms.

**Q1c**, several statuses (`?status=todo,in-progress`), the one shape that sorts:

```
-> Limit: 20 row(s)  (cost=672 rows=20) (actual time=4.07..4.07 rows=20 loops=1)
    -> Sort: t.created_at DESC, t.id DESC, limit input to 20 row(s) per chunk  (cost=672 rows=1492) (actual time=4.07..4.07 rows=20 loops=1)
        -> Index range scan on t using idx_tasks_user_status_created over (user_id = 7 AND status = 'todo') OR (user_id = 7 AND status = 'in-progress'), with index condition: ((t.user_id = <cache>((@heavy_user))) and ...
```

`status IN (a, b)` is two index ranges, and rows from two ranges are not globally ordered, so MySQL reads the 1,492
matching rows of this one user and sorts them (`Sort ... limit input to 20 row(s) per chunk` keeps only a 20-row
heap). The cost is bounded by that user's own task count: 4 ms for the heaviest user (50 ms the first, cold time), far
less for the typical one. It is accepted because the UI's status tabs are single-status, so this shape only comes from
hand-written URLs.

### 5.3 Q2, the admin "all tasks" list

**Q2a**, everyone, two statuses and a text search, joined to the owner:

```
-> Limit: 20 row(s)  (cost=9383 rows=4.14) (actual time=0.168..1.07 rows=20 loops=1)
    -> Nested loop inner join  (cost=9383 rows=4.14) (actual time=0.167..1.07 rows=20 loops=1)
        -> Filter: ((t.`status` in ('todo','in-progress')) and ((t.title like <cache>((@`like`)) escape '!') or (t.`description` like <cache>((@`like`)) escape '!')))  (cost=0.272 rows=4.14) (actual time=0.162..1.02 r...
            -> Index scan on t using idx_tasks_created (reverse)  (cost=0.272 rows=22) (actual time=0.0101..0.734 rows=390 loops=1)
        -> Single-row index lookup on u using PRIMARY (id=t.user_id)  (cost=0.25 rows=1) (actual time=0.0023..0.00233 rows=1 loops=20)
```

`idx_tasks_created` is walked backwards; each row is tested against the filters and only the survivors are joined to
`users` (`eq_ref`-style single-row primary-key lookup, `loops=20`). `rows=390` entries were read to find 20 matches
(the common term "report" matches about 5 %). **This is the plan whose cost depends on how rare the filter is**: for a
term that matches nothing the walk visits all 200,000 rows (371 ms, section 6.3). That is the honest limit of
`LIKE '%term%'`.

**Q2b**, admin filtered to one owner: the same plan as Q1 (`idx_tasks_user_status_created`, no sort):

```
-> Limit: 20 row(s)  (cost=496 rows=20) (actual time=0.0114..0.0671 rows=20 loops=1)
    -> Filter: (t.`status` = 'done')  (cost=496 rows=1417) (actual time=0.011..0.0655 rows=20 loops=1)
        -> Index lookup on t using idx_tasks_user_status_created (user_id=(@heavy_user), status='done') (reverse)  (cost=496 rows=1417) (actual time=0.0101..0.0615 rows=20 loops=1)
```

**Q2c**, the known cost: everyone sorted by a column with no ordered index (`priority`):

```
-> Limit: 20 row(s)  (cost=90213 rows=20) (actual time=100..100 rows=20 loops=1)
    -> Nested loop inner join  (cost=90213 rows=199600) (actual time=100..100 rows=20 loops=1)
        -> Sort: t.priority DESC, t.id DESC  (cost=20353 rows=199600) (actual time=100..100 rows=20 loops=1)
            -> Table scan on t  (cost=20353 rows=199600) (actual time=0.0384..46.1 rows=200000 loops=1)
        -> Single-row index lookup on u using PRIMARY (id=t.user_id)  (cost=0.25 rows=1) (actual time=0.00209..0.00212 rows=1 loops=20)
```

A full table scan of 200,000 rows and a sort that keeps the top 20 (about 100 ms). It is admin-only, rare and linear;
section 6.5 measures the index that would fix it and explains why it is not added.

### 5.4 Q3, task counts per user for the admin users page

The page of users first (a few thousand rows at most, a sort of 2,003 rows takes about 1 ms):

```
-> Limit: 20 row(s)  (cost=883 rows=20) (actual time=1.07..1.07 rows=20 loops=1)
    -> Nested loop inner join  (cost=883 rows=1947) (actual time=1.06..1.07 rows=20 loops=1)
        -> Sort: u.created_at DESC, u.id DESC  (cost=201 rows=1947) (actual time=1.06..1.06 rows=20 loops=1)
            -> Table scan on u  (cost=201 rows=1947) (actual time=0.0202..0.621 rows=2003 loops=1)
        -> Single-row index lookup on r using PRIMARY (id=u.role_id)  (cost=0.25 rows=1) (actual time=328e-6..351e-6 rows=1 loops=20)
```

then the counts for only the 20 ids on the page:

```
-> Group aggregate: count(0)  (cost=392 rows=1301) (actual time=0.0214..0.544 rows=53 loops=1)
    -> Filter: (t.user_id in (2000,1979,1900,1879,1804,1728,1704,1628,1604,1528,1504,1428,1332,1304,1232,1132,1032,962,862,713))  (cost=262 rows=1301) (actual time=0.0164..0.402 rows=1301 loops=1)
        -> Covering index range scan on t using idx_tasks_user_status_created over (user_id = 713) OR (user_id = 862) OR (18 more)  (cost=262 rows=1301) (actual time=0.0153..0.311 rows=1301 loops=1)
```

`Covering index range scan ... over (user_id = 713) OR (user_id = 862) OR (18 more)`: 1,301 index entries for 20
users, no table rows touched (a covering scan never reads the clustered row), 0.5 ms. The alternative shape, aggregating
**every** user and then paging, takes 83 ms (section 6.7).

### 5.5 Q4, status counts (tab badges and the list total)

**Q4a**, one user, no other filter: index-only.

```
-> Group aggregate: count(0)  (cost=585 rows=2) (actual time=0.0312..0.889 rows=3 loops=1)
    -> Covering index lookup on t using idx_tasks_user_status_created (user_id=(@heavy_user))  (cost=294 rows=2909) (actual time=0.0262..0.528 rows=2909 loops=1)
```

**Q4b**, one user with other filters (priority and a search): reads that user's 110 rows and filters.

```
-> Group aggregate: count(0)  (cost=29.8 rows=2) (actual time=0.272..0.272 rows=0 loops=1)
    -> Filter: ((t.priority in ('high','urgent')) and ((t.title like <cache>((@`like`)) escape '!') or (t.`description` like <cache>((@`like`)) escape '!')))  (cost=28.7 rows=11.5) (actual time=0.271..0.271 rows=0 loo...
        -> Index lookup on t using idx_tasks_user_status_created (user_id=(@typical_user))  (cost=28.7 rows=110) (actual time=0.00945..0.257 rows=110 loops=1)
```

**Q4c**, everyone (admin scope `all`), the most expensive count:

```
-> Group aggregate: count(0)  (cost=40313 rows=2) (actual time=15.9..66.2 rows=3 loops=1)
    -> Covering index scan on t using idx_tasks_status_created  (cost=20353 rows=199600) (actual time=0.0164..38.1 rows=200000 loops=1)
```

An index-only scan of the whole table, linear in the number of tasks. After migration 0006 it streams through
`idx_tasks_status_created` (already ordered by status, so a `Group aggregate` without a temporary table); before, it
used a temporary table (section 6.1). Roughly 50 to 65 ms for 200,000 rows on this machine. Because the list total is
the sum of the selected status counts, the list needs **no separate `COUNT(*)`**: one grouped query serves the badges
and the pagination `meta.total`.

### 5.6 Q5, overdue / due-soon and the stats card

**Q5a**, `?due=overdue` for the heaviest user:

```
-> Limit: 20 row(s)  (cost=792 rows=20) (actual time=0.75..0.806 rows=20 loops=1)
    -> Filter: ((t.`status` <> 'done') and (t.due_date < <cache>((@today))))  (cost=792 rows=646) (actual time=0.749..0.804 rows=20 loops=1)
        -> Index range scan on t using idx_tasks_user_created over (user_id = 7) (reverse), with index condition: (t.user_id = <cache>((@heavy_user)))  (cost=792 rows=2909) (actual time=0.0116..0.734 rows=305 loops=1)
```

The user's rows are walked newest first and filtered; 305 entries were read to find 20 overdue tasks. The predicate is
selective only *within one user's rows*, so no `due_date` index is kept (section 7).

**Q5b**, `GET /api/tasks/stats`: **one** conditional-aggregation pass computes totals, the two breakdowns and the three
due counters (instead of eleven `COUNT(*)` queries):

```
-> Aggregate: sum(((t.`status` <> 'done') and (t.due_date between (@today) and (@week_end)))), sum(((t.`status` <> 'done') and (t.due_date = (@today)))), sum(((t.`status` <> 'done') and (t.due_date < (@today)))), sum(...
    -> Index lookup on t using idx_tasks_user_status_created (user_id=(@heavy_user))  (cost=1018 rows=2909) (actual time=0.4..5.44 rows=2909 loops=1)
```

2,909 rows for the heaviest user, about 8 ms; the same statement for everyone (admin `scope=all`) is a 200,000-row table
scan of about 40 ms (section 6.5).

### 5.7 Q6, completions per day

**Q6a**, one user (the typical user has no completions in the window, so the result is empty; the plan is the point):

```
-> Table scan on <temporary>  (actual time=0.292..0.292 rows=0 loops=1)
    -> Aggregate using temporary table  (actual time=0.291..0.291 rows=0 loops=1)
        -> Filter: (t.completed_at >= <cache>((@since)))  (cost=30 rows=25.5) (actual time=0.285..0.285 rows=0 loops=1)
            -> Index lookup on t using idx_tasks_user_status_created (user_id=(@typical_user))  (cost=30 rows=110) (actual time=0.0515..0.277 rows=110 loops=1)
```

**Q6b**, everyone:

```
-> Table scan on <temporary>  (actual time=19.1..19.1 rows=15 loops=1)
    -> Aggregate using temporary table  (actual time=19.1..19.1 rows=15 loops=1)
        -> Filter: (t.completed_at >= <cache>((@since)))  (cost=9354 rows=46216) (actual time=0.023..9.61 rows=26104 loops=1)
            -> Covering index range scan on t using idx_tasks_completed over ('2026-11-14 09:32:17' <= completed_at)  (cost=9354 rows=46216) (actual time=0.0216..4.26 rows=26104 loops=1)
```

`Covering index range scan on t using idx_tasks_completed over ('2026-11-14 ...' <= completed_at)` reads about 26,100 entries,
the completions of the last 14 days, out of 200,000 rows. Without that index the same query scans the whole table:
176 ms instead of 47 ms in the same session (section 6.4). The per-day grouping needs a temporary table, which is tiny
(15 days).

### 5.8 Q7, refresh tokens (50,000 rows loaded)

```
Q7a  const  uq_refresh_tokens_hash           (Extra: Rows fetched before execution, the lookup is resolved at plan time)
Q7b  UPDATE range idx_refresh_tokens_user_family  key_len 40 (user_id, family_id)  rows 1
Q7c  UPDATE range idx_refresh_tokens_user_family  key_len 8  (user_id only)        rows 25
Q7d  DELETE ALL   -                                                                 rows 49,591   (24,157 of 50,000 qualify)
Q7d' DELETE range idx_refresh_tokens_expires      rows 833   (a thin expired sliver, cutoff 29 days ago)
```

Q7b and Q7c use the leftmost columns of `idx_refresh_tokens_user_family` (`key_len 40` = 8 bytes of `user_id` plus 32 of
`family_id`; `key_len 8` = `user_id` only). Q7d is the instructive one: when **48 %** of the table qualifies the
optimizer correctly prefers a table scan over 24,000 random index lookups; when only an expired sliver qualifies
(which is what a daily `tokens:purge` sees) it uses `idx_refresh_tokens_expires` and touches 833 rows. The index
exists for the steady state, not for a first purge after months of neglect.

### 5.9 Q8, the audit log

**Q8a** (no filter), **Q8b** (actor and date range), **Q8c** (action filter), **Q8d** (total for the pagination meta):

```
-> Limit: 20 row(s)  (cost=4960 rows=20) (actual time=0.018..0.0706 rows=20 loops=1)
    -> Nested loop left join  (cost=4960 rows=20) (actual time=0.0174..0.0691 rows=20 loops=1)
        -> Index scan on a using idx_audit_logs_created (reverse)  (cost=0.236 rows=20) (actual time=0.0113..0.0431 rows=20 loops=1)
        -> Single-row index lookup on u using PRIMARY (id=a.actor_id)  (cost=0.25 rows=1) (actual time=0.0011..0.00112 rows=0.8 loops=20)
```
```
-> Limit: 20 row(s)  (cost=1183 rows=20) (actual time=0.0157..0.0578 rows=20 loops=1)
    -> Nested loop left join  (cost=1183 rows=1072) (actual time=0.0154..0.0562 rows=20 loops=1)
        -> Index range scan on a using idx_audit_logs_actor_created over (actor_id = 4 AND '2026-10-29 09:32:17' <= created_at < '2026-11-28 09:32:17') (reverse), with index condition: ((a.actor_id = <cache>((@`admin`...
        -> Single-row index lookup on u using PRIMARY (id=(@`admin`))  (cost=326e-6 rows=1) (actual time=197e-6..221e-6 rows=1 loops=20)
```
```
-> Limit: 20 row(s)  (cost=498 rows=2) (actual time=0.0187..0.502 rows=20 loops=1)
    -> Nested loop left join  (cost=498 rows=2) (actual time=0.0183..0.501 rows=20 loops=1)
        -> Filter: (a.`action` = 'task.deleted')  (cost=2.03 rows=2) (actual time=0.0135..0.49 rows=20 loops=1)
            -> Index scan on a using idx_audit_logs_created (reverse)  (cost=2.03 rows=20) (actual time=0.00749..0.461 rows=311 loops=1)
        -> Single-row index lookup on u using PRIMARY (id=a.actor_id)  (cost=0.25 rows=1) (actual time=329e-6..353e-6 rows=1 loops=20)
```
```
-> Aggregate: count(0)  (cost=1993 rows=1) (actual time=1.11..1.11 rows=1 loops=1)
    -> Covering index lookup on a using idx_audit_logs_actor_created (actor_id=(@`admin`))  (cost=1002 rows=9916) (actual time=0.0723..0.825 rows=6693 loops=1)
```

Q8a: `idx_audit_logs_created` walked backwards, `LIMIT` stops after 20, and `LEFT JOIN users` runs 20 times (`rows` below 1 per loop
because system events such as lockouts have no actor). Q8b: a range on `idx_audit_logs_actor_created` (equality on
`actor_id`, range on `created_at`), already newest first. Q8c: the action filter has no index; the walk of the newest
entries finds 20 `task.deleted` rows after 311 entries. Q8d: `COUNT(*)` for one actor is a covering index lookup,
about 1 ms for 6,693 entries.

## 6. Tuning journal

Every entry: the question, what was measured, what changed (or why nothing did). Scratch copies of the table
(`CREATE TABLE tasks_x LIKE tasks` plus 200,000 rows) were used for candidate indexes, so the real schema only changed
where the data justified it.

### 6.1 Admin list filtered by one status, deep pages, and Q4c: added `idx_tasks_status_created` (migration 0006)

First measurement, the join-less shape, on the original five-index schema: the optimizer had no ordered index for
`WHERE status = 'todo' ORDER BY created_at DESC`, so it skip-scanned `idx_tasks_user_status_created`, read all 69,843
todo rows and sorted them (37 ms for page 1, 77 ms at `OFFSET 20000`):

```
-> Limit: 20 row(s)  (cost=28162 rows=20) (actual time=37.3..37.3 rows=20 loops=1)
    -> Sort: t.created_at DESC, t.id DESC, limit input to 20 row(s) per chunk  (cost=28162 rows=97740) (actual time=37.3..37.3 rows=20 loops=1)
        -> Filter: (t.`status` = 'todo')  (cost=0.288..28162 rows=97740) (actual time=0.0182..29.5 rows=69843 loops=1)
            -> Covering index skip scan on t using idx_tasks_user_status_created over status = 'todo'  (cost=0.288..28162 rows=97740) (actual time=0.017..22.3 rows=69843 loops=1)
```

A candidate `(status, created_at, id)` on a scratch copy cut those to 0.04 ms and 9 ms:

```
-> Limit: 20 row(s)  (cost=10111 rows=20) (actual time=0.0378..0.0437 rows=20 loops=1)
    -> Filter: (t.`status` = 'todo')  (cost=10111 rows=98465) (actual time=0.037..0.042 rows=20 loops=1)
        -> Covering index lookup on t using cand_status_created (status='todo') (reverse)  (cost=10111 rows=98465) (actual time=0.0356..0.0387 rows=20 loops=1)
```

**The honest correction:** with the real statement (joined to `users`, as in Q2a) the original schema already
produced a fast page 1 (0.4 ms: walking `idx_tasks_created` finds 20 `todo` rows within 41 entries because 35 % of the
data is `todo`). The candidate matters in two places the synthetic status mix would otherwise hide:

* **deep pages** (same data, real join, with and without the index via `IGNORE INDEX`). With the new index, then without it:

```
-> Limit/Offset: 20/20000 row(s)  (cost=61764 rows=20) (actual time=56.4..56.4 rows=20 loops=1)
    -> Nested loop inner join  (cost=61764 rows=99800) (actual time=0.25..55.8 rows=20020 loops=1)
        -> Filter: (t.`status` = 'todo')  (cost=11864 rows=99800) (actual time=0.243..31.9 rows=20020 loops=1)
            -> Index lookup on t using idx_tasks_status_created (status='todo') (reverse)  (cost=11864 rows=99800) (actual time=0.24..29.6 rows=20020 loops=1)
        -> Single-row index lookup on u using PRIMARY (id=t.user_id)  (cost=0.4 rows=1) (actual time=0.00104..0.00106 rows=1 loops=20020)
```
```
-> Limit/Offset: 20/20000 row(s)  (cost=41341 rows=0) (actual time=115..115 rows=20 loops=1)
    -> Nested loop inner join  (cost=41341 rows=6673) (actual time=0.23..114 rows=20020 loops=1)
        -> Filter: (t.`status` = 'todo')  (cost=754 rows=6673) (actual time=0.226..88.8 rows=20020 loops=1)
            -> Index scan on t using idx_tasks_created (reverse)  (cost=754 rows=20020) (actual time=0.223..84 rows=57300 loops=1)
        -> Single-row index lookup on u using PRIMARY (id=t.user_id)  (cost=0.4 rows=1) (actual time=0.00111..0.00113 rows=1 loops=20020)
```

  56 ms against 115 ms (`todo`, offset 20,000) and 56 ms against 96 ms (`in-progress`, offset 10,000): the old plan
  walks every row of any status and joins to `users` only for the survivors, the new one reads only rows of the wanted
  status. About 2x on deep pages, and a status that is rare in production (say 1 %) would stop being a near-full walk.
* **Q4c, counts for everyone**: 190 ms with a temporary table before, 48 to 66 ms after (streaming `Group aggregate`). Before, then after:

```
-> Table scan on <temporary>  (actual time=190..190 rows=3 loops=1)
    -> Aggregate using temporary table  (actual time=190..190 rows=3 loops=1)
        -> Covering index scan on t using idx_tasks_user_status_created  (cost=20588 rows=199600) (actual time=0.418..78.7 rows=200000 loops=1)
```
```
-> Group aggregate: count(0)  (cost=40548 rows=2) (actual time=15.9..47.7 rows=3 loops=1)
    -> Covering index scan on t using idx_tasks_status_created  (cost=20588 rows=199600) (actual time=0.0198..29 rows=200000 loops=1)
```

Cost: 4.5 MB per 200,000 rows and one index entry per insert and per change of `status`/`created_at`. Migration
`0006_add_tasks_status_created_index.sql` is additive (it never edits 0001 to 0005). It does not disturb the per-user
plans (Q1b re-checked after the migration: same 0.04 ms covering lookup). One caution that the experiment surfaced:
right after the `ALTER` and `ANALYZE TABLE`, the very first execution of the join form chose a bad plan (335 ms,
joining from `users` outward); every later execution, and `STRAIGHT_JOIN`, used the intended plan. Fresh statistics
can flip a join order once; if that ever shows in production, `STRAIGHT_JOIN` in the admin list query is the fix.

### 6.2 Deep OFFSET, the keyset alternative, and a trap

`LIMIT 20 OFFSET n` makes MySQL produce and discard `n` rows. Admin "all tasks", unfiltered, joined to owners:

```
-> Limit: 20 row(s)  (cost=48872 rows=20) (actual time=0.0283..0.087 rows=20 loops=1)
    -> Nested loop inner join  (cost=48872 rows=20) (actual time=0.0276..0.0854 rows=20 loops=1)
        -> Index scan on t using idx_tasks_created (reverse)  (cost=0.0404 rows=20) (actual time=0.0211..0.0473 rows=20 loops=1)
        -> Single-row index lookup on u using PRIMARY (id=t.user_id)  (cost=0.25 rows=1) (actual time=0.00169..0.00172 rows=1 loops=20)
```
```
-> Limit/Offset: 20/99980 row(s)  (cost=88359 rows=20) (actual time=219..219 rows=20 loops=1)
    -> Nested loop inner join  (cost=88359 rows=195480) (actual time=96.4..217 rows=100000 loops=1)
        -> Sort: t.created_at DESC, t.id DESC  (cost=19941 rows=195480) (actual time=96.4..103 rows=100000 loops=1)
            -> Table scan on t  (cost=19941 rows=195480) (actual time=0.0352..46.8 rows=200000 loops=1)
        -> Single-row index lookup on u using PRIMARY (id=t.user_id)  (cost=0.25 rows=1) (actual time=998e-6..0.00102 rows=1 loops=100000)
```
```
-> Limit/Offset: 20/199980 row(s)  (actual time=624..624 rows=20 loops=1)
    -> Sort: t.created_at DESC, t.id DESC, limit input to 200000 row(s) per chunk  (actual time=606..619 rows=200000 loops=1)
        -> Stream results  (cost=66147 rows=188416) (actual time=0.0742..506 rows=200000 loops=1)
            -> Nested loop inner join  (cost=66147 rows=188416) (actual time=0.0692..421 rows=200000 loops=1)
                -> Table scan on u  (cost=201 rows=1947) (actual time=0.0293..0.783 rows=2003 loops=1)
                -> Index lookup on t using idx_tasks_user_status_created (user_id=u.id)  (cost=24.2 rows=96.8) (actual time=0.0224..0.205 rows=99.9 loops=2003)
```

Page 1 is 0.09 ms. Page 5,000 is **219 ms** (306 ms when repeated after migration 0006 with the machine busier: the plan is identical, absolute times on this shared laptop move by 50 % or more between runs): the optimizer abandons `idx_tasks_created` for a table scan plus sort
(200,000 rows, 100,000 joins). The last page is **624 ms** (1.0 s on the repeat) and the plan has flipped to driving from `users`. Cost grows
with the offset, and the plan can change with it. Three ways out, all measured:

```
-> Sort: t.created_at DESC, t.id DESC  (actual time=21.1..21.1 rows=20 loops=1)
    -> Stream results  (cost=55325 rows=20) (actual time=21..21 rows=20 loops=1)
        -> Nested loop inner join  (cost=55325 rows=20) (actual time=21..21 rows=20 loops=1)
            -> Nested loop inner join  (cost=30323 rows=20) (actual time=21..21 rows=20 loops=1)
                -> Table scan on p  (cost=5319..5321 rows=20) (actual time=20.9..20.9 rows=20 loops=1)
                    -> Materialize  (cost=5319..5319 rows=20) (actual time=20.9..20.9 rows=20 loops=1)
                        -> Limit/Offset: 20/99980 row(s)  (cost=5317 rows=20) (actual time=20.9..20.9 rows=20 loops=1)
                            -> Covering index scan on tasks using idx_tasks_created (reverse)  (cost=5317 rows=100000) (actual time=0.0473..18.2 rows=100000 loops=1)
                -> Single-row index lookup on t using PRIMARY (id=p.id)  (cost=0.25 rows=1) (actual time=0.00244..0.00246 rows=1 loops=20)
            -> Single-row index lookup on u using PRIMARY (id=t.user_id)  (cost=0.25 rows=1) (actual time=0.0016..0.00163 rows=1 loops=20)
```

A **deferred join** (page the ids from the covering index, then fetch those 20 rows): 21 ms at the same page 5,000
(10x better) and it keeps the API contract (`page`, `per_page`). **Keyset** pagination, with the cursor being the last
row's `(created_at, id)`:

```
-> Limit: 20 row(s)  (cost=19611 rows=20) (actual time=0.0553..0.0619 rows=20 loops=1)
    -> Filter: ((t.created_at < <cache>((@c_at))) or ((t.created_at = <cache>((@c_at))) and (t.id < <cache>((@c_id)))))  (cost=19611 rows=97741) (actual time=0.0547..0.0605 rows=20 loops=1)
        -> Covering index range scan on t using idx_tasks_created over (created_at < '2026-05-29 21:29:11') OR (created_at = '2026-05-29 21:29:11' AND id < 102301) (reverse)  (cost=19611 rows=97741) (actual time=0.052...
```

0.06 ms at "row 100,000", independent of depth. **The trap**: the natural-looking row-constructor form
`WHERE (t.created_at, t.id) < (:c, :i)` does *not* get an index range in MySQL; it walked 100,020 index entries and
took 159 ms (`ADMIN keyset, cursor at row 100000` in the same experiment). It has to be written
`created_at < :c OR (created_at = :c AND id < :i)`.

What was done: **nothing in the code**, because `docs/openapi.yaml` fixes offset pagination (`page`, `per_page` at most
100, a page past the end is an empty list, not an error) and the realistic depth is bounded: a single user's list is at
most thousands of rows (`HEAVY user deep offset 2880` is 6 ms), and a human does not click to page 5,000 of the admin
list. The deferred join is the drop-in fix if admin tables grow into the millions, keyset is the right design for an
infinite-scroll client (section 8).

### 6.3 Text search: `LIKE '%term%'` against FULLTEXT

Search is `LIKE '%term%' ESCAPE '!'` with escaped wildcards. A leading wildcard cannot use any B-tree index, so the
cost depends entirely on how many rows must be examined before 20 matches are found:

| Case | Plan | Time |
|---|---|---|
| common term ("report"), everyone | walk `idx_tasks_created`, 390 entries to find 20 | 1 ms (Q2a) |
| common term, one user (2,909 rows) | user range, filter | 8 ms |
| rare term, one user | the whole user (2,909 rows) | 8 ms |
| **rare term, everyone** | **all 200,000 rows** | **371 ms** |
| rare two-word search, everyone | all 200,000 rows | 424 ms |

```
-> Limit: 20 row(s)  (cost=1.62 rows=4.2) (actual time=371..371 rows=0 loops=1)
    -> Filter: ((t.title like '%zzqx%' escape '!') or (t.`description` like '%zzqx%' escape '!'))  (cost=1.62 rows=4.2) (actual time=371..371 rows=0 loops=1)
        -> Index scan on t using idx_tasks_created (reverse)  (cost=1.62 rows=20) (actual time=0.0159..278 rows=200000 loops=1)
```

Candidate: `FULLTEXT (title, description)` on a scratch copy.

| Case | FULLTEXT | LIKE |
|---|---|---|
| no match at all (`zzqx`) | 0.009 ms | 371 ms |
| selective two words | 0.013 ms | 424 ms |
| common word ("garage", 10,015 matches) | **94 ms** (reads all 10,015 hits, then sorts) | **0.85 ms** (stops after 318 entries) |

FULLTEXT is a clear win exactly when the term is rare and a clear loss when it is common, and it changes behaviour: it
matches whole words only (`%port%` would no longer find "passport"), applies stop words and a minimum token length,
and cannot be combined with the `created_at` order without a sort. For a task list where users search inside their own
few hundred rows the semantics matter more than the rare-term scan, so it is **rejected** and kept as the documented
upgrade for an admin-wide search (section 8).

### 6.4 Is every index earning its keep? (drop tests with `IGNORE INDEX`)

| Index removed (forced) | Query | With | Without | Verdict |
|---|---|---|---|---|
| `idx_tasks_user_created` | Q1a heaviest user | 0.08 ms, no sort | 0.87 ms: covering scan of `idx_tasks_user_status_created` plus a sort of 2,909 rows | **keep**: the without-case is cheap for 2,909 rows only; it grows linearly with the user's task count while the index plan stays constant, and Q1a is the most frequent request in the system. This is the closest call in the catalogue. |
| `idx_tasks_created` | admin list page 1 | 0.09 ms | 48 ms (scan of another index and a sort) | **keep** |
| `idx_tasks_completed` | Q6b everyone | 47 ms | 176 ms (table scan) | **keep**, 3.7x; the covering range reads only the last 14 days |
| `idx_tasks_user_status_created` | Q4a heaviest user | 0.87 ms covering | 6.5 ms with a temporary table and 2,909 row lookups | **keep** (7x) |
| `idx_tasks_user_status_created` | Q3 step 2, 20 users | 0.57 ms | 3.5 ms | **keep** (6x) |

```
-> Limit: 20 row(s)  (cost=20588 rows=20) (actual time=48.3..48.3 rows=20 loops=1)
    -> Sort: t.created_at DESC, t.id DESC, limit input to 20 row(s) per chunk  (cost=20588 rows=199600) (actual time=48.3..48.3 rows=20 loops=1)
        -> Covering index scan on t using idx_tasks_status_created  (cost=20588 rows=199600) (actual time=0.0161..26 rows=200000 loops=1)
```

`idx_users_role_active` is not tested for speed (2,003 rows): it exists because the foreign key on `role_id` needs an
index anyway, so widening it by one column is free, and it makes A3 a covering lookup.

### 6.5 Sorting by other columns, and the global aggregates

Per-user sorts by `due_date`, `priority` or `title` have no ordered index and sort that user's rows:

```
-> Limit: 20 row(s)  (cost=1018 rows=20) (actual time=5.62..5.62 rows=20 loops=1)
    -> Sort: t.priority DESC, t.id DESC, limit input to 20 row(s) per chunk  (cost=1018 rows=2909) (actual time=5.62..5.62 rows=20 loops=1)
        -> Index lookup on t using idx_tasks_user_status_created (user_id=(@heavy_user))  (cost=1018 rows=2909) (actual time=0.285..5.31 rows=2909 loops=1)
```

About 6 ms for the heaviest user (2,909 rows), proportionally less for everyone else. Admin sorts across *everyone*
scan and sort 200,000 rows (`title` 59 ms, `due_date` 55 ms, `priority` 100 ms). Candidates measured on a scratch copy:

| Candidate index | Effect | Decision |
|---|---|---|
| `(priority, id)` | admin sort by priority: 99 ms -> 0.07 ms | **rejected**: serves one rare, admin-only, `scope=all` sort; four distinct values make it a poor general index and every status or priority change rewrites it |
| `(user_id, due_date, id)` | heaviest user sorted by due date: 6 ms -> 0.9 ms (covering, still sorts because of `due_date IS NULL` first) | **rejected**: the user's own rows are already isolated, 6 ms is the worst case, the index is paid on every insert |
| `(user_id, status, due_date)` or `(user_id, due_date)` for Q5 | none needed: Q5a is 0.8 ms (overdue) to 10 ms (`due=today`, a rare predicate, walks all 2,909 rows) | **rejected** |
| `(action, created_at, id)` on `audit_logs` | rare action 0.19 ms -> 0.04 ms; `COUNT` for one action 5 ms -> 0.5 ms | **rejected**: the log has 20,000 rows here and the walk is already instant; add it when the log reaches millions |

The global aggregates are plain scans: Q5b for everyone 200,000 rows in about 40 ms (`scope=all`, admin only), Q4c in
48 to 66 ms. Both grow linearly; section 8 lists the upgrade (a summary table).

### 6.6 Dates: why no `due_date` index

`due_date` filters (`overdue`, `today`, `week`, `none`) always run *inside one user's rows* (the `user_id` prefix of the
existing indexes isolates 38 to 2,909 rows), except the rare admin `scope=all` variant, which walks `idx_tasks_created`
(`Q5a everyone`: 7,000 entries read, 10 to 12 ms). A global `(status, due_date)` index would make the admin variant
instant and cost an index entry on every insert and on every due-date edit. Not worth it until that admin screen is hot.

### 6.7 Query shape: page the users, then aggregate only the page (Q3)

Counting tasks per user for the admin users page can be written as one join over every user:

```
-> Limit: 20 row(s)  (actual time=83.2..83.3 rows=20 loops=1)
    -> Sort: u.created_at DESC, limit input to 20 row(s) per chunk  (actual time=83.2..83.3 rows=20 loops=1)
        -> Stream results  (cost=37521 rows=1947) (actual time=0.0562..82.9 rows=2003 loops=1)
            -> Group aggregate: sum((t.`status` = 'todo'))  (cost=37521 rows=1947) (actual time=0.0505..82.4 rows=2003 loops=1)
                -> Nested loop left join  (cost=19190 rows=183312) (actual time=0.0422..59.8 rows=200003 loops=1)
                    -> Index scan on u using PRIMARY  (cost=207 rows=1947) (actual time=0.0273..2.13 rows=2003 loops=1)
                    -> Covering index lookup on t using idx_tasks_user_status_created (user_id=u.id)  (cost=0.34 rows=94.2) (actual time=0.00252..0.0236 rows=99.9 loops=2003)
```

83 ms for 200,000 rows read, then thrown away for the 1,983 users not on the page. The shipped shape pages the 20 users
first (1 ms) and aggregates only those ids (0.5 ms): the work follows the page size, not the user count.

### 6.8 Purge: scan or index (Q7d)

See section 5.8: when 48 % of 50,000 rows qualify the optimizer chooses a table scan and is right; when a thin sliver
qualifies it uses `idx_refresh_tokens_expires`. Nothing to change; it is a reminder that "the optimizer ignored my
index" is sometimes the correct answer.

## 7. Rejected indexes, in one place

| Candidate | Why not | Evidence |
|---|---|---|
| `tasks(status)` or `tasks(priority)` alone | 3 or 4 distinct values: never chosen over a `user_id` range, rewritten on every status change | selectivity (35 / 20 / 45 %) |
| `tasks(priority, id)` | one rare admin sort | section 6.5 |
| `tasks(user_id, due_date, id)`, `(user_id, status, due_date)` | per-user rows are already isolated, 6 ms worst case | 6.5, 6.6 |
| `tasks(status, due_date)` | only helps admin `scope=all` due filters | 6.6 |
| `tasks` FULLTEXT `(title, description)` | 100x slower for common terms, whole-word semantics | 6.3 |
| `audit_logs(action, created_at, id)` | log is small, walk is instant | 6.5 |
| `audit_logs(entity_type, entity_id)` | the UI never asks "everything that happened to this entity" | design |
| `users(created_at)`, `users(name)` | a sort of 2,003 rows is 1 ms, and `LIKE '%x%'` could not use them | Q3 step 1 plan |
| `users(last_login_at)` | informational only | design |
| descending index definitions (`created_at DESC`) | InnoDB reads an ascending index backwards at the same speed (every `(reverse)` plan above) | plans |

## 8. Pagination, counts and search at scale: honest limits

| Concern | Today (200,000 tasks) | Breaks at | Upgrade path |
|---|---|---|---|
| A user's own list | constant work per page (index walk) | never in practice | none |
| Admin list, deep `OFFSET` | 0.09 ms page 1, 219 ms page 5,000, 624 ms last page | tens of thousands of rows deep, or millions of tasks | deferred join (21 ms, 6.2), then keyset with the `OR` form |
| List totals / tab badges | per user: under 1 ms; **everyone: 48 to 66 ms** | linear: about 0.5 s at 2 million tasks, extrapolated | a `task_counts(user_id, status, n)` summary table maintained in the same transaction as each task write, or a short-lived cache |
| Stats for everyone (Q5b) | about 40 ms | linear | the same summary table |
| `LIKE '%term%'` | fine inside one user; rare term across everyone 371 ms | linear in rows examined | FULLTEXT or an external search engine for the admin search, keeping `LIKE` per user |
| Admin sort by non-default column | 55 to 100 ms | linear | index per sortable column if it becomes common |
| `audit_logs` | 20,000 rows, every query under 2 ms | millions of rows | `(action, created_at, id)`, partition by month, archive old months |

What is deliberately not done: no cache, no Redis, no read replica, no partitioning. At the data volume the assignment
targets none is justified, and each would be a design change to defend rather than a measured need.

## 9. Retention and growth

* `refresh_tokens`: a token is dead once `expires_at` has passed. `php bin/console tokens:purge` (cron or scheduled
  task) deletes tokens expired more than a day ago, so the table holds roughly *active sessions x rotations in the
  last sliding window*. The purge is a range delete on `idx_refresh_tokens_expires` (section 5.8); a daily run keeps
  the expired sliver thin. Revoked-but-unexpired rows stay until they expire (reuse detection needs them).
* `password_reset_tokens`: purged when expired or used for more than a day.
* `rate_limits`: windows older than two hours are deleted by the same command (`idx_rate_limits_window`); counters are
  useless after their window.
* `audit_logs`: append-only and never purged by the application. Growth is bounded by *admin mutations and security
  events*, not by ordinary traffic (the seeded 20,000 rows are 6.4 MB including indexes, about 0.3 KB per row). The
  policy for a real deployment is an operational decision (archive or drop partitions older than N months); the schema
  already supports it because every query is range-ordered by `created_at`.
* `tasks`: no automatic deletion; completed tasks stay for the statistics. Deleting a user cascades to the user's
  tasks and tokens and sets `audit_logs.actor_id` to `NULL`.

## 10. Reproducing every number

```bash
docker compose up -d db
docker compose run --rm api-dev php bin/console migrate
docker compose run --rm api-dev php bin/console seed:bulk -v     # about 10 s, prints the heaviest and a typical user id
docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < docs/queries.sql
```

Absolute times will differ on your machine (section 4.2); row counts, plan shapes (`Covering index`, `Sort`,
`Table scan`, `(reverse)`) and the ratios between the alternatives should not. For the experiments in section 6 use
`IGNORE INDEX (...)` on the statement, or `CREATE TABLE tasks_x LIKE tasks` and add the candidate there; never drop an
index on a database you care about to "see what happens".
