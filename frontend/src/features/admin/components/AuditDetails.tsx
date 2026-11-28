import { Copy } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import type { AuditLog } from '../api';
import { formatValue, humanizeKey } from '../lib/audit';
import { AuditDiff } from './AuditDiff';

async function copyRequestId(id: string): Promise<void> {
  try {
    await navigator.clipboard.writeText(id);
    toast.success('Request ID copied');
  } catch {
    toast.error("Couldn't copy. Select the ID and copy it by hand.");
  }
}

/** The expanded part of an entry: the diff, then metadata, user agent and the request id with a Copy button. */
export function AuditDetails({ entry }: { entry: AuditLog }) {
  const metadata = Object.entries(entry.metadata ?? {});
  return (
    <div className="flex flex-col gap-4">
      <AuditDiff entry={entry} />
      {metadata.length > 0 && (
        <dl className="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-[max-content_1fr]">
          {metadata.map(([key, value]) => (
            <div key={key} className="contents">
              <dt className="text-muted-foreground">{humanizeKey(key)}</dt>
              <dd className="break-all font-mono text-xs leading-5">{formatValue(value)}</dd>
            </div>
          ))}
        </dl>
      )}
      <dl className="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-[max-content_1fr]">
        <dt className="text-muted-foreground">User agent</dt>
        <dd className="break-all text-xs leading-5">{entry.user_agent ?? 'Not recorded'}</dd>
        <dt className="text-muted-foreground">Request ID</dt>
        <dd className="flex items-center gap-2">
          {entry.request_id ? (
            <>
              <code className="break-all font-mono text-xs">{entry.request_id}</code>
              <Button
                variant="ghost"
                size="sm"
                aria-label={`Copy request ID ${entry.request_id}`}
                onClick={() => void copyRequestId(entry.request_id as string)}
              >
                <Copy aria-hidden="true" />
                Copy
              </Button>
            </>
          ) : (
            <span className="text-xs">Not recorded</span>
          )}
        </dd>
      </dl>
    </div>
  );
}
