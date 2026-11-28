-- =============================================================================
-- 0005_create_rate_limits.sql
--
-- Fixed-window request counters, kept in MySQL so the API needs no extra
-- infrastructure (no Redis) and the limits survive php-fpm worker restarts and
-- work across several api replicas.
--
-- How it is used (App\Service\RateLimiter), one statement per check:
--
--   INSERT INTO rate_limits (bucket, subject_hash, window_start, hits)
--   VALUES (:bucket, :subject_hash, :window_start, LAST_INSERT_ID(1))
--   ON DUPLICATE KEY UPDATE hits = LAST_INSERT_ID(hits + 1)
--
--   followed by SELECT LAST_INSERT_ID() to read the new count on the same
--   connection. The upsert is atomic, so concurrent requests cannot both read the
--   same count, which a SELECT-then-UPDATE would allow.
--
--   window_start = floor(unix_time / window_seconds) * window_seconds
--   Retry-After  = window_start + window_seconds - unix_time
--
-- Known trade-off of fixed windows: a client can burst up to twice the limit
-- across a window boundary. For the limits we use (login attempts, API backstop)
-- that is acceptable and far simpler than a sliding log.
--
-- Design notes
--   * bucket names the policy (login_ip_email, login_ip, register_ip, forgot_ip,
--     forgot_email, password_change_user, ai_user, global).
--   * subject_hash is the SHA-256 hex of the subject (ip, "ip|email", user id).
--     Hashing keeps e-mail addresses out of this table and gives a fixed-width key.
--   * window_start is a unix timestamp (INT UNSIGNED, valid until 2106). Using
--     integers makes the window arithmetic trivial and independent of time zones.
--   * The composite primary key is the only lookup path: both the upsert and
--     the read hit exactly one row.
--   * idx_rate_limits_window (window_start) turns the periodic purge
--     (DELETE ... WHERE window_start < ?, run by tokens:purge) into a range
--     delete. Rows older than the longest window are useless.
-- =============================================================================

CREATE TABLE IF NOT EXISTS rate_limits (
  bucket       VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'Policy name',
  subject_hash CHAR(64)    CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'SHA-256 hex of the limited subject',
  window_start INT UNSIGNED NOT NULL COMMENT 'Unix seconds, aligned to the window length',
  hits         INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (bucket, subject_hash, window_start),
  KEY idx_rate_limits_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='Fixed-window rate limit counters';
