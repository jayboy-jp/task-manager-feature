import { X } from 'lucide-react';
import { useId, useMemo } from 'react';
import { EmptyState } from '@/components/shared/EmptyState';
import { ErrorState } from '@/components/shared/ErrorState';
import { PageHeader } from '@/components/shared/PageHeader';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Pagination } from '@/components/ui/pagination';
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectLabel,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { useMediaQuery } from '@/hooks/use-media-query';
import { useUrlState } from '@/hooks/use-url-state';
import { useAuditLogs, useUserOptions } from '../api';
import { AuditList } from '../components/AuditList';
import { ACTION_GROUPS, ACTIONS, ENTITY_TYPES, hasAuditFilters, parseAuditFilters } from '../lib/audit';

const ANY = 'any';

function FilterField({ label, children }: { label: string; children: (id: string) => React.ReactNode }) {
  const id = useId();
  return (
    <div className="flex flex-col gap-1.5">
      <Label htmlFor={id} className="text-xs text-muted-foreground">
        {label}
      </Label>
      {children(id)}
    </div>
  );
}

function RowsSkeleton() {
  return (
    <div
      role="status"
      aria-label="Loading activity"
      className="flex flex-col gap-3 rounded-lg bg-surface shadow-sm p-4"
    >
      {[0, 1, 2, 3, 4, 5].map((i) => (
        <Skeleton key={i} className="h-10 w-full" />
      ))}
    </div>
  );
}

export default function AdminAuditLogPage() {
  const { params, update } = useUrlState();
  const filters = useMemo(() => parseAuditFilters(params), [params]);
  const wide = useMediaQuery('(min-width: 768px)');
  const users = useUserOptions();
  const query = useAuditLogs(filters);
  const data = query.data;
  const filtered = hasAuditFilters(filters);

  return (
    <div className="mx-auto flex w-full max-w-6xl flex-col gap-5">
      <PageHeader
        breadcrumb={[{ label: 'Admin' }]}
        title="Audit log"
        count={data ? data.meta.total : undefined}
        description="Admin changes to other people's data and security events. Newest first, append-only."
      />

      <div className="flex flex-wrap items-end gap-3">
        <FilterField label="Actor">
          {(id) => (
            <Select
              value={filters.actor_id ? String(filters.actor_id) : ANY}
              onValueChange={(value) => update({ actor_id: value === ANY ? null : value, page: null })}
            >
              <SelectTrigger id={id} className="w-52">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value={ANY}>Anyone</SelectItem>
                {users.data?.items.map((user) => (
                  <SelectItem key={user.id} value={String(user.id)}>
                    {user.name}
                    {user.is_active ? '' : ' (deactivated)'}
                  </SelectItem>
                ))}
                {filters.actor_id && !users.data?.items.some((u) => u.id === filters.actor_id) && (
                  <SelectItem value={String(filters.actor_id)}>User #{filters.actor_id}</SelectItem>
                )}
              </SelectContent>
            </Select>
          )}
        </FilterField>

        <FilterField label="Action">
          {(id) => (
            <Select
              value={filters.action ?? ANY}
              onValueChange={(value) => update({ action: value === ANY ? null : value, page: null })}
            >
              <SelectTrigger id={id} className="w-52">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value={ANY}>Any action</SelectItem>
                {ACTION_GROUPS.map((group) => (
                  <SelectGroup key={group}>
                    <SelectLabel>{group}</SelectLabel>
                    {Object.entries(ACTIONS)
                      .filter(([, info]) => info.group === group)
                      .map(([value, info]) => (
                        <SelectItem key={value} value={value}>
                          {info.label}
                        </SelectItem>
                      ))}
                  </SelectGroup>
                ))}
              </SelectContent>
            </Select>
          )}
        </FilterField>

        <FilterField label="Entity type">
          {(id) => (
            <Select
              value={filters.entity_type ?? ANY}
              onValueChange={(value) => update({ entity_type: value === ANY ? null : value, page: null })}
            >
              <SelectTrigger id={id} className="w-40">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem value={ANY}>Any type</SelectItem>
                {ENTITY_TYPES.map((type) => (
                  <SelectItem key={type.value} value={type.value}>
                    {type.label}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          )}
        </FilterField>

        <FilterField label="From (UTC)">
          {(id) => (
            <Input
              id={id}
              type="date"
              className="w-40"
              value={filters.from ?? ''}
              max={filters.to}
              onChange={(event) => update({ from: event.target.value, page: null })}
            />
          )}
        </FilterField>
        <FilterField label="To (UTC)">
          {(id) => (
            <Input
              id={id}
              type="date"
              className="w-40"
              value={filters.to ?? ''}
              min={filters.from}
              onChange={(event) => update({ to: event.target.value, page: null })}
            />
          )}
        </FilterField>

        {filtered && (
          <Button
            variant="ghost"
            onClick={() =>
              update({ actor_id: null, action: null, entity_type: null, from: null, to: null, page: null })
            }
          >
            <X aria-hidden="true" />
            Clear
          </Button>
        )}
      </div>

      {data ? (
        data.items.length > 0 ? (
          <div
            aria-busy={query.isFetching}
            className={query.isFetching ? 'opacity-70 transition-opacity' : 'transition-opacity'}
          >
            <AuditList entries={data.items} wide={wide} />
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
            <EmptyState title={filtered ? 'No activity matches these filters.' : 'No admin activity yet.'} />
          </div>
        )
      ) : query.isError ? (
        <div className="rounded-lg bg-surface shadow-sm">
          <ErrorState
            error={query.error}
            title="We couldn't load the audit log"
            onRetry={() => void query.refetch()}
          />
        </div>
      ) : (
        <RowsSkeleton />
      )}
    </div>
  );
}
