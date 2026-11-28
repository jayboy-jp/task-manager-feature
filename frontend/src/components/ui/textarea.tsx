import { forwardRef, type TextareaHTMLAttributes } from 'react';
import { fieldClasses } from '@/components/ui/input';
import { cn } from '@/lib/utils';

export const Textarea = forwardRef<HTMLTextAreaElement, TextareaHTMLAttributes<HTMLTextAreaElement>>(
  ({ className, rows = 4, ...props }, ref) => (
    <textarea
      ref={ref}
      rows={rows}
      className={cn(fieldClasses, 'min-h-20 resize-y py-2', className)}
      {...props}
    />
  ),
);
Textarea.displayName = 'Textarea';
