import { Calendar, CalendarClock, CalendarDays, CalendarX } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { describeDue } from '@/lib/due';
import type { TaskStatus } from '@/lib/types';
import { cn } from '@/lib/utils';

const ICONS = { overdue: CalendarX, today: CalendarClock, soon: CalendarDays, later: Calendar } as const;

interface DueDateChipProps {
  dueDate: string | null;
  status: TaskStatus;
  className?: string;
}

/** Plain-language urgency: "Overdue - 3 d", "Today", "Tomorrow", "Fri", "5 Dec". Done tasks are neutral. */
export function DueDateChip({ dueDate, status, className }: DueDateChipProps) {
  const info = describeDue(dueDate, status);
  if (info.kind === 'none') {
    return <span className={cn('text-xs text-subtle-foreground', className)}>{info.label}</span>;
  }
  const Icon = ICONS[info.kind];
  return (
    <Badge tone={info.tone === 'none' ? 'neutral' : info.tone} className={className}>
      <Icon aria-hidden="true" strokeWidth={1.75} />
      <time dateTime={dueDate ?? undefined}>{info.label}</time>
    </Badge>
  );
}
