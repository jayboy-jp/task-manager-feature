import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { initials } from '@/lib/format';
import { cn } from '@/lib/utils';

const HUES = [255, 235, 215, 160, 75, 25] as const;
const SIZES = { 20: 'size-5 text-[9px]', 24: 'size-6 text-[10px]', 32: 'size-8 text-xs' } as const;

/** Deterministic tint (one of 6) from the name, so a person keeps their colour everywhere. */
function hueFor(name: string): number {
  let hash = 0;
  for (const char of name) hash = (hash * 31 + char.charCodeAt(0)) >>> 0;
  return HUES[hash % HUES.length] ?? 255;
}

interface UserAvatarProps {
  name: string;
  size?: keyof typeof SIZES;
  className?: string;
}

export function UserAvatar({ name, size = 32, className }: UserAvatarProps) {
  return (
    <Avatar className={cn(SIZES[size], className)}>
      <AvatarFallback
        aria-hidden="true"
        style={{ '--h': hueFor(name) } as React.CSSProperties}
        className="bg-[oklch(0.92_0.05_var(--h))] text-[oklch(0.4_0.13_var(--h))] dark:bg-[oklch(0.32_0.07_var(--h))] dark:text-[oklch(0.88_0.08_var(--h))]"
      >
        {initials(name)}
      </AvatarFallback>
    </Avatar>
  );
}
