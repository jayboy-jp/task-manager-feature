import { Sparkles } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { SourceBadge } from '@/components/shared/SourceBadge';
import { Button } from '@/components/ui/button';
import { useSuggestAttributes, type AttributeSuggestion } from '@/features/ai/api';
import { CATEGORY_LABELS, PRIORITY_LABELS } from '../constants';

const MIN_TITLE_LENGTH = 3;

interface SuggestAttributesProps {
  title: string;
  description: string;
  /** Called only when the user presses Apply: nothing is ever applied automatically. */
  onApply: (suggestion: AttributeSuggestion) => void;
}

/**
 * "Suggest with AI": asks POST /ai/suggest for a priority and category and shows them with the reason.
 * The user accepts (Apply) or ignores (Dismiss) them; a failure never blocks saving the task.
 */
export function SuggestAttributes({ title, description, onApply }: SuggestAttributesProps) {
  const { mutate, reset, data: result, isPending, isError } = useSuggestAttributes();
  // The suggestion belongs to the text it was made for: editing the title afterwards makes it stale.
  const askedFor = useRef('');
  useEffect(() => {
    if (result && askedFor.current !== title.trim()) reset();
  }, [title, result, reset]);

  function ask() {
    askedFor.current = title.trim();
    mutate({ title: title.trim(), ...(description.trim() && { description: description.trim() }) });
  }

  return (
    <div className="flex flex-col gap-2">
      <div>
        <Button
          variant="outline"
          size="sm"
          loading={isPending}
          disabled={title.trim().length < MIN_TITLE_LENGTH}
          onClick={ask}
        >
          <Sparkles className="text-primary-text" aria-hidden="true" />
          Suggest with AI
        </Button>
      </div>
      {isError && (
        <p role="status" className="text-xs text-muted-foreground">
          Suggestions are unavailable right now. You can still set priority and category yourself.
        </p>
      )}
      {result && (
        <div
          role="status"
          className="flex flex-col gap-2 rounded-lg border border-primary/30 bg-primary-soft p-3 text-sm"
        >
          <div className="flex flex-wrap items-center gap-2">
            <span className="font-medium">
              Suggested: {PRIORITY_LABELS[result.priority]} priority
              {result.category ? `, ${CATEGORY_LABELS[result.category]}` : ''}
            </span>
            <SourceBadge source={result.source} />
          </div>
          {result.rationale && <p className="text-muted-foreground">{result.rationale}</p>}
          <div className="flex gap-2">
            <Button
              size="sm"
              onClick={() => {
                onApply(result);
                reset();
              }}
            >
              Apply
            </Button>
            <Button size="sm" variant="ghost" onClick={() => reset()}>
              Dismiss
            </Button>
          </div>
        </div>
      )}
    </div>
  );
}
