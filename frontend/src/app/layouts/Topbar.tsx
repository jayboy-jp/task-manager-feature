import { Plus, Sparkles } from 'lucide-react';
import { Logo } from '@/components/shared/Logo';
import { ThemeToggle } from '@/components/shared/ThemeToggle';
import { Button } from '@/components/ui/button';
import { Kbd } from '@/components/ui/kbd';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { appEvents } from '@/lib/events';
import { MobileNav } from './MobileNav';
import { UserMenu } from './UserMenu';

/** DOM id of the slot a page can fill (via `TopbarPortal`) with its search box. */
export const TOPBAR_SLOT_ID = 'topbar-slot';

/** Fixed-height navy gradient header: wordmark left, global actions and the account menu right. */
export function Topbar() {
  return (
    <header className="sticky top-0 z-40 flex h-[var(--header-h)] shrink-0 items-center gap-2 bg-header px-4 text-white md:px-6">
      <MobileNav />
      <Logo className="max-sm:[&>span:last-child]:sr-only" />
      <div id={TOPBAR_SLOT_ID} className="min-w-0 flex-1 md:ml-4" />
      <Tooltip>
        <TooltipTrigger asChild>
          <Button
            variant="outline"
            onClick={() => appEvents.emit('smart-add:open')}
            aria-label="Smart add"
            className="border-white/30 bg-white/10 text-white hover:bg-white/20 max-sm:px-0"
          >
            <Sparkles className="text-[#ffd36e]" aria-hidden="true" />
            <span className="max-sm:hidden">Smart add</span>
          </Button>
        </TooltipTrigger>
        <TooltipContent>
          Describe a task in a sentence <Kbd className="ml-1.5">Q</Kbd>
        </TooltipContent>
      </Tooltip>
      <Tooltip>
        <TooltipTrigger asChild>
          <Button onClick={() => appEvents.emit('task:new')} aria-label="New task" className="max-sm:px-0">
            <Plus aria-hidden="true" />
            <span className="max-sm:hidden">New task</span>
          </Button>
        </TooltipTrigger>
        <TooltipContent>
          New task <Kbd className="ml-1.5">N</Kbd>
        </TooltipContent>
      </Tooltip>
      <ThemeToggle className="text-white hover:bg-white/15 active:bg-white/20 max-sm:hidden" />
      <UserMenu />
    </header>
  );
}
