import type { HTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

/** Skeletons mirror the final layout. Decorative, so hidden from assistive tech. */
export function Skeleton({ className, ...props }: HTMLAttributes<HTMLDivElement>) {
  return (
    <div aria-hidden="true" className={cn('skeleton rounded-md bg-primary-soft/70', className)} {...props} />
  );
}
