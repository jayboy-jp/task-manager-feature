import { ArrowDownNarrowWide, ArrowUpNarrowWide, SlidersHorizontal, X } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { MultiSelect } from '@/components/ui/multi-select';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useMediaQuery } from '@/hooks/use-media-query';
import type { TaskStatus } from '@/lib/types';
import { cn } from '@/lib/utils';
import { useOwnerOptions } from '../api';
import {
  CATEGORIES,
  CATEGORY_LABELS,
  DUE_LABELS,
  DUE_VALUES,
  PRIORITIES,
  PRIORITY_LABELS,
  SORT_LABELS,
  SORT_VALUES,
  STATUS_LABELS,
  STATUSES,
  type DueFilter,
  type SortKey,
} from '../constants';
import { activeFilterCount, type CategoryFilterValue, type TaskFilters, type TaskView } from '../filters';

const ANY = 'any';

interface TaskToolbarProps {
  filters: TaskFilters;
  view: TaskView;
  /** Admin "all tasks" scope: shows the owner filter. Never true for regular users. */
  showOwner: boolean;
  /** `meta.status_counts` of the current list, `undefined` while loading. */
  counts: Record<TaskStatus, number> | undefined;
  onChange: (patch: Partial<TaskFilters>) => void;
  onClear: () => void;
}

function StatusTabs({
  filters,
  counts,
  onChange,
}: Pick<TaskToolbarProps, 'filters' | 'counts' | 'onChange'>) {
  const selected = filters.status.length === 1 ? filters.status[0] : null;
  const all = filters.status.length === 0;
  const total = counts ? STATUSES.reduce((sum, status) => sum + counts[status], 0) : undefined;
  const tabs: {
    key: string;
    label: string;
    count: number | undefined;
    active: boolean;
    status: TaskStatus[];
  }[] = [
    { key: 'all', label: 'All', count: total, active: all, status: [] },
    ...STATUSES.map((status) => ({
      key: status,
      label: STATUS_LABELS[status],
      count: counts?.[status],
      active: selected === status,
      status: [status],
    })),
  ];
  return (
    <div role="group" aria-label="Filter by status" className="flex flex-wrap gap-2">
      {tabs.map((tab) => (
        <button
          key={tab.key}
          type="button"
          aria-pressed={tab.active}
          onClick={() => onChange({ status: tab.status })}
          className={cn(
            'inline-flex h-9 items-center gap-2 rounded-full border border-transparent px-4 text-sm font-medium shadow-sm transition-colors duration-150',
            tab.active
              ? 'bg-navy text-navy-foreground'
              : 'bg-surface text-foreground hover:border-primary-hover hover:text-primary-text',
          )}
        >
          {tab.label}
          {tab.count !== undefined && (
            <span
              className={cn(
                'min-w-6 rounded-full px-1.5 text-center text-xs font-semibold tabular-nums',
                tab.active ? 'bg-surface text-foreground' : 'bg-surface-muted text-muted-foreground',
              )}
              aria-label={`${tab.count} tasks`}
            >
              {tab.count}
            </span>
          )}
        </button>
      ))}
    </div>
  );
}

function FilterFields({
  filters,
  showOwner,
  onChange,
  stacked,
}: Pick<TaskToolbarProps, 'filters' | 'showOwner' | 'onChange'> & { stacked: boolean }) {
  const owners = useOwnerOptions(showOwner);
  const ownerKnown = owners.data?.users.some((user) => user.id === filters.ownerId) ?? false;
  const order = filters.order;
  return (
    <div className={cn('flex gap-2', stacked ? 'flex-col items-stretch' : 'flex-wrap items-center')}>
      <MultiSelect
        label="Priority"
        value={filters.priority}
        onChange={(priority) => onChange({ priority: priority as TaskFilters['priority'] })}
        options={PRIORITIES.map((value) => ({ value, label: PRIORITY_LABELS[value] }))}
      />
      <MultiSelect
        label="Category"
        value={filters.category}
        onChange={(category) => onChange({ category: category as CategoryFilterValue[] })}
        options={[...CATEGORIES, 'none' as const].map((value) => ({ value, label: CATEGORY_LABELS[value] }))}
      />
      <Select
        value={filters.due ?? ANY}
        onValueChange={(value) => onChange({ due: value === ANY ? null : (value as DueFilter) })}
      >
        <SelectTrigger aria-label="Due date" className={stacked ? undefined : 'w-40'}>
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value={ANY}>Due: any time</SelectItem>
          {DUE_VALUES.map((value) => (
            <SelectItem key={value} value={value}>
              Due: {DUE_LABELS[value]}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>
      {showOwner && (
        <Select
          value={filters.ownerId === null ? ANY : String(filters.ownerId)}
          onValueChange={(value) => onChange({ ownerId: value === ANY ? null : Number(value) })}
        >
          <SelectTrigger aria-label="Owner" className={stacked ? undefined : 'w-44'}>
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            <SelectItem value={ANY}>Owner: anyone</SelectItem>
            {filters.ownerId !== null && !ownerKnown && (
              <SelectItem value={String(filters.ownerId)}>Owner: user #{filters.ownerId}</SelectItem>
            )}
            {owners.data?.users.map((user) => (
              <SelectItem key={user.id} value={String(user.id)}>
                {user.name}
                {user.is_active ? '' : ' (deactivated)'}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      )}
      <div className="flex items-center gap-1">
        <Select value={filters.sort} onValueChange={(sort) => onChange({ sort: sort as SortKey })}>
          <SelectTrigger aria-label="Sort by" className={stacked ? undefined : 'w-48'}>
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {SORT_VALUES.map((value) => (
              <SelectItem key={value} value={value}>
                Sort: {SORT_LABELS[value]}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
        <Button
          variant="outline"
          size="icon"
          className="rounded-md border-input text-foreground hover:bg-surface-muted"
          aria-label={
            order === 'asc'
              ? 'Sort order: ascending. Switch to descending'
              : 'Sort order: descending. Switch to ascending'
          }
          onClick={() => onChange({ order: order === 'asc' ? 'desc' : 'asc' })}
        >
          {order === 'asc' ? (
            <ArrowUpNarrowWide aria-hidden="true" />
          ) : (
            <ArrowDownNarrowWide aria-hidden="true" />
          )}
        </Button>
      </div>
    </div>
  );
}

/** Removable chips repeating every active filter, so nothing narrows the list invisibly. */
function FilterChips({ filters, showOwner, onChange, onClear }: Omit<TaskToolbarProps, 'view' | 'counts'>) {
  const owners = useOwnerOptions(showOwner && filters.ownerId !== null);
  const chips: { key: string; label: string; remove: () => void }[] = [];
  if (filters.q) chips.push({ key: 'q', label: `Search: "${filters.q}"`, remove: () => onChange({ q: '' }) });
  if (filters.status.length > 1) {
    chips.push({
      key: 'status',
      label: `Status: ${filters.status.map((s) => STATUS_LABELS[s]).join(', ')}`,
      remove: () => onChange({ status: [] }),
    });
  }
  for (const priority of filters.priority) {
    chips.push({
      key: `priority-${priority}`,
      label: `Priority: ${PRIORITY_LABELS[priority]}`,
      remove: () => onChange({ priority: filters.priority.filter((p) => p !== priority) }),
    });
  }
  for (const category of filters.category) {
    chips.push({
      key: `category-${category}`,
      label: `Category: ${CATEGORY_LABELS[category]}`,
      remove: () => onChange({ category: filters.category.filter((c) => c !== category) }),
    });
  }
  if (filters.due) {
    chips.push({
      key: 'due',
      label: `Due: ${DUE_LABELS[filters.due]}`,
      remove: () => onChange({ due: null }),
    });
  }
  if (showOwner && filters.ownerId !== null) {
    const name = owners.data?.users.find((user) => user.id === filters.ownerId)?.name;
    chips.push({
      key: 'owner',
      label: `Owner: ${name ?? `user #${filters.ownerId}`}`,
      remove: () => onChange({ ownerId: null }),
    });
  }
  if (chips.length === 0) return null;
  return (
    <ul aria-label="Active filters" className="flex flex-wrap items-center gap-1.5">
      {chips.map((chip) => (
        <li key={chip.key}>
          <Badge tone="primary" className="gap-1 pr-1">
            {chip.label}
            <button
              type="button"
              aria-label={`Remove filter ${chip.label}`}
              onClick={chip.remove}
              className="grid size-4 place-items-center rounded-sm hover:bg-primary/15"
            >
              <X className="size-3" aria-hidden="true" />
            </button>
          </Badge>
        </li>
      ))}
      <li>
        <Button variant="link" size="sm" onClick={onClear}>
          Clear all
        </Button>
      </li>
    </ul>
  );
}

export function TaskToolbar({ filters, view, showOwner, counts, onChange, onClear }: TaskToolbarProps) {
  const inline = useMediaQuery('(min-width: 1280px)', false);
  // The search box is not part of the popover, so it is not counted in the badge.
  const popoverCount = activeFilterCount({ ...filters, q: '', status: [] });
  return (
    <div className="sticky top-[var(--header-h)] z-20 -mx-4 flex flex-col gap-3 bg-background/90 px-4 py-3 backdrop-blur md:-mx-5 md:px-5">
      <div className="flex flex-wrap items-center justify-between gap-2">
        {view === 'list' ? <StatusTabs filters={filters} counts={counts} onChange={onChange} /> : <span />}
        {inline ? (
          <FilterFields filters={filters} showOwner={showOwner} onChange={onChange} stacked={false} />
        ) : (
          <Popover>
            <PopoverTrigger asChild>
              <Button variant="outline">
                <SlidersHorizontal aria-hidden="true" />
                Filters
                {popoverCount > 0 && (
                  <Badge tone="primary" aria-label={`${popoverCount} active`}>
                    {popoverCount}
                  </Badge>
                )}
              </Button>
            </PopoverTrigger>
            <PopoverContent align="end" className="w-80">
              <FilterFields filters={filters} showOwner={showOwner} onChange={onChange} stacked />
            </PopoverContent>
          </Popover>
        )}
      </div>
      <FilterChips filters={filters} showOwner={showOwner} onChange={onChange} onClear={onClear} />
    </div>
  );
}
