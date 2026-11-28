import { Moon, Sun } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTheme } from '@/hooks/use-theme';
import { cn } from '@/lib/utils';

/**
 * One bare icon button that flips dark <-> light (there is deliberately no "system" state): the sun while light,
 * the moon while dark. No visible text, tooltip or title; the aria-label is only for screen readers.
 */
export function ThemeToggle({ className }: { className?: string }) {
  const { theme, toggleTheme } = useTheme();
  const other = theme === 'dark' ? 'light' : 'dark';
  return (
    <Button
      variant="ghost"
      size="icon"
      onClick={toggleTheme}
      aria-label={`Theme: ${theme === 'dark' ? 'Dark' : 'Light'}. Click to switch to ${other}.`}
      className={cn('group/theme', className)}
    >
      {theme === 'dark' ? (
        <Moon
          aria-hidden="true"
          className="size-5 transition-transform duration-300 ease-out group-hover/theme:-rotate-12"
          strokeWidth={1.75}
        />
      ) : (
        <Sun
          aria-hidden="true"
          className="size-5 transition-transform duration-300 ease-out group-hover/theme:rotate-45"
          strokeWidth={1.75}
        />
      )}
    </Button>
  );
}
