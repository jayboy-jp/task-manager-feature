import { Badge } from '@/components/ui/badge';
import { CATEGORY_LABELS } from '@/features/tasks/constants';
import type { TaskCategory } from '@/lib/types';

const HUE: Record<TaskCategory, number | null> = {
  work: 255,
  personal: 20,
  study: 215,
  health: 160,
  finance: 90,
  home: 45,
  other: null, // uses the neutral --input token
};

interface CategoryBadgeProps {
  category: TaskCategory | null;
  /** Render "None" for a missing category instead of nothing. */
  showNone?: boolean;
  className?: string;
}

/** A neutral chip with a small decorative dot; the word carries the meaning. */
export function CategoryBadge({ category, showNone = false, className }: CategoryBadgeProps) {
  if (category === null && !showNone) return null;
  const hue = category ? HUE[category] : null;
  return (
    <Badge tone="neutral" className={className}>
      <span
        aria-hidden="true"
        className="size-2 shrink-0 rounded-full bg-input"
        style={hue === null ? undefined : { backgroundColor: `oklch(0.68 0.14 ${hue})` }}
      />
      {CATEGORY_LABELS[category ?? 'none']}
    </Badge>
  );
}
