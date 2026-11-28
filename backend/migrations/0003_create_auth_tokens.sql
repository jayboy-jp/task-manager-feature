-- =============================================================================
-- 0003_create_auth_tokens.sql
--
-- Server-side state for the two opaque, single-purpose secrets: refresh tokens
-- and password reset tokens. Access tokens are stateless JWTs and need no table.
--
-- Shared rules
--   * The plaintext secret is 256 bits from random_bytes() (64 hex characters).
--     It is shown to the client once and only its SHA-256 is stored, as 64 hex
--     characters. A database leak therefore does not reveal usable tokens. A
--     fast hash is correct here, unlike for passwords, because the input has
--     256 bits of entropy and cannot be brute-forced or looked up in a rainbow
--     table.
--   * The hash column is hex text (CHAR(64), ascii_bin) rather than BINARY(32).
--     It halves nothing that matters at this size, is readable in phpMyAdmin,
--     and avoids binary-parameter character set pitfalls in PDO.
-- =============================================================================

-- -----------------------------------------------------------------------------
-- refresh_tokens: rotating refresh tokens with reuse (theft) detection
--
-- Lifecycle
--   * Login starts a family (family_id) with one token. Every refresh marks the
--     presented token rotated_at and inserts a successor in the same family.
--   * expires_at is a sliding window (REFRESH_TTL_SECONDS, default 7 days) and
--     never exceeds family_expires_at, the absolute cap (30 days from login)
--     which every token in the family copies from its parent.
--   * Presenting a token that was already rotated, after the short concurrency
--     leeway, means two parties hold the same token: the whole family is revoked.
--   * Logout revokes one token, logout-all / password change / password reset
--     revoke every token of the user.
--
-- Indexes (and why), the Q labels refer to docs/queries.sql
--   * uq_refresh_tokens_hash (token_hash): Q7a, the lookup on every refresh.
--     Unique, so it is a single-row const access and a duplicate hash can never
--     exist.
--   * idx_refresh_tokens_user_family (user_id, family_id): Q7b revokes a whole
--     family (UPDATE ... WHERE user_id = ? AND family_id = ?), Q7c revokes every
--     token of a user (leftmost prefix user_id). It is also the foreign key
--     index for user_id.
--   * idx_refresh_tokens_expires (expires_at): Q7d, the purge
--     DELETE ... WHERE expires_at < ?, becomes a range delete instead of a table
--     scan once purging runs regularly and only a sliver of rows qualifies.
-- Rejected: an index on revoked_at/rotated_at (never filtered on their own,
-- always together with token_hash or user_id).
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS refresh_tokens (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id           BIGINT UNSIGNED NOT NULL,
  family_id         CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'Random 128-bit hex, shared by every token of one login session',
  token_hash        CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'SHA-256 hex of the secret, the secret itself is never stored',
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC',
  expires_at        DATETIME NOT NULL COMMENT 'UTC, sliding expiry, never later than family_expires_at',
  family_expires_at DATETIME NOT NULL COMMENT 'UTC, absolute session cap inherited from the first token',
  rotated_at        DATETIME NULL DEFAULT NULL COMMENT 'UTC, set when exchanged for a successor',
  revoked_at        DATETIME NULL DEFAULT NULL COMMENT 'UTC, set by logout, reuse detection, password change, deactivation',
  PRIMARY KEY (id),
  UNIQUE KEY uq_refresh_tokens_hash (token_hash),
  KEY idx_refresh_tokens_user_family (user_id, family_id),
  KEY idx_refresh_tokens_expires (expires_at),
  CONSTRAINT fk_refresh_tokens_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT chk_refresh_tokens_expiry CHECK (expires_at <= family_expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='Hashed rotating refresh tokens';

-- -----------------------------------------------------------------------------
-- password_reset_tokens: single-use, short-lived (60 minutes by default)
--
-- Issuing a new token invalidates the user's previous unused ones (the service
-- sets used_at on them), so at most one reset link is live per user.
--
-- Indexes (and why)
--   * uq_password_reset_tokens_hash (token_hash): lookup when the link is used.
--   * idx_password_reset_tokens_user (user_id): invalidating a user's earlier
--     tokens, and the foreign key index.
--   * idx_password_reset_tokens_expires (expires_at): the purge range delete.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'SHA-256 hex of the secret',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC',
  expires_at DATETIME NOT NULL COMMENT 'UTC',
  used_at    DATETIME NULL DEFAULT NULL COMMENT 'UTC, set when consumed or superseded',
  PRIMARY KEY (id),
  UNIQUE KEY uq_password_reset_tokens_hash (token_hash),
  KEY idx_password_reset_tokens_user (user_id),
  KEY idx_password_reset_tokens_expires (expires_at),
  CONSTRAINT fk_password_reset_tokens_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE CASCADE
    ON UPDATE CASCADE,
  CONSTRAINT chk_password_reset_tokens_expiry CHECK (expires_at > created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='Hashed single-use password reset tokens';
