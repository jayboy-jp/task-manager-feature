import { APP_NAME } from '@/lib/brand';
import { cn } from '@/lib/utils';

/**
 * The brand mark: a blue rounded square holding a check whose tail swings into a "flow" arc, plus a small amber
 * spark. Inline SVG (no image request). It is drawn for the dark gradient surfaces of the header, the drawer and
 * the sign-in screens, so the wordmark is always white.
 */
export function Logo({ showName = true, className }: { showName?: boolean; className?: string }) {
  return (
    <span className={cn('inline-flex items-center gap-2.5 text-white', className)}>
      <svg viewBox="0 0 36 36" className="size-8 shrink-0" aria-hidden="true">
        <defs>
          <linearGradient id="logo-fill" x1="18" y1="0" x2="18" y2="36" gradientUnits="userSpaceOnUse">
            <stop stopColor="#4f83ff" />
            <stop offset="1" stopColor="#1d53c9" />
          </linearGradient>
        </defs>
        <rect width="36" height="36" rx="10" fill="url(#logo-fill)" />
        <path
          d="M9.5 19l5.5 5.5L26.5 12"
          fill="none"
          stroke="white"
          strokeWidth="3.4"
          strokeLinecap="round"
          strokeLinejoin="round"
        />
        <circle cx="27.5" cy="27" r="2.6" fill="#f5a623" />
      </svg>
      {showName ? (
        <span className="text-xl font-bold leading-none tracking-tight">{APP_NAME}</span>
      ) : (
        <span className="sr-only">{APP_NAME}</span>
      )}
    </span>
  );
}
