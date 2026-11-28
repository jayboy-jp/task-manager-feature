import { ChevronDown, ChevronsUp, ChevronUp, Equal } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { PRIORITY_LABELS } from '@/features/tasks/constants';
import type { TaskPriority } from '@/lib/types';

const CONFIG = {
  low: { tone: 'neutral', Icon: ChevronDown },
  medium: { tone: 'info', Icon: Equal },
  high: { tone: 'warning', Icon: ChevronUp },
  urgent: { tone: 'danger', Icon: ChevronsUp },
} as const;

/** Colour never stands alone: every priority pairs an icon with its word. Urgent is the one solid chip. */
export function PriorityBadge({ priority, className }: { priority: TaskPriority; className?: string }) {
  const { tone, Icon } = CONFIG[priority];
  return (
    <Badge tone={tone} solid={priority === 'urgent'} className={className}>
      <Icon aria-hidden="true" strokeWidth={1.75} />
      {PRIORITY_LABELS[priority]}
    </Badge>
  );
}
