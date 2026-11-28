import { Search } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { ConfirmDialog } from '@/components/shared/ConfirmDialog';
import { EmptyState } from '@/components/shared/EmptyState';
import { ErrorState } from '@/components/shared/ErrorState';
import { PageHeader } from '@/components/shared/PageHeader';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { useDebounce } from '@/hooks/use-debounce';
import { useMediaQuery } from '@/hooks/use-media-query';
import { useUrlState } from '@/hooks/use-url-state';
import { useAuth } from '@/lib/auth-context';
import { appEvents } from '@/lib/events';
import { useAdminUsers } from '../api';
import { UsersList } from '../components/UsersList';
import { describeChange, nextSort, parseUserFilters } from '../lib/users';
import { useUserChanges } from '../use-user-changes';

const ALL = 'all';

function RowsSkeleton() {
  return (
    <div
      role="status"
      aria-label="Loading users"
      className="flex flex-col gap-2 rounded-lg bg-surface shadow-sm p-4"
    >
      {[0, 1, 2, 3, 4].map((i) => (
        <div key={i} className="flex items-center gap-4">
          <Skeleton className="size-8 rounded-full" />
          <Skeleton className="h-8 flex-1" />
          <Skeleton className="h-8 w-28" />
        </div>
      ))}
    </div>
  );
}

export default function AdminUsersPage() {
  const { user: me } = useAuth();
  const { params, update } = useUrlState();
  const filters = useMemo(() => parseUserFilters(params), [params]);
  const wide = useMediaQuery('(min-width: 768px)');

  // The box types freely; the URL (and so the request) follows 300 ms after the last keystroke.
  const [search, setSearch] = useState(filters.q ?? '');
  const debounced = useDebounce(search.trim(), 300);
  const searchRef = useRef<HTMLInputElement>(null);
  useEffect(() => {
    if (debounced !== (filters.q ?? '')) update({ q: debounced, page: null });
    // Only the debounced text drives the URL; reacting to `filters.q` would fight the user's typing.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [debounced]);
  useEffect(() => appEvents.on('search:focus', () => searchRef.current?.focus()), []);

  const query = useAdminUsers(filters);
  const changes = useUserChanges();
  const copy = changes.pending ? describeChange(changes.pending) : null;
  const filtered = Boolean(filters.q || filters.role || filters.is_active !== undefined);
  const data = query.data;

  return (
    <div className="mx-auto flex w-full max-w-6xl flex-col gap-5">
      <PageHeader
        breadcrumb={[{ label: 'Admin' }]}
        title="Users"
        count={data ? data.meta.total : undefined}
        description="Roles and access for everyone who can sign in."
      />

      <div className="flex flex-wrap items-center gap-3">
        <div className="w-full sm:w-72">
          <Input
            ref={searchRef}
            type="search"
            aria-label="Search users"
            placeholder="Search name or email"
            maxLength={100}
            startAdornment={<Search aria-hidden="true" />}
            value={search}
            onChange={(event) => setSearch(event.target.value)}
          />
        </div>
        <Select
          value={filters.role ?? ALL}
          onValueChange={(value) => update({ role: value === ALL ? null : value, page: null })}
        >
          <SelectTrigger aria-label="Filter by role" className="w-36">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value={ALL}>All roles</SelectItem>
            <SelectItem value="admin">Admins</SelectItem>
            <SelectItem value="user">Users</SelectItem>
          </SelectContent>
        </Select>
        <Select
          value={filters.is_active === undefined ? ALL : String(filters.is_active)}
          onValueChange={(value) => update({ is_active: value === ALL ? null : value, page: null })}
        >
          <SelectTrigger aria-label="Filter by status" className="w-40">
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value={ALL}>Any status</SelectItem>
            <SelectItem value="true">Active</SelectItem>
            <SelectItem value="false">Deactivated</SelectItem>
          </SelectContent>
        </Select>
      </div>

      {data ? (
        data.items.length > 0 ? (
          <div
            aria-busy={query.isFetching}
            className={query.isFetching ? 'opacity-70 transition-opacity' : 'transition-opacity'}
          >
            <UsersList
              users={data.items}
              meId={me?.id ?? 0}
              busyId={changes.busyId}
              errors={changes.errors}
              sort={filters.sort}
              order={filters.order}
              wide={wide}
              onSort={(column) => update(nextSort(filters, column))}
              onRole={changes.requestRole}
              onActive={changes.requestActive}
            />
            <Pagination
              className="mt-4"
              page={data.meta.page}
              perPage={data.meta.per_page}
              total={data.meta.total}
              onPageChange={(page) => update({ page: page > 1 ? page : null }, { replace: false })}
            />
          </div>
        ) : (
          <div className="rounded-lg bg-surface shadow-sm">
            <EmptyState
              title="No users match."
              description={filtered ? 'Try a different search or clear the filters.' : undefined}
            />
          </div>
        )
      ) : query.isError ? (
        <div className="rounded-lg bg-surface shadow-sm">
          <ErrorState
            error={query.error}
            title="We couldn't load the users"
            onRetry={() => void query.refetch()}
          />
        </div>
      ) : (
        <RowsSkeleton />
      )}

      <ConfirmDialog
        open={copy !== null}
        title={copy?.title ?? ''}
        body={copy?.body}
        confirmLabel={copy?.confirmLabel}
        tone={copy?.tone}
        onConfirm={changes.confirm}
        onCancel={changes.cancel}
      />
    </div>
  );
}
