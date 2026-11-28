import { ChevronDown } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
  DropdownMenu,
  DropdownMenuCheckboxItem,
  DropdownMenuContent,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';

export interface MultiSelectOption {
  value: string;
  label: string;
}

interface MultiSelectProps {
  label: string;
  options: readonly MultiSelectOption[];
  value: readonly string[];
  onChange: (value: string[]) => void;
  className?: string;
}

/** A checkbox menu whose trigger reads "Priority", "Priority: High" or "Priority: High +1". */
export function MultiSelect({ label, options, value, onChange, className }: MultiSelectProps) {
  const selected = options.filter((option) => value.includes(option.value));
  const summary =
    selected.length === 0
      ? label
      : `${label}: ${selected[0]?.label}${selected.length > 1 ? ` +${selected.length - 1}` : ''}`;

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button
          variant="outline"
          className={cn(
            'justify-between rounded-md border-input font-normal text-foreground hover:bg-surface-muted',
            selected.length > 0 && 'border-primary text-primary-text',
            className,
          )}
        >
          {summary}
          <ChevronDown className="text-muted-foreground" aria-hidden="true" />
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="start">
        {options.map((option) => (
          <DropdownMenuCheckboxItem
            key={option.value}
            checked={value.includes(option.value)}
            // Keep the menu open so several values can be ticked in one go.
            onSelect={(event) => event.preventDefault()}
            onCheckedChange={(checked) =>
              onChange(checked ? [...value, option.value] : value.filter((item) => item !== option.value))
            }
          >
            {option.label}
          </DropdownMenuCheckboxItem>
        ))}
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
