-- Task Manager, PostgreSQL schema for the Node variant.
-- A port of backend/migrations/0001, 0002 and 0006 (users, roles, tasks). The differences are explained in
-- docs/node-postgres-port.md. Mounted into the Postgres container's docker-entrypoint-initdb.d, so it runs once on
-- an empty data directory; every statement is also safe to re-run.

-- Native ENUMs, declared in the same order as the MySQL ENUMs so ORDER BY priority sorts low < urgent.
DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_type WHERE typname = 'task_status') THEN
    CREATE TYPE task_status AS ENUM ('todo', 'in-progress', 'done');
  END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_type WHERE typname = 'task_priority') THEN
    CREATE TYPE task_priority AS ENUM ('low', 'medium', 'high', 'urgent');
  END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_type WHERE typname = 'task_category') THEN
    CREATE TYPE task_category AS ENUM ('work', 'personal', 'study', 'health', 'finance', 'home', 'other');
  END IF;
END
$$;

-- MySQL has ON UPDATE CURRENT_TIMESTAMP, Postgres needs a trigger.
CREATE OR REPLACE FUNCTION set_updated_at() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
  NEW.updated_at := now();
  RETURN NEW;
END
$$;

CREATE TABLE IF NOT EXISTS roles (
  id          smallint PRIMARY KEY,           -- fixed ids: 1 = admin, 2 = user
  name        varchar(32)  NOT NULL UNIQUE,
  description varchar(255) NOT NULL
);

INSERT INTO roles (id, name, description) VALUES
  (1, 'admin', 'Can view and manage every user and every task, and read the audit log'),
  (2, 'user',  'Can view and manage only their own tasks')
ON CONFLICT (id) DO NOTHING;

CREATE TABLE IF NOT EXISTS users (
  id                 bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  role_id            smallint     NOT NULL DEFAULT 2 REFERENCES roles (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  name               varchar(100) NOT NULL CHECK (btrim(name) <> ''),
  email              varchar(254) NOT NULL CHECK (btrim(email) <> ''),
  -- This service never signs anyone in (the PHP API does), so the column only mirrors the PHP table.
  password_hash      varchar(255) NOT NULL,
  is_active          boolean      NOT NULL DEFAULT true,
  tokens_valid_after timestamptz,
  last_login_at      timestamptz,
  created_at         timestamptz  NOT NULL DEFAULT now(),
  updated_at         timestamptz  NOT NULL DEFAULT now()
);

-- MySQL gets case-insensitive uniqueness from its collation. Postgres compares bytes, so the index is on lower(email).
CREATE UNIQUE INDEX IF NOT EXISTS uq_users_email ON users (lower(email));
CREATE INDEX IF NOT EXISTS idx_users_role_active ON users (role_id, is_active);

CREATE TABLE IF NOT EXISTS tasks (
  id           bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  user_id      bigint        NOT NULL REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE,
  title        varchar(200)  NOT NULL CHECK (btrim(title) <> ''),
  description  text          CHECK (description IS NULL OR char_length(description) <= 5000),
  status       task_status   NOT NULL DEFAULT 'todo',
  priority     task_priority NOT NULL DEFAULT 'medium',
  category     task_category,
  due_date     date,                         -- calendar day, no time zone
  completed_at timestamptz,
  created_at   timestamptz   NOT NULL DEFAULT now(),
  updated_at   timestamptz   NOT NULL DEFAULT now(),
  -- completed_at is set if and only if the task is done
  CONSTRAINT chk_tasks_completed_at CHECK ((status = 'done') = (completed_at IS NOT NULL))
);

-- Same composite indexes, same intent as the MySQL ones (docs/queries.sql Q1, Q2, Q4).
CREATE INDEX IF NOT EXISTS idx_tasks_user_status_created ON tasks (user_id, status, created_at, id);
CREATE INDEX IF NOT EXISTS idx_tasks_user_created ON tasks (user_id, created_at, id);
CREATE INDEX IF NOT EXISTS idx_tasks_created ON tasks (created_at, id);
CREATE INDEX IF NOT EXISTS idx_tasks_status_created ON tasks (status, created_at, id);
CREATE INDEX IF NOT EXISTS idx_tasks_completed ON tasks (completed_at, user_id);
-- Postgres only: overdue and due-soon queries touch open tasks only, so the index leaves the done ones out.
CREATE INDEX IF NOT EXISTS idx_tasks_user_open_due ON tasks (user_id, due_date) WHERE status <> 'done';

DROP TRIGGER IF EXISTS trg_users_updated_at ON users;
CREATE TRIGGER trg_users_updated_at BEFORE UPDATE ON users FOR EACH ROW EXECUTE FUNCTION set_updated_at();
DROP TRIGGER IF EXISTS trg_tasks_updated_at ON tasks;
CREATE TRIGGER trg_tasks_updated_at BEFORE UPDATE ON tasks FOR EACH ROW EXECUTE FUNCTION set_updated_at();
