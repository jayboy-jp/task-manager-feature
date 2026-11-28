import { addDays, format, nextMonday } from 'date-fns';
import { CalendarDays } from 'lucide-react';
import { forwardRef, useState, type InputHTMLAttributes } from 'react';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { formatDate, parseLocalDate } from '@/lib/format';
import { cn } from '@/lib/utils';

const ISO = 'yyyy-MM-dd';

interface DateFieldProps extends Omit<InputHTMLAttributes<HTMLInputElement>, 'value' | 'onChange' | 'type'> {
  /** `YYYY-MM-DD` or `''`. */
  value: string;
  onValueChange: (value: string) => void;
  /** Quick chips (Today, Tomorrow, Next week, Clear). On by default. */
  quickPicks?: boolean;
}

/**
 * The task due-date control: a native `type=date` input (free accessibility, mobile pickers, easy to test) plus
 * quick chips. The value is always a plain `YYYY-MM-DD` string, never a Date, so no time zone can shift it.
 */
export const DateField = forwardRef<HTMLInputElement, DateFieldProps>(
  ({ value, onValueChange, quickPicks = true, className, ...props }, ref) => {
    const now = new Date();
    const picks = [
      { label: 'Today', value: format(now, ISO) },
      { label: 'Tomorrow', value: format(addDays(now, 1), ISO) },
      { label: 'Next week', value: format(nextMonday(now), ISO) },
    ];
    return (
      <div className={cn('flex flex-col gap-2', className)}>
        <Input
          ref={ref}
          type="date"
          value={value}
          onChange={(event) => onValueChange(event.target.value)}
          {...props}
        />
        {quickPicks && (
          <div className="flex flex-wrap gap-1.5" role="group" aria-label="Quick dates">
            {picks.map((pick) => (
              <Button
                key={pick.label}
                variant="outline"
                size="sm"
                disabled={props.disabled}
                onClick={() => onValueChange(pick.value)}
              >
                {pick.label}
              </Button>
            ))}
            <Button
              variant="ghost"
              size="sm"
              disabled={props.disabled || value === ''}
              onClick={() => onValueChange('')}
            >
              Clear
            </Button>
          </div>
        )}
      </div>
    );
  },
);
DateField.displayName = 'DateField';

interface DatePickerProps {
  value: string;
  onValueChange: (value: string) => void;
  placeholder?: string;
  'aria-label'?: string;
  className?: string;
}

/** A compact popover calendar for filters (for example a date range); `DateField` is preferred in forms. */
export function DatePicker({
  value,
  onValueChange,
  placeholder = 'Pick a date',
  className,
  ...props
}: DatePickerProps) {
  const [open, setOpen] = useState(false);
  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger asChild>
        <Button
          variant="outline"
          className={cn('justify-start font-normal', !value && 'text-subtle-foreground', className)}
          {...props}
        >
          <CalendarDays aria-hidden="true" />
          {value ? formatDate(value) : placeholder}
        </Button>
      </PopoverTrigger>
      <PopoverContent className="w-auto p-2">
        <Calendar
          mode="single"
          selected={value ? parseLocalDate(value) : undefined}
          defaultMonth={value ? parseLocalDate(value) : undefined}
          onSelect={(date) => {
            onValueChange(date ? format(date, ISO) : '');
            setOpen(false);
          }}
        />
      </PopoverContent>
    </Popover>
  );
}
