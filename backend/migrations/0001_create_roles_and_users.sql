-- =============================================================================
-- 0001_create_roles_and_users.sql
--
-- Identity foundation: the role lookup table and the users table.
--
-- Conventions used by every migration in this directory
--   * Engine InnoDB, charset utf8mb4, collation utf8mb4_0900_ai_ci (MySQL 8.0+).
--   * Every timestamp is UTC. The application opens each connection with
--     SET time_zone = '+00:00', so CURRENT_TIMESTAMP defaults are UTC too.
--   * Identifiers: BIGINT UNSIGNED for rows that can grow (users, tasks, logs),
--     TINYINT UNSIGNED for tiny lookup tables.
--   * CHECK constraints are enforced from MySQL 8.0.16 onwards.
--   * Files are applied once, in numeric order, by `php bin/console migrate`
--     and recorded in schema_migrations. Every statement is also safe to re-run
--     (IF NOT EXISTS / no-op upserts) because MySQL DDL is not transactional
--     and a half-applied file must be repeatable.
--   * Migrator contract: statements end with a semicolon at the end of a line,
--     and semicolons never appear inside comments or string literals. There are
--     no DELIMITER blocks or stored programs.
-- =============================================================================

-- -----------------------------------------------------------------------------
-- roles: lookup table (1 = admin, 2 = user)
--
-- A table rather than an ENUM on users so that "role" is a first-class entity
-- that can later carry permissions, and so the relationship is visible in the
-- schema. The ids are part of the contract: the application hard-codes
-- 1 = admin and 2 = user (App\Domain\Role).
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS roles (
  id          TINYINT UNSIGNED NOT NULL COMMENT 'Fixed ids: 1 = admin, 2 = user',
  name        VARCHAR(32)      NOT NULL COMMENT 'Machine name exposed by the API as users.role',
  description VARCHAR(255)     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_roles_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='Role lookup (seeded)';

-- Idempotent seed: re-running leaves existing rows untouched.
INSERT INTO roles (id, name, description) VALUES
  (1, 'admin', 'Can view and manage every user and every task, and read the audit log'),
  (2, 'user',  'Can view and manage only their own tasks')
ON DUPLICATE KEY UPDATE id = id;

-- -----------------------------------------------------------------------------
-- users
--
-- Design notes
--   * email is stored lower-cased and trimmed by the application. The unique key
--     is the real guard against duplicate registrations (race-safe) and, because
--     the collation is case-insensitive, also rejects case variants.
--   * password_hash is VARCHAR(255): PHP's password_hash() documentation
--     recommends 255 so that a future default algorithm still fits.
--   * fk_users_role is ON DELETE RESTRICT: a role that is still assigned can
--     never be deleted.
--   * role_id defaults to 2 (user) so a forgotten column can never silently
--     create an administrator. Admins are created only by the seeder or the
--     `user:create` console command, never by the public register endpoint.
--   * is_active is a soft switch: deactivating keeps the user's tasks and audit
--     trail intact, which hard deletion would not.
--   * tokens_valid_after: every access token carries an iat claim. A token whose
--     iat is older than this timestamp is rejected. It is set by logout-all,
--     password change/reset and deactivation, which makes those actions
--     effective immediately instead of after the 15 minute token lifetime.
--     Because the auth middleware already loads this row on each request, the
--     check costs nothing extra.
--
-- Indexes (and why)
--   * PRIMARY (id): the auth middleware loads the user by id on every
--     authenticated request.
--   * uq_users_email (email): login lookup and duplicate protection.
--   * idx_users_role_active (role_id, is_active) serves three jobs with one
--     index: (a) the admin user list filter by role and active flag, (b) the
--     "last active admin" safeguard, which counts and locks the handful of
--     active admins among thousands of users, and (c) the foreign key on
--     role_id, which needs an index whose leftmost column is role_id. That is
--     why no separate role_id index exists.
--
-- Candidate indexes rejected
--   * users(created_at), users(name): the admin list sorts/searches at most a few
--     thousand rows, and a filesort of that size is cheaper than maintaining indexes
--     that the LIKE '%term%' search could not use anyway.
--   * users(last_login_at): informational only.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
  id                 BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
  role_id            TINYINT UNSIGNED NOT NULL DEFAULT 2 COMMENT 'FK roles.id, defaults to the unprivileged role',
  name               VARCHAR(100)     NOT NULL,
  email              VARCHAR(254)     NOT NULL COMMENT 'Lower-cased by the application, 254 = RFC 5321 maximum',
  password_hash      VARCHAR(255)     NOT NULL COMMENT 'password_hash() output: Argon2id, or bcrypt fallback',
  is_active          TINYINT(1)       NOT NULL DEFAULT 1,
  tokens_valid_after DATETIME         NULL     DEFAULT NULL COMMENT 'Access tokens issued before this instant are rejected (UTC)',
  last_login_at      DATETIME         NULL     DEFAULT NULL COMMENT 'UTC',
  created_at         DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC',
  updated_at         DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'UTC',
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role_active (role_id, is_active),
  CONSTRAINT fk_users_role
    FOREIGN KEY (role_id) REFERENCES roles (id)
    ON DELETE RESTRICT
    ON UPDATE CASCADE,
  CONSTRAINT chk_users_is_active CHECK (is_active IN (0, 1)),
  CONSTRAINT chk_users_name_not_blank CHECK (CHAR_LENGTH(TRIM(name)) > 0),
  CONSTRAINT chk_users_email_not_blank CHECK (CHAR_LENGTH(TRIM(email)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='Accounts (admins and regular users)';
