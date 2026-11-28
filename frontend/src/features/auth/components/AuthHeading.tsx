import type { ReactNode } from 'react';
import { usePageTitle } from '@/hooks/use-page-title';

interface AuthHeadingProps {
  title: string;
  description?: ReactNode;
}

/** The auth screens have no PageHeader, so this is their one focusable `<h1>` (the shell moves focus to it). */
export function AuthHeading({ title, description }: AuthHeadingProps) {
  usePageTitle(title);
  return (
    <header className="mb-6 text-center">
      <h1
        data-page-title
        tabIndex={-1}
        className="text-2xl font-medium leading-8 tracking-tight outline-none"
      >
        {title}
      </h1>
      {description && <p className="mt-2 text-base text-muted-foreground">{description}</p>}
    </header>
  );
}
