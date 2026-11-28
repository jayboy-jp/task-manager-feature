import { useId, type ReactNode } from 'react';
import { Link } from 'react-router';
import { cn } from '@/lib/utils';

interface ListCardProps {
  title: string;
  /** "View all" target; omitted when there is nothing to link to. */
  viewAll?: { href: string; label: string };
  className?: string;
  children: ReactNode;
}

export function ListCard({ title, viewAll, className, children }: ListCardProps) {
  const headingId = useId();
  return (
    <section
      aria-labelledby={headingId}
      className={cn('flex flex-col rounded-lg bg-surface shadow-sm p-5', className)}
    >
      <header className="mb-3 flex items-center justify-between gap-3">
        <h2 id={headingId} className="text-xl font-medium text-foreground">
          {title}
        </h2>
        {viewAll && (
          <Link
            to={viewAll.href}
            className="rounded-sm text-xs font-medium text-primary-text hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
          >
            {viewAll.label}
          </Link>
        )}
      </header>
      {children}
    </section>
  );
}
