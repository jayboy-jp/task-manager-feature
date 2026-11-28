-- =============================================================================
-- 0004_create_audit_logs.sql
--
-- Append-only audit trail: every admin mutation on someone else's data
-- (user.role_changed, user.deactivated, user.reactivated, user.renamed,
-- task.created, task.updated, task.deleted) plus security events
-- (auth.password_reset, auth.login_lockout, auth.refresh_reuse_detected).
-- The application only ever INSERTs into this table.
--
-- Design notes
--   * actor_id is NULLABLE with ON DELETE SET NULL: the log must outlive the
--     account that produced it, and some events (a login lockout, a password
--     reset) have no authenticated actor at all.
--   * action is a VARCHAR, not an ENUM: the set of audited events grows with the
--     product and should not need DDL. The valid values are the cases of the
--     application enum App\Domain\AuditAction.
--   * before_data / after_data hold only the fields that changed (JSON), a full
--     snapshot for deletions. metadata holds context that is neither (for a
--     lockout: the attempted email, the window and the attempt count).
--   * ip is VARCHAR(45), the maximum length of a textual IPv6 address.
--
-- Index design for Q8 (newest first, with optional filters, LIMIT/OFFSET)
--   * idx_audit_logs_created (created_at, id)
--       No filter, or a from/to date range: the page is read in order straight
--       off the index (backwards for DESC), no filesort, LIMIT reads one page.
--   * idx_audit_logs_actor_created (actor_id, created_at, id)
--       "What did this admin do": equality on actor_id, rows already in
--       newest-first order. It is also the foreign key index for actor_id.
--
-- Candidate indexes rejected
--   * (action, created_at) and (entity_type, entity_id): action has about ten
--     values and entity_type three, so neither is selective. A filtered request
--     walks idx_audit_logs_created newest first and stops after one page, and
--     the log only contains admin mutations and security events, which is small.
--     If the log ever grows past a few million rows, add (action, created_at, id).
-- =============================================================================

CREATE TABLE IF NOT EXISTS audit_logs (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_id    BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'Who did it. NULL for system or unauthenticated events, and after the actor is deleted',
  action      VARCHAR(64)     NOT NULL COMMENT 'Dotted event name, e.g. user.role_changed',
  entity_type VARCHAR(32)     NOT NULL COMMENT 'user, task or auth',
  entity_id   BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'Id of the affected row, when there is one',
  before_data JSON            NULL DEFAULT NULL COMMENT 'Changed fields before the mutation (full snapshot for deletes)',
  after_data  JSON            NULL DEFAULT NULL COMMENT 'Changed fields after the mutation',
  metadata    JSON            NULL DEFAULT NULL COMMENT 'Extra context that is not a before/after pair',
  ip          VARCHAR(45)     NULL DEFAULT NULL,
  user_agent  VARCHAR(255)    NULL DEFAULT NULL,
  request_id  VARCHAR(64)     NULL DEFAULT NULL COMMENT 'Correlates the entry with application logs',
  created_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'UTC',
  PRIMARY KEY (id),
  KEY idx_audit_logs_created (created_at, id),
  KEY idx_audit_logs_actor_created (actor_id, created_at, id),
  CONSTRAINT fk_audit_logs_actor
    FOREIGN KEY (actor_id) REFERENCES users (id)
    ON DELETE SET NULL
    ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
  COMMENT='Append-only audit trail';
