import { RotateCw } from 'lucide-react';
import { Illustration } from '@/components/shared/EmptyState';
import { Button } from '@/components/ui/button';
import { errorMessage, requestIdOf } from '@/lib/errors';
import { cn } from '@/lib/utils';

interface ErrorStateProps {
  /** The thrown value; its message and request id are shown. */
  error?: unknown;
  title?: string;
  onRetry?: () => void;
  className?: string;
}

/** What happened, a Retry button, and the request id to quote when it is known. */
export function ErrorState({ error, title = "We couldn't load this", onRetry, className }: ErrorStateProps) {
  const requestId = requestIdOf(error);
  return (
    <div role="alert" className={cn('flex flex-col items-center gap-3 px-4 py-12 text-center', className)}>
      <Illustration variant="error" />
      <div className="max-w-sm">
        <h2 className="text-base font-semibold">{title}</h2>
        <p className="mt-1 text-sm text-muted-foreground">{errorMessage(error)}</p>
        {requestId && <p className="mt-2 font-mono text-xs text-subtle-foreground">Reference: {requestId}</p>}
      </div>
      {onRetry && (
        <Button variant="outline" onClick={onRetry}>
          <RotateCw aria-hidden="true" />
          Retry
        </Button>
      )}
    </div>
  );
}
