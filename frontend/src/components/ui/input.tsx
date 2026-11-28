import { forwardRef, type InputHTMLAttributes, type ReactNode } from 'react';
import { cn } from '@/lib/utils';

export const fieldClasses =
  'w-full rounded-md border border-input bg-surface px-3 text-sm text-foreground shadow-xs transition-[border-color,box-shadow,background-color,outline-color] duration-200 ease-out placeholder:text-subtle-foreground hover:border-border-strong focus-visible:border-ring focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60 read-only:bg-surface-muted aria-[invalid=true]:border-danger';

export interface InputProps extends InputHTMLAttributes<HTMLInputElement> {
  /** Decoration inside the field, before the text (an icon). */
  startAdornment?: ReactNode;
  /** Decoration inside the field, after the text (a button or counter). Receives pointer events. */
  endAdornment?: ReactNode;
}

export const Input = forwardRef<HTMLInputElement, InputProps>(
  ({ className, type = 'text', startAdornment, endAdornment, ...props }, ref) => {
    const input = (
      <input
        ref={ref}
        type={type}
        className={cn(
          fieldClasses,
          'h-control',
          startAdornment && 'pl-9',
          endAdornment && 'pr-10',
          !startAdornment && !endAdornment && className,
        )}
        {...props}
      />
    );
    if (!startAdornment && !endAdornment) return input;
    return (
      <div className={cn('relative flex items-center', className)}>
        {startAdornment && (
          <span className="pointer-events-none absolute left-3 flex text-muted-foreground [&_svg]:size-4">
            {startAdornment}
          </span>
        )}
        {input}
        {endAdornment && <span className="absolute right-1.5 flex items-center">{endAdornment}</span>}
      </div>
    );
  },
);
Input.displayName = 'Input';
