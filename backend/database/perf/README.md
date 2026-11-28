# Performance data for Task 3

Two equivalent ways to load the volume used by the EXPLAIN evidence in [`docs/database.md`](../../../docs/database.md):

| | Command | Notes |
|---|---|---|
| PHP | `php bin/console seed:bulk [--users=2000] [--tasks=200000] [--audit-logs=20000] [--batch=1000] -v` | `App\Database\Seed\BulkSeeder`; refuses when `APP_ENV=production` or when bulk data already exists; about 10 s for the default volume; prints the heaviest and a typical user id |
| SQL | `mysql <db> < backend/database/perf/seed_bulk.sql` | Same statements and distributions with `SET @users`, `@tasks`, `@audit_logs` at the top; needs only the mysql client |

Both are set-based (`INSERT ... SELECT` over a recursive counter), deterministic (`CRC32(seed, salt, row number)`
decides every value, so reruns give the same distribution; only timestamps move because they are relative to now) and
never touch demo accounts: users are `bulkNNNN@example.test` and `bulkadmin1..3@example.test`, password `Bulk@123456`
(one shared Argon2id hash, hashing thousands of passwords would take minutes). Task owners are skewed
(`rank = users * rand^1.8`), so a few users own thousands of tasks and most about a hundred; the status mix is 35 %
todo, 20 % in-progress and 45 % done; `completed_at` is set exactly for done tasks, as `chk_tasks_completed_at` demands.

Then run the evidence script (`docs/queries.sql`) with the mysql client. `docs/database.md` section 10 has the exact
commands. Q7 (refresh tokens) needs rows that no seeder writes; the evidence used:

```sql
SET SESSION cte_max_recursion_depth = 100000;
INSERT INTO refresh_tokens (user_id, family_id, token_hash, created_at, expires_at, family_expires_at, revoked_at)
WITH RECURSIVE s (n) AS (SELECT 1 UNION ALL SELECT n + 1 FROM s WHERE n < 50000)
SELECT 4 + (n % 2000), MD5(CONCAT('fam', n DIV 3)), SHA2(CONCAT('tok', n), 256),
       UTC_TIMESTAMP() - INTERVAL (n % 60) DAY, UTC_TIMESTAMP() - INTERVAL ((n % 60) - 30) DAY,
       UTC_TIMESTAMP() + INTERVAL 60 DAY, IF(n % 3 = 0, UTC_TIMESTAMP() - INTERVAL 40 DAY, NULL)
FROM s;
ANALYZE TABLE refresh_tokens;
```

(`4 + ...` assumes the bulk users start at id 4; adjust to `SELECT MIN(id)` of the bulk users on another database.)

To remove everything the seeders created: `DELETE FROM users WHERE email LIKE 'bulk%@example.test'` (tasks, tokens
cascade; audit rows keep a `NULL` actor) and `DELETE FROM audit_logs WHERE JSON_EXTRACT(metadata, '$.seed') = 'bulk'`.
