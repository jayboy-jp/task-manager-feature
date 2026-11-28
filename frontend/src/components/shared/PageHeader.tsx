import { ChevronRight } from 'lucide-react';
import { Fragment, type ReactNode } from 'react';
import { Link } from 'react-router';
import { usePageTitle } from '@/hooks/use-page-title';
import { cn } from '@/lib/utils';

interface PageHeaderProps {
  title: string;
  description?: ReactNode;
  /** Muted count after the title, for example "12 tasks". */
  count?: ReactNode;
  actions?: ReactNode;
  /** Trail above the title; the current page is the title itself, so it is not repeated here. */
  breadcrumb?: readonly { label: string; to?: string }[];
  className?: string;
}

/**
 * One per page. The `<h1>` is focusable (tabIndex -1) because the app shell moves focus to it on every route
 * change (see AppLayout), which is how keyboard and screen-reader users learn the page changed.
 */
export function PageHeader({ title, description, count, actions, breadcrumb, className }: PageHeaderProps) {
  usePageTitle(title);
  return (
    <div className={cn('flex flex-wrap items-start justify-between gap-3', className)}>
      <div className="min-w-0">
        {breadcrumb && breadcrumb.length > 0 && (
          <nav aria-label="Breadcrumb" className="mb-1">
            <ol className="flex items-center gap-1 text-sm text-label">
              {breadcrumb.map((crumb) => (
                <Fragment key={crumb.label}>
                  <li>
                    {crumb.to ? (
                      <Link
                        to={crumb.to}
                        className="rounded-sm font-medium text-muted-foreground hover:text-primary-text"
                      >
                        {crumb.label}
                      </Link>
                    ) : (
                      <span className="font-medium text-muted-foreground">{crumb.label}</span>
                    )}
                  </li>
                  <ChevronRight className="size-3.5" aria-hidden="true" />
                </Fragment>
              ))}
            </ol>
          </nav>
        )}
        <h1
          data-page-title
          tabIndex={-1}
          className="text-[28px] font-semibold leading-9 tracking-tight outline-none"
        >
          {title}
          {count !== undefined && (
            <span className="ml-2 text-lg font-normal text-muted-foreground">{count}</span>
          )}
        </h1>
        {description && <p className="mt-0.5 text-base text-muted-foreground">{description}</p>}
      </div>
      {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
    </div>
  );
}
