import * as RadioGroupPrimitive from '@radix-ui/react-radio-group';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export interface SegmentedOption<T extends string> {
  value: T;
  label: ReactNode;
  icon?: ReactNode;
  disabled?: boolean;
}

interface SegmentedControlProps<T extends string> {
  value: T;
  onValueChange: (value: T) => void;
  options: readonly SegmentedOption<T>[];
  /** Required: the group has no visible name of its own. */
  'aria-label': string;
  className?: string;
  disabled?: boolean;
  size?: 'sm' | 'md';
}

/** Single choice with arrow-key roving focus (a radio group underneath, so screen readers announce "n of m"). */
export function SegmentedControl<T extends string>({
  value,
  onValueChange,
  options,
  className,
  disabled,
  size = 'md',
  ...props
}: SegmentedControlProps<T>) {
  return (
    <RadioGroupPrimitive.Root
      value={value}
      onValueChange={(next) => onValueChange(next as T)}
      disabled={disabled}
      aria-label={props['aria-label']}
      orientation="horizontal"
      className={cn('inline-flex items-center gap-2', className)}
    >
      {options.map((option) => (
        <RadioGroupPrimitive.Item
          key={option.value}
          value={option.value}
          disabled={option.disabled}
          className={cn(
            'inline-flex items-center justify-center gap-1.5 whitespace-nowrap border border-transparent bg-surface font-medium text-foreground shadow-sm transition-[background-color,color,border-color,scale] duration-200 ease-out active:scale-[0.97] motion-reduce:active:scale-100 hover:border-primary-hover hover:text-primary-text disabled:opacity-50 data-[state=checked]:bg-navy data-[state=checked]:text-navy-foreground data-[state=checked]:hover:border-transparent data-[state=checked]:hover:text-navy-foreground [&_svg]:size-4',
            size === 'sm' ? 'h-8 rounded-full px-3 text-xs' : 'h-control rounded-[14px] px-5 text-sm',
          )}
        >
          {option.icon}
          {option.label}
        </RadioGroupPrimitive.Item>
      ))}
    </RadioGroupPrimitive.Root>
  );
}
