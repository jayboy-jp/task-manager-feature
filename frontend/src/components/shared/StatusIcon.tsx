import type { TaskStatus } from '@/lib/types';
import { cn } from '@/lib/utils';

const TONE: Record<TaskStatus, string> = {
  todo: 'text-input',
  'in-progress': 'text-primary',
  done: 'text-success',
};

/** Empty ring (to do), half-filled ring (in progress), filled circle with a check that draws in 200ms (done). */
export function StatusIcon({ status, className }: { status: TaskStatus; className?: string }) {
  return (
    <svg viewBox="0 0 20 20" aria-hidden="true" className={cn('size-5 shrink-0', TONE[status], className)}>
      {status === 'done' ? (
        <>
          <circle cx="10" cy="10" r="9" fill="currentColor" />
          <path
            d="M6 10.4l2.8 2.8L14 7.6"
            fill="none"
            stroke="white"
            strokeWidth="2"
            strokeLinecap="round"
            strokeLinejoin="round"
            strokeDasharray="24"
            className="animate-draw"
          />
        </>
      ) : (
        <>
          <circle cx="10" cy="10" r="8" fill="none" stroke="currentColor" strokeWidth="2" />
          {status === 'in-progress' && <path d="M10 2a8 8 0 0 1 0 16z" fill="currentColor" />}
        </>
      )}
    </svg>
  );
}
