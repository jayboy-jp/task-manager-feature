import * as CheckboxPrimitive from '@radix-ui/react-checkbox';
import { Check, Minus } from 'lucide-react';
import { forwardRef, type ComponentPropsWithoutRef, type ElementRef } from 'react';
import { cn } from '@/lib/utils';

export const Checkbox = forwardRef<
  ElementRef<typeof CheckboxPrimitive.Root>,
  ComponentPropsWithoutRef<typeof CheckboxPrimitive.Root>
>(({ className, ...props }, ref) => (
  <CheckboxPrimitive.Root
    ref={ref}
    className={cn(
      'peer grid size-5 shrink-0 place-items-center rounded-sm border border-input bg-surface transition-[background-color,border-color,box-shadow] duration-200 ease-out hover:border-border-strong disabled:cursor-not-allowed disabled:opacity-60 data-[state=checked]:border-primary data-[state=checked]:bg-primary data-[state=indeterminate]:border-primary data-[state=indeterminate]:bg-primary aria-[invalid=true]:border-danger',
      className,
    )}
    {...props}
  >
    <CheckboxPrimitive.Indicator className="animate-check-in text-primary-foreground">
      {props.checked === 'indeterminate' ? (
        <Minus className="size-3.5" strokeWidth={3} aria-hidden="true" />
      ) : (
        <Check className="size-3.5" strokeWidth={3} aria-hidden="true" />
      )}
    </CheckboxPrimitive.Indicator>
  </CheckboxPrimitive.Root>
));
Checkbox.displayName = 'Checkbox';
