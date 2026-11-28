import { useEffect, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { TOPBAR_SLOT_ID } from '@/app/layouts/Topbar';

/** Renders `children` into the top bar's slot (for example a page's search input). Renders nothing until the slot exists. */
export function TopbarPortal({ children }: { children: ReactNode }) {
  const [slot, setSlot] = useState<HTMLElement | null>(null);
  useEffect(() => setSlot(document.getElementById(TOPBAR_SLOT_ID)), []);
  return slot ? createPortal(children, slot) : null;
}
