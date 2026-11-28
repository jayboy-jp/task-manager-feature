import type { ReactNode } from 'react';
import { usePageTitle } from '@/hooks/use-page-title';
import { cn } from '@/lib/utils';

/** Shared frame of the 403 / 404 / 500 pages: an inline illustration, one h1, one line, actions. */
export function ErrorLayout({
  title,
  description,
  illustration,
  actions,
  reference,
  className,
}: {
  title: string;
  description: string;
  illustration: ReactNode;
  actions: ReactNode;
  reference?: string;
  className?: string;
}) {
  usePageTitle(title);
  return (
    <main
      className={cn(
        'flex min-h-[70dvh] flex-col items-center justify-center gap-4 px-4 py-12 text-center',
        className,
      )}
    >
      {illustration}
      <h1 data-page-title tabIndex={-1} className="text-2xl font-semibold tracking-tight outline-none">
        {title}
      </h1>
      <p className="max-w-md text-sm text-muted-foreground">{description}</p>
      {reference && <p className="font-mono text-xs text-subtle-foreground">Reference: {reference}</p>}
      <div className="mt-2 flex flex-wrap justify-center gap-2">{actions}</div>
    </main>
  );
}

const frame = 'stroke-border-strong fill-surface';

export function LockIllustration() {
  return (
    <svg viewBox="0 0 160 120" aria-hidden="true" className="h-[120px] w-[160px]">
      <ellipse cx="80" cy="106" rx="46" ry="6" className="fill-surface-muted" />
      <path
        d="M58 54V42a22 22 0 0 1 44 0v12"
        fill="none"
        className="stroke-border-strong"
        strokeWidth="6"
        strokeLinecap="round"
      />
      <rect x="46" y="52" width="68" height="50" rx="12" className={frame} strokeWidth="2" />
      <circle cx="80" cy="74" r="6" className="fill-primary" />
      <path d="M80 79v10" className="stroke-primary" strokeWidth="4" strokeLinecap="round" />
    </svg>
  );
}

export function CompassIllustration() {
  return (
    <svg viewBox="0 0 160 120" aria-hidden="true" className="h-[120px] w-[160px]">
      <ellipse cx="80" cy="108" rx="46" ry="6" className="fill-surface-muted" />
      <circle cx="80" cy="56" r="42" className={frame} strokeWidth="2" />
      <circle
        cx="80"
        cy="56"
        r="34"
        fill="none"
        className="stroke-border"
        strokeWidth="2"
        strokeDasharray="3 6"
      />
      <path d="M96 40L86 62 64 72l10-22z" className="fill-primary" />
      <circle cx="80" cy="56" r="3.5" className="fill-surface" />
    </svg>
  );
}

export function CloudIllustration() {
  return (
    <svg viewBox="0 0 160 120" aria-hidden="true" className="h-[120px] w-[160px]">
      <ellipse cx="80" cy="108" rx="46" ry="6" className="fill-surface-muted" />
      <path
        d="M50 82a18 18 0 0 1 2-35 26 26 0 0 1 50-4 20 20 0 0 1 6 39z"
        className={frame}
        strokeWidth="2"
        strokeLinejoin="round"
      />
      <path d="M70 90l-6 12M92 90l6 12" className="stroke-danger" strokeWidth="3" strokeLinecap="round" />
      <path d="M72 64l16 14M88 64L72 78" className="stroke-danger" strokeWidth="3" strokeLinecap="round" />
    </svg>
  );
}
