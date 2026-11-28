import { StatusIcon } from '@/components/shared/StatusIcon';
import { Badge } from '@/components/ui/badge';
import { STATUS_LABELS } from '@/features/tasks/constants';
import type { TaskStatus } from '@/lib/types';

const TONE = { todo: 'neutral', 'in-progress': 'primary', done: 'success' } as const;

export function StatusBadge({ status, className }: { status: TaskStatus; className?: string }) {
  return (
    <Badge tone={TONE[status]} className={className}>
      <StatusIcon status={status} className="size-3.5" />
      {STATUS_LABELS[status]}
    </Badge>
  );
}
