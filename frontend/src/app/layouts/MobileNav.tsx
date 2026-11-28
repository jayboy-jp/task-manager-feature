import { Menu } from 'lucide-react';
import { useState } from 'react';
import { Logo } from '@/components/shared/Logo';
import { Button } from '@/components/ui/button';
import { Sheet, SheetContent, SheetDescription, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { NavLinks } from './Sidebar';

/** Below 768px the sidebar becomes a left drawer opened from the top bar. */
export function MobileNav() {
  const [open, setOpen] = useState(false);
  return (
    <Sheet open={open} onOpenChange={setOpen}>
      <SheetTrigger asChild>
        <Button
          variant="ghost"
          size="icon"
          className="text-white hover:bg-white/15 active:bg-white/20 md:hidden"
          aria-label="Open navigation"
        >
          <Menu className="size-5" aria-hidden="true" strokeWidth={1.75} />
        </Button>
      </SheetTrigger>
      <SheetContent
        side="left"
        className="gap-2 rounded-r-xl border-0 bg-sidebar p-3 text-white [&>button]:text-white [&>button]:hover:bg-white/15"
      >
        <SheetTitle className="sr-only">Navigation</SheetTitle>
        <SheetDescription className="sr-only">Go to a section of the app</SheetDescription>
        <div className="flex h-11 items-center px-1">
          <Logo />
        </div>
        <NavLinks onNavigate={() => setOpen(false)} />
      </SheetContent>
    </Sheet>
  );
}
