import { forwardRef, type HTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

interface CardProps extends HTMLAttributes<HTMLDivElement> {
  /** A lift on hover, for cards that are clickable as a whole. */
  interactive?: boolean;
  /** The pale blue gradient card with a blue border, for KPIs and helper panels. */
  highlight?: boolean;
}

/** White, 15px radius, soft shadow at rest (docs/ux-spec.md "Visual identity"). */
export const Card = forwardRef<HTMLDivElement, CardProps>(
  ({ className, interactive, highlight, ...props }, ref) => (
    <div
      ref={ref}
      className={cn(
        'rounded-lg bg-surface text-foreground shadow-sm transition-[box-shadow,translate,border-color,background-color] duration-200 ease-out',
        highlight && 'border border-[var(--highlight-border)] bg-highlight',
        interactive && 'hover:-translate-y-0.5 hover:shadow-md motion-reduce:hover:translate-y-0',
        className,
      )}
      {...props}
    />
  ),
);
Card.displayName = 'Card';

export const CardHeader = forwardRef<HTMLDivElement, HTMLAttributes<HTMLDivElement>>(
  ({ className, ...props }, ref) => (
    <div ref={ref} className={cn('flex flex-col gap-1 p-[var(--card-p)] pb-0', className)} {...props} />
  ),
);
CardHeader.displayName = 'CardHeader';

export const CardTitle = forwardRef<HTMLHeadingElement, HTMLAttributes<HTMLHeadingElement>>(
  ({ className, children, ...props }, ref) => (
    <h3 ref={ref} className={cn('text-xl font-medium leading-7 tracking-tight', className)} {...props}>
      {children}
    </h3>
  ),
);
CardTitle.displayName = 'CardTitle';

export const CardDescription = forwardRef<HTMLParagraphElement, HTMLAttributes<HTMLParagraphElement>>(
  ({ className, ...props }, ref) => (
    <p ref={ref} className={cn('text-sm text-muted-foreground', className)} {...props} />
  ),
);
CardDescription.displayName = 'CardDescription';

export const CardContent = forwardRef<HTMLDivElement, HTMLAttributes<HTMLDivElement>>(
  ({ className, ...props }, ref) => (
    <div ref={ref} className={cn('p-[var(--card-p)]', className)} {...props} />
  ),
);
CardContent.displayName = 'CardContent';

export const CardFooter = forwardRef<HTMLDivElement, HTMLAttributes<HTMLDivElement>>(
  ({ className, ...props }, ref) => (
    <div ref={ref} className={cn('flex items-center gap-2 p-[var(--card-p)] pt-0', className)} {...props} />
  ),
);
CardFooter.displayName = 'CardFooter';
