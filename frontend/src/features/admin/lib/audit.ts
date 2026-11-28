import type { AuditAction, AuditEntityType, AuditLog, AuditLogFilters } from '../api';

export interface ActionInfo {
  label: string;
  group: 'User' | 'Task' | 'Auth';
  tone: 'primary' | 'warning' | 'danger' | 'success' | 'info' | 'neutral';
}

export const ACTIONS: Record<AuditAction, ActionInfo> = {
  'user.role_changed': { label: 'Role changed', group: 'User', tone: 'primary' },
  'user.deactivated': { label: 'User deactivated', group: 'User', tone: 'danger' },
  'user.reactivated': { label: 'User reactivated', group: 'User', tone: 'success' },
  'user.renamed': { label: 'User renamed', group: 'User', tone: 'neutral' },
  'task.created': { label: 'Task created', group: 'Task', tone: 'success' },
  'task.updated': { label: 'Task updated', group: 'Task', tone: 'info' },
  'task.deleted': { label: 'Task deleted', group: 'Task', tone: 'danger' },
  'auth.password_reset': { label: 'Password reset', group: 'Auth', tone: 'warning' },
  'auth.login_lockout': { label: 'Login lockout', group: 'Auth', tone: 'warning' },
  'auth.refresh_reuse_detected': { label: 'Token reuse detected', group: 'Auth', tone: 'danger' },
};

export const ACTION_GROUPS: readonly ActionInfo['group'][] = ['User', 'Task', 'Auth'];

export const ENTITY_TYPES: readonly { value: AuditEntityType; label: string }[] = [
  { value: 'user', label: 'User' },
  { value: 'task', label: 'Task' },
  { value: 'auth', label: 'Auth' },
];

export function isAuditAction(value: string | null): value is AuditAction {
  return value !== null && value in ACTIONS;
}

export function isEntityType(value: string | null): value is AuditEntityType {
  return ENTITY_TYPES.some((e) => e.value === value);
}

/** "User #12", "Task #340"; auth events have no entity id. */
export function describeTarget(entry: Pick<AuditLog, 'entity_type' | 'entity_id'>): string {
  const type = ENTITY_TYPES.find((e) => e.value === entry.entity_type)?.label ?? entry.entity_type;
  return entry.entity_id === null ? type : `${type} #${entry.entity_id}`;
}

export type DiffKind = 'added' | 'removed' | 'changed';

export interface DiffRow {
  key: string;
  kind: DiffKind;
  before: unknown;
  after: unknown;
}

const isRecord = (value: unknown): value is Record<string, unknown> =>
  typeof value === 'object' && value !== null && !Array.isArray(value);

/**
 * Compares the `before` and `after` objects of an audit entry key by key. The server stores only the changed
 * fields for updates, a full snapshot for deletions and the created fields for creations, so a key present on one
 * side only is "added" (creation) or "removed" (deletion). Keys whose values are equal are left out.
 */
export function diffEntries(before: AuditLog['before'], after: AuditLog['after']): DiffRow[] {
  const left = isRecord(before) ? before : {};
  const right = isRecord(after) ? after : {};
  const keys = [...new Set([...Object.keys(left), ...Object.keys(right)])];
  const rows: DiffRow[] = [];
  for (const key of keys) {
    const inBefore = key in left;
    const inAfter = key in right;
    if (inBefore && inAfter) {
      if (JSON.stringify(left[key]) !== JSON.stringify(right[key])) {
        rows.push({ key, kind: 'changed', before: left[key], after: right[key] });
      }
    } else if (inBefore) {
      rows.push({ key, kind: 'removed', before: left[key], after: undefined });
    } else {
      rows.push({ key, kind: 'added', before: undefined, after: right[key] });
    }
  }
  return rows;
}

/** `due_date` -> "Due date". */
export function humanizeKey(key: string): string {
  const spaced = key.replace(/[_-]+/g, ' ').trim();
  return spaced.charAt(0).toUpperCase() + spaced.slice(1);
}

/** Display text for a JSON value. `null` and `undefined` are handled by the caller (rendered as an empty marker). */
export function formatValue(value: unknown): string {
  if (typeof value === 'string') return value === '' ? '(empty text)' : value;
  if (typeof value === 'number' || typeof value === 'boolean') return String(value);
  return JSON.stringify(value);
}

const ISO_DATE = /^\d{4}-\d{2}-\d{2}$/;

/** Reads the audit-log filters from the URL defensively: anything unknown in a hand-edited link is dropped. */
export function parseAuditFilters(params: URLSearchParams): AuditLogFilters {
  const actor = Number(params.get('actor_id'));
  const from = params.get('from');
  const to = params.get('to');
  const action = params.get('action');
  const entityType = params.get('entity_type');
  const page = Number(params.get('page'));
  return {
    actor_id: Number.isInteger(actor) && actor >= 1 ? actor : undefined,
    action: isAuditAction(action) ? action : undefined,
    entity_type: isEntityType(entityType) ? entityType : undefined,
    from: from && ISO_DATE.test(from) ? from : undefined,
    to: to && ISO_DATE.test(to) ? to : undefined,
    page: Number.isInteger(page) && page >= 1 ? page : 1,
    per_page: AUDIT_PER_PAGE,
  };
}

export const AUDIT_PER_PAGE = 20;

/** The filters that narrow the list (not paging): decides between "no activity yet" and "nothing matches". */
export const hasAuditFilters = (filters: AuditLogFilters): boolean =>
  Boolean(filters.actor_id || filters.action || filters.entity_type || filters.from || filters.to);

/** "2026-11-27 10:00 UTC": the log and its date filters are both UTC, so the table shows the same clock. */
export function formatUtc(iso: string): string {
  return `${new Date(iso).toISOString().slice(0, 16).replace('T', ' ')} UTC`;
}
