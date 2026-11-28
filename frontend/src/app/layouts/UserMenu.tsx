import { ChevronDown, Keyboard, LogOut, UserRound } from 'lucide-react';
import { useNavigate } from 'react-router';
import { RoleBadge } from '@/components/shared/RoleBadge';
import { UserAvatar } from '@/components/shared/UserAvatar';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAuth } from '@/lib/auth-context';
import { appEvents } from '@/lib/events';

const firstName = (name: string) => name.trim().split(/\s+/)[0] ?? name;

/** "Hello, Jane" in the header: the account menu (profile, shortcuts, sign out). */
export function UserMenu() {
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  if (!user) return null;

  const signOut = async () => {
    await logout();
    navigate('/login', { replace: true });
  };

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <button
          type="button"
          aria-label={`Account menu for ${user.name}`}
          className="flex h-control items-center gap-2 rounded-full pl-1.5 pr-2 text-base text-white transition-colors hover:bg-white/15 data-[state=open]:bg-white/15 sm:pl-3"
        >
          <UserAvatar name={user.name} className="sm:hidden" />
          <span className="max-w-40 truncate max-sm:hidden" aria-hidden="true">
            Hello, <strong className="font-semibold">{firstName(user.name)}</strong>
          </span>
          <ChevronDown className="size-4 shrink-0 max-sm:hidden" aria-hidden="true" />
        </button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-64">
        <DropdownMenuLabel className="font-normal">
          <span className="block truncate text-sm font-medium text-foreground">{user.name}</span>
          <span className="block truncate">{user.email}</span>
          <RoleBadge role={user.role} />
        </DropdownMenuLabel>
        <DropdownMenuSeparator />
        <DropdownMenuItem onSelect={() => navigate('/profile')}>
          <UserRound aria-hidden="true" /> Profile
        </DropdownMenuItem>
        <DropdownMenuItem onSelect={() => appEvents.emit('shortcuts:help')}>
          <Keyboard aria-hidden="true" /> Keyboard shortcuts
        </DropdownMenuItem>
        <DropdownMenuSeparator />
        <DropdownMenuItem onSelect={() => void signOut()}>
          <LogOut aria-hidden="true" /> Sign out
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
