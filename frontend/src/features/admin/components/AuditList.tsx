import { ChevronRight } from 'lucide-react';
import { Fragment, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { formatRelative } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { AuditLog } from '../api';
import { ACTIONS, describeTarget, formatUtc } from '../lib/audit';
import { AuditDetails } from './AuditDetails';

function ActionCell({ entry }: { entry: AuditLog }) {
  const info = ACTIONS[entry.action];
  return (
    <div className="flex flex-col items-start gap-1">
      <Badge tone={info.tone}>{info.label}</Badge>
      <code className="font-mono text-xs text-muted-foreground">{entry.action}</code>
    </div>
  );
}

function ActorCell({ entry }: { entry: AuditLog }) {
  if (!entry.actor) return <span className="text-muted-foreground">System</span>;
  return (
    <div className="min-w-0">
      <p className="truncate text-sm font-medium">{entry.actor.name}</p>
      <p className="truncate text-xs text-muted-foreground">{entry.actor.email}</p>
    </div>
  );
}

function When({ iso }: { iso: string }) {
  return (
    <Tooltip>
      <TooltipTrigger asChild>
        <time dateTime={iso} className="whitespace-nowrap">
          {formatRelative(iso)}
        </time>
      </TooltipTrigger>
      <TooltipContent>{formatUtc(iso)}</TooltipContent>
    </Tooltip>
  );
}

function Chevron({
  open,
  controls,
  label,
  onToggle,
}: {
  open: boolean;
  controls: string;
  label: string;
  onToggle: () => void;
}) {
  return (
    <button
      type="button"
      aria-expanded={open}
      aria-controls={controls}
      aria-label={label}
      onClick={onToggle}
      className="grid size-8 place-items-center rounded-md text-muted-foreground hover:bg-surface-muted hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring"
    >
      <ChevronRight
        className={cn('size-4 transition-transform duration-150', open && 'rotate-90')}
        aria-hidden="true"
      />
    </button>
  );
}

/** A wide table, or cards on a phone. One entry can be expanded at a time per row; state is local (not in the URL). */
export function AuditList({ entries, wide }: { entries: readonly AuditLog[]; wide: boolean }) {
  const [open, setOpen] = useState<ReadonlySet<number>>(new Set());
  const toggle = (id: number) =>
    setOpen((current) => {
      const next = new Set(current);
      if (!next.delete(id)) next.add(id);
      return next;
    });
  const label = (entry: AuditLog) =>
    `${open.has(entry.id) ? 'Hide' : 'Show'} details of ${ACTIONS[entry.action].label} ${describeTarget(entry)}`;

  if (!wide) {
    return (
      <ul className="flex flex-col gap-3">
        {entries.map((entry) => (
          <li key={entry.id} className="rounded-lg bg-surface shadow-sm p-4">
            <div className="flex items-start justify-between gap-3">
              <ActionCell entry={entry} />
              <Chevron
                open={open.has(entry.id)}
                controls={`audit-${entry.id}`}
                label={label(entry)}
                onToggle={() => toggle(entry.id)}
              />
            </div>
            <div className="mt-3 grid gap-1 text-xs text-muted-foreground">
              <ActorCell entry={entry} />
              <p>
                {describeTarget(entry)} · <When iso={entry.created_at} />
              </p>
            </div>
            <div
              id={`audit-${entry.id}`}
              hidden={!open.has(entry.id)}
              className="mt-4 border-t border-border pt-4"
            >
              {open.has(entry.id) && <AuditDetails entry={entry} />}
            </div>
          </li>
        ))}
      </ul>
    );
  }

  return (
    <div className="overflow-hidden rounded-lg bg-surface shadow-sm">
      <Table>
        <TableHeader>
          <TableRow className="hover:bg-transparent">
            <TableHead>When</TableHead>
            <TableHead>Actor</TableHead>
            <TableHead>Action</TableHead>
            <TableHead>Target</TableHead>
            <TableHead>IP</TableHead>
            <TableHead>
              <span className="sr-only">Details</span>
            </TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {entries.map((entry) => {
            const expanded = open.has(entry.id);
            return (
              <Fragment key={entry.id}>
                <TableRow className={cn(expanded && 'border-b-0 bg-surface-muted/40')}>
                  <TableCell className="text-muted-foreground">
                    <When iso={entry.created_at} />
                  </TableCell>
                  <TableCell>
                    <ActorCell entry={entry} />
                  </TableCell>
                  <TableCell>
                    <ActionCell entry={entry} />
                  </TableCell>
                  <TableCell className="whitespace-nowrap">{describeTarget(entry)}</TableCell>
                  <TableCell className="font-mono text-xs text-muted-foreground">
                    {entry.ip ?? 'Unknown'}
                  </TableCell>
                  <TableCell className="text-right">
                    <Chevron
                      open={expanded}
                      controls={`audit-${entry.id}`}
                      label={label(entry)}
                      onToggle={() => toggle(entry.id)}
                    />
                  </TableCell>
                </TableRow>
                <TableRow
                  id={`audit-${entry.id}`}
                  hidden={!expanded}
                  className="bg-surface-muted/40 hover:bg-surface-muted/40"
                >
                  <TableCell colSpan={6} className="px-6 pb-5 pt-1">
                    {expanded && <AuditDetails entry={entry} />}
                  </TableCell>
                </TableRow>
              </Fragment>
            );
          })}
        </TableBody>
      </Table>
    </div>
  );
}
