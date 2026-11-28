import { Slot } from '@radix-ui/react-slot';
import { cva, type VariantProps } from 'class-variance-authority';
import { forwardRef, type ButtonHTMLAttributes } from 'react';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';

export const buttonVariants = cva(
  'relative inline-flex shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-full text-sm font-medium outline-2 outline-offset-0 outline-transparent transition-[background-color,border-color,color,box-shadow,translate,scale,opacity,outline-color,outline-offset] duration-200 ease-out focus-visible:outline-offset-2 focus-visible:outline-ring active:scale-[0.98] disabled:pointer-events-none disabled:opacity-50 aria-disabled:cursor-not-allowed aria-disabled:opacity-50 motion-reduce:active:scale-100 [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*=size-])]:size-4',
  {
    variants: {
      variant: {
        primary:
          'border border-[#4f83ff] bg-button text-primary-foreground shadow-xs hover:-translate-y-px hover:shadow-[shadow:var(--button-glow)] active:translate-y-0 motion-reduce:hover:translate-y-0',
        secondary: 'bg-surface-muted text-foreground hover:bg-border active:bg-border hover:shadow-xs',
        outline: 'border border-primary-hover bg-surface text-primary-text hover:bg-primary-soft',
        ghost: 'text-foreground hover:bg-surface-muted active:bg-border',
        destructive:
          'bg-danger text-danger-foreground shadow-xs hover:-translate-y-px hover:brightness-95 hover:shadow-md active:translate-y-0 active:brightness-90 motion-reduce:hover:translate-y-0',
        link: 'h-auto rounded-sm px-0 text-primary-text underline underline-offset-2 hover:brightness-90',
      },
      size: {
        sm: 'h-8 px-3 text-xs',
        md: 'h-control min-w-control px-4',
        lg: 'h-12 px-6 text-base',
        icon: 'h-control w-control min-w-control',
      },
    },
    defaultVariants: { variant: 'primary', size: 'md' },
  },
);

export interface ButtonProps
  extends ButtonHTMLAttributes<HTMLButtonElement>, VariantProps<typeof buttonVariants> {
  asChild?: boolean;
  /** Shows a spinner, keeps the width, sets `aria-busy` and blocks clicks. */
  loading?: boolean;
}

export const Button = forwardRef<HTMLButtonElement, ButtonProps>(
  (
    { className, variant, size, asChild = false, loading = false, disabled, children, type, ...props },
    ref,
  ) => {
    const classes = cn(buttonVariants({ variant, size }), className);
    if (asChild) {
      return (
        <Slot ref={ref} className={classes} {...props}>
          {children}
        </Slot>
      );
    }
    return (
      <button
        ref={ref}
        type={type ?? 'button'}
        className={classes}
        disabled={disabled || loading}
        aria-busy={loading || undefined}
        {...props}
      >
        <span
          className={cn(
            'inline-flex items-center gap-2 transition-opacity duration-200 ease-out',
            loading && 'opacity-0',
          )}
        >
          {children}
        </span>
        {loading && (
          <span className="absolute inset-0 flex animate-fade-in items-center justify-center">
            <Spinner />
          </span>
        )}
      </button>
    );
  },
);
Button.displayName = 'Button';
