import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** 160x120 inline illustration in the brand tokens: a tray with a faint sparkle. Shared by the empty and error states. */
export function Illustration({
  variant = 'empty',
  className,
}: {
  variant?: 'empty' | 'error';
  className?: string;
}) {
  return (
    <svg viewBox="0 0 160 120" aria-hidden="true" className={cn('h-[120px] w-[160px]', className)}>
      <ellipse cx="80" cy="104" rx="52" ry="7" className="fill-surface-muted" />
      <rect
        x="34"
        y="34"
        width="92"
        height="64"
        rx="12"
        className="fill-surface stroke-border-strong"
        strokeWidth="2"
      />
      <rect x="46" y="48" width="44" height="6" rx="3" className="fill-border-strong" />
      <rect x="46" y="62" width="68" height="6" rx="3" className="fill-surface-muted" />
      <rect x="46" y="76" width="52" height="6" rx="3" className="fill-surface-muted" />
      {variant === 'empty' ? (
        <g className="stroke-primary" fill="none" strokeWidth="2.5" strokeLinecap="round">
          <path d="M118 18v14M111 25h14" />
          <path d="M30 40v8M26 44h8" className="stroke-input" />
        </g>
      ) : (
        <g className="stroke-danger" fill="none" strokeWidth="2.5" strokeLinecap="round">
          <circle cx="118" cy="26" r="11" className="fill-danger-soft" />
          <path d="M118 21v6M118 31v.5" />
        </g>
      )}
    </svg>
  );
}

interface EmptyStateProps {
  title: string;
  description?: ReactNode;
  /** One primary action, plus optionally a secondary one. */
  action?: ReactNode;
  className?: string;
  illustration?: ReactNode;
}

export function EmptyState({ title, description, action, className, illustration }: EmptyStateProps) {
  return (
    <div className={cn('flex flex-col items-center gap-3 px-4 py-12 text-center', className)}>
      {illustration ?? <Illustration />}
      <div className="max-w-sm">
        <h2 className="text-base font-semibold">{title}</h2>
        {description && <p className="mt-1 text-sm text-muted-foreground">{description}</p>}
      </div>
      {action && <div className="mt-1 flex flex-wrap justify-center gap-2">{action}</div>}
    </div>
  );
}
