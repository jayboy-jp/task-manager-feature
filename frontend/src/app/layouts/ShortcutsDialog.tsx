import { useEffect, useState } from 'react';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Kbd } from '@/components/ui/kbd';
import { useAuth } from '@/lib/auth-context';
import { appEvents } from '@/lib/events';

const isMac = typeof navigator !== 'undefined' && /mac/i.test(navigator.platform);
const MOD = isMac ? '⌘' : 'Ctrl';

interface Shortcut {
  keys: string[];
  label: string;
  adminOnly?: boolean;
}

const SHORTCUTS: Shortcut[] = [
  { keys: ['N'], label: 'New task' },
  { keys: ['Q'], label: 'Smart add' },
  { keys: ['/'], label: 'Focus search' },
  { keys: ['G', 'D'], label: 'Go to Dashboard' },
  { keys: ['G', 'T'], label: 'Go to Tasks' },
  { keys: ['G', 'U'], label: 'Go to Users', adminOnly: true },
  { keys: ['G', 'L'], label: 'Go to Audit log', adminOnly: true },
  { keys: ['V'], label: 'Toggle list and board' },
  { keys: ['?'], label: 'Show this help' },
  { keys: ['Esc'], label: 'Close dialog, drawer or menu' },
  { keys: [MOD, 'Enter'], label: 'Save the form' },
];

/** The `?` cheat sheet. Opened by the `shortcuts:help` event (key `?` and the user menu). */
export function ShortcutsDialog() {
  const [open, setOpen] = useState(false);
  const { isAdmin } = useAuth();
  useEffect(() => appEvents.on('shortcuts:help', () => setOpen(true)), []);

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogContent size="sm">
        <DialogHeader>
          <DialogTitle>Keyboard shortcuts</DialogTitle>
          <DialogDescription>Single-key shortcuts can be turned off in Profile.</DialogDescription>
        </DialogHeader>
        <dl className="flex flex-col divide-y divide-border">
          {SHORTCUTS.filter((shortcut) => !shortcut.adminOnly || isAdmin).map((shortcut) => (
            <div key={shortcut.label} className="flex items-center justify-between gap-4 py-2">
              <dt className="text-sm">{shortcut.label}</dt>
              <dd className="flex items-center gap-1">
                {shortcut.keys.map((key, index) => (
                  <span key={key} className="flex items-center gap-1">
                    {index > 0 && <span className="text-xs text-muted-foreground">then</span>}
                    <Kbd>{key}</Kbd>
                  </span>
                ))}
              </dd>
            </div>
          ))}
        </dl>
      </DialogContent>
    </Dialog>
  );
}
