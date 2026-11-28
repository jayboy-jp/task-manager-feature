import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** Inline field message for forms that do not use the `form.tsx` helpers (it is announced when it appears). */
export function FieldError({
  id,
  children,
  className,
}: {
  id?: string;
  children?: ReactNode;
  className?: string;
}) {
  if (!children) return null;
  return (
    <p id={id} role="alert" className={cn('text-xs font-medium text-danger-text', className)}>
      {children}
    </p>
  );
}
