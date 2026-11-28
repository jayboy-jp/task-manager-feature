import { Regex, Sparkles } from 'lucide-react';
import { Badge } from '@/components/ui/badge';

/** Honest provenance of AI output: Claude, or the local rule-based parser (`heuristic` in the API). */
export function SourceBadge({ source }: { source: 'claude' | 'heuristic' }) {
  return source === 'claude' ? (
    <Badge tone="primary">
      <Sparkles aria-hidden="true" strokeWidth={1.75} />
      Claude
    </Badge>
  ) : (
    <Badge tone="neutral">
      <Regex aria-hidden="true" strokeWidth={1.75} />
      Rule-based
    </Badge>
  );
}
