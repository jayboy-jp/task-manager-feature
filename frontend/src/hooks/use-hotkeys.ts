import { useEffect, useRef, useSyncExternalStore } from 'react';
import { STORAGE_KEYS } from '@/lib/constants';

// --- the "single-key shortcuts" setting (WCAG 2.1.4: they can be turned off) -------------------------------------
const listeners = new Set<() => void>();

function readEnabled(): boolean {
  try {
    return localStorage.getItem(STORAGE_KEYS.shortcuts) !== 'off';
  } catch {
    return true;
  }
}

export function setShortcutsEnabled(enabled: boolean): void {
  try {
    localStorage.setItem(STORAGE_KEYS.shortcuts, enabled ? 'on' : 'off');
  } catch {
    // ignore: the setting just will not persist
  }
  listeners.forEach((listener) => listener());
}

export function useShortcutsEnabled(): boolean {
  return useSyncExternalStore(
    (listener) => {
      listeners.add(listener);
      return () => listeners.delete(listener);
    },
    readEnabled,
    () => true,
  );
}

// --- the hook ---------------------------------------------------------------------------------------------------
export type HotkeyHandler = (event: KeyboardEvent) => void;

/**
 * Bindings: `'n'`, `'/'`, `'?'`, a two-key sequence `'g d'` (second key within 1 s), or `'mod+enter'`
 * (Cmd on macOS, Ctrl elsewhere). Single keys and sequences are ignored while typing in a field, while a dialog
 * is open, with Ctrl/Alt/Meta held (so browser shortcuts are never hijacked) and when the user turned them off.
 * `mod+...` combinations work inside fields and dialogs (save, create preview).
 */
export function useHotkeys(bindings: Record<string, HotkeyHandler>, enabled = true): void {
  const latest = useRef(bindings);
  latest.current = bindings;
  const shortcutsOn = useShortcutsEnabled();

  useEffect(() => {
    if (!enabled) return;
    let pendingFirst: string | null = null;
    let timer: ReturnType<typeof setTimeout> | undefined;

    const reset = () => {
      pendingFirst = null;
      clearTimeout(timer);
    };

    const onKeyDown = (event: KeyboardEvent) => {
      const key = event.key.toLowerCase();
      const map = latest.current;

      if ((event.metaKey || event.ctrlKey) && !event.altKey) {
        map[`mod+${key}`]?.(event);
        return;
      }
      if (!shortcutsOn || event.ctrlKey || event.altKey || event.metaKey || event.isComposing) return;
      if (isTypingTarget(event.target) || document.querySelector('[role="dialog"],[role="alertdialog"]'))
        return;

      if (pendingFirst) {
        const handler = map[`${pendingFirst} ${key}`];
        reset();
        if (handler) {
          event.preventDefault();
          handler(event);
        }
        return;
      }
      if (Object.keys(map).some((binding) => binding.startsWith(`${key} `))) {
        pendingFirst = key;
        timer = setTimeout(reset, 1000);
        return;
      }
      const handler = map[key];
      if (handler) {
        event.preventDefault();
        handler(event);
      }
    };

    document.addEventListener('keydown', onKeyDown);
    return () => {
      document.removeEventListener('keydown', onKeyDown);
      reset();
    };
  }, [enabled, shortcutsOn]);
}

export function isTypingTarget(target: EventTarget | null): boolean {
  if (!(target instanceof HTMLElement)) return false;
  return target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName);
}
