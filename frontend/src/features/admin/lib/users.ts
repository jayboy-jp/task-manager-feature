import type { AdminUser, AdminUserFilters, SortOrder, UserRole, UserSort } from '../api';

export const USER_SORTS: readonly UserSort[] = ['created_at', 'name', 'email', 'last_login_at', 'role'];
export const DEFAULT_PER_PAGE = 20;

/** Reads the users-page filters from the URL defensively: anything unknown in a hand-edited link is dropped. */
export function parseUserFilters(params: URLSearchParams): AdminUserFilters {
  const role = params.get('role');
  const active = params.get('is_active');
  const sort = params.get('sort');
  const page = Number(params.get('page'));
  return {
    q: (params.get('q') ?? '').trim().slice(0, 100) || undefined,
    role: role === 'admin' || role === 'user' ? role : undefined,
    is_active: active === 'true' ? true : active === 'false' ? false : undefined,
    sort: USER_SORTS.includes(sort as UserSort) ? (sort as UserSort) : 'created_at',
    order: params.get('order') === 'asc' ? 'asc' : 'desc',
    page: Number.isInteger(page) && page >= 1 ? page : 1,
    per_page: DEFAULT_PER_PAGE,
  };
}

/** Clicking a sorted column flips it; a new column starts ascending for text and descending for dates. */
export function nextSort(
  current: { sort?: UserSort; order?: SortOrder },
  column: UserSort,
): { sort: UserSort; order: SortOrder } {
  if (current.sort === column) return { sort: column, order: current.order === 'asc' ? 'desc' : 'asc' };
  return { sort: column, order: column === 'created_at' || column === 'last_login_at' ? 'desc' : 'asc' };
}

export const SELF_PROTECTED = "You can't change your own role or status.";
export const LAST_ADMIN_PROTECTED = 'At least one active admin is required.';

export type UserChange =
  { kind: 'role'; user: AdminUser; role: UserRole } | { kind: 'deactivate'; user: AdminUser };

const firstWord = (name: string): string => name.trim().split(/\s+/)[0] ?? name;

/** The wording of docs/ux-spec.md 5.9, plus the toast that follows a success. */
export function describeChange(change: UserChange): {
  title: string;
  body: string;
  confirmLabel: string;
  tone: 'default' | 'danger';
  success: string;
} {
  const { user } = change;
  const first = firstWord(user.name);
  if (change.kind === 'deactivate') {
    return {
      title: `Deactivate ${user.name}?`,
      body: `${first} is signed out everywhere and cannot sign in. Their tasks are kept. This takes effect immediately.`,
      confirmLabel: 'Deactivate',
      tone: 'danger',
      success: `${user.name} was deactivated`,
    };
  }
  if (change.role === 'admin') {
    return {
      title: `Make ${user.name} an admin?`,
      body: "Admins can see and manage every user's tasks and read the audit log. This takes effect immediately.",
      confirmLabel: 'Make admin',
      tone: 'default',
      success: `${first} is now an admin`,
    };
  }
  return {
    title: `Remove admin access for ${first}?`,
    body: `${first} will only see their own tasks. This takes effect immediately.`,
    confirmLabel: 'Remove admin access',
    tone: 'danger',
    success: `${first} is no longer an admin`,
  };
}
