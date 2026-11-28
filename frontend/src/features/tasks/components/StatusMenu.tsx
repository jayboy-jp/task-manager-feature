import { ChevronDown } from 'lucide-react';
import { StatusIcon } from '@/components/shared/StatusIcon';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuRadioGroup,
  DropdownMenuRadioItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { Task, TaskStatus } from '@/lib/types';
import { cn } from '@/lib/utils';
import { STATUS_LABELS, STATUSES } from '../constants';

interface StatusMenuProps {
  task: Task;
  onChange: (task: Task, status: TaskStatus) => void;
  /** Icon only (narrow table cells); the label stays available to assistive technology. */
  compact?: boolean;
}

/** The quick status change: a pill showing the current status that opens To do / In progress / Done. */
export function StatusMenu({ task, onChange, compact = false }: StatusMenuProps) {
  return (
    <DropdownMenu>
      <DropdownMenuTrigger
        aria-label={`Status: ${STATUS_LABELS[task.status]}. Change status`}
        className={cn(
          'inline-flex h-7 items-center gap-1.5 rounded-full border border-transparent px-1.5 text-xs font-medium text-muted-foreground transition-colors duration-150 hover:border-border hover:bg-surface-muted hover:text-foreground data-[state=open]:border-border data-[state=open]:bg-surface-muted',
          !compact && 'pr-2',
        )}
      >
        <StatusIcon status={task.status} />
        {!compact && STATUS_LABELS[task.status]}
        {!compact && <ChevronDown className="size-3.5" aria-hidden="true" />}
      </DropdownMenuTrigger>
      <DropdownMenuContent align="start">
        <DropdownMenuRadioGroup
          value={task.status}
          onValueChange={(next) => onChange(task, next as TaskStatus)}
        >
          {STATUSES.map((status) => (
            <DropdownMenuRadioItem key={status} value={status}>
              <StatusIcon status={status} className="size-4" />
              {STATUS_LABELS[status]}
            </DropdownMenuRadioItem>
          ))}
        </DropdownMenuRadioGroup>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
