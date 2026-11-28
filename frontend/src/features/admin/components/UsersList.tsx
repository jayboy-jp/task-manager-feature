import { ArrowDown, ArrowUp, ChevronsUpDown } from 'lucide-react';
import { Link } from 'react-router';
import { UserAvatar } from '@/components/shared/UserAvatar';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDate, formatRelative } from '@/lib/format';
import type { AdminUser, SortOrder, UserRole, UserSort } from '../api';
import { TaskCountsBar } from './TaskCountsBar';
import { ActiveControl, RoleControl } from './UserControls';

export interface UsersListProps {
  users: readonly AdminUser[];
  meId: number;
  busyId: number | null;
  errors: Record<number, string>;
  sort: UserSort | undefined;
  order: SortOrder | undefined;
  wide: boolean;
  onSort: (column: UserSort) => void;
  onRole: (user: AdminUser, role: UserRole) => void;
  onActive: (user: AdminUser, active: boolean) => void;
}

function Identity({ user, isSelf, error }: { user: AdminUser; isSelf: boolean; error?: string }) {
  return (
    <div className="flex min-w-0 items-center gap-3">
      <UserAvatar name={user.name} />
      <div className="min-w-0">
        <p className="flex items-center gap-2 text-sm font-medium">
          <span className="truncate">{user.name}</span>
          {isSelf && <Badge tone="primary">You</Badge>}
        </p>
        <p className="truncate text-xs text-muted-foreground">{user.email}</p>
        {error && (
          <p role="alert" className="mt-1 text-xs font-medium text-danger-text">
            {error}
          </p>
        )}
      </div>
    </div>
  );
}

const lastActive = (user: AdminUser): string =>
  user.last_login_at ? formatRelative(user.last_login_at) : 'Never signed in';

function SortHeader({
  column,
  label,
  sort,
  order,
  onSort,
}: {
  column: UserSort;
  label: string;
  sort: UserSort | undefined;
  order: SortOrder | undefined;
  onSort: (column: UserSort) => void;
}) {
  const active = sort === column;
  const Icon = !active ? ChevronsUpDown : order === 'asc' ? ArrowUp : ArrowDown;
  return (
    <TableHead sort={active ? (order === 'asc' ? 'ascending' : 'descending') : 'none'}>
      <button
        type="button"
        onClick={() => onSort(column)}
        className="-ml-1.5 inline-flex items-center gap-1 rounded-sm px-1.5 py-1 hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring"
      >
        {label}
        <Icon className="size-3.5" aria-hidden="true" />
      </button>
    </TableHead>
  );
}

export function UsersList(props: UsersListProps) {
  const { users, meId, busyId, errors, wide, onRole, onActive } = props;
  const controls = (user: AdminUser) => {
    const isSelf = user.id === meId;
    const busy = busyId === user.id;
    return {
      isSelf,
      role: <RoleControl user={user} isSelf={isSelf} busy={busy} onChange={(role) => onRole(user, role)} />,
      active: (
        <ActiveControl user={user} isSelf={isSelf} busy={busy} onChange={(next) => onActive(user, next)} />
      ),
    };
  };

  if (!wide) {
    return (
      <ul className="flex flex-col gap-3">
        {users.map((user) => {
          const { isSelf, role, active } = controls(user);
          return (
            <li key={user.id} className="flex flex-col gap-4 rounded-lg bg-surface shadow-sm p-4">
              <Identity user={user} isSelf={isSelf} error={errors[user.id]} />
              <div className="flex flex-wrap items-center justify-between gap-3">
                {role}
                {active}
              </div>
              <TaskCountsBar counts={user.task_counts} />
              <div className="flex items-center justify-between text-xs text-muted-foreground">
                <span>{lastActive(user)}</span>
                <Link
                  to={`/admin/tasks?owner_id=${user.id}`}
                  className="font-medium text-primary-text hover:underline"
                >
                  View tasks
                </Link>
              </div>
            </li>
          );
        })}
      </ul>
    );
  }

  return (
    <div className="overflow-hidden rounded-lg bg-surface shadow-sm">
      <Table>
        <TableHeader>
          <TableRow className="hover:bg-transparent">
            <SortHeader
              column="name"
              label="User"
              sort={props.sort}
              order={props.order}
              onSort={props.onSort}
            />
            <SortHeader
              column="role"
              label="Role"
              sort={props.sort}
              order={props.order}
              onSort={props.onSort}
            />
            <TableHead>Active</TableHead>
            <TableHead>Tasks</TableHead>
            <SortHeader
              column="last_login_at"
              label="Last active"
              sort={props.sort}
              order={props.order}
              onSort={props.onSort}
            />
            <SortHeader
              column="created_at"
              label="Joined"
              sort={props.sort}
              order={props.order}
              onSort={props.onSort}
            />
            <TableHead>
              <span className="sr-only">Actions</span>
            </TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {users.map((user) => {
            const { isSelf, role, active } = controls(user);
            return (
              <TableRow key={user.id}>
                <TableCell>
                  <Identity user={user} isSelf={isSelf} error={errors[user.id]} />
                </TableCell>
                <TableCell>{role}</TableCell>
                <TableCell>{active}</TableCell>
                <TableCell>
                  <TaskCountsBar counts={user.task_counts} />
                </TableCell>
                <TableCell className="whitespace-nowrap text-muted-foreground">{lastActive(user)}</TableCell>
                <TableCell className="whitespace-nowrap text-muted-foreground">
                  {formatDate(user.created_at)}
                </TableCell>
                <TableCell className="text-right">
                  <Link
                    to={`/admin/tasks?owner_id=${user.id}`}
                    aria-label={`View tasks of ${user.name}`}
                    className="whitespace-nowrap rounded-sm text-sm font-medium text-primary-text hover:underline"
                  >
                    View tasks
                  </Link>
                </TableCell>
              </TableRow>
            );
          })}
        </TableBody>
      </Table>
    </div>
  );
}
