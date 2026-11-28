import { useSyncExternalStore } from 'react';

/**
 * A new or edited task is flashed for two seconds (ux-spec 5.6). The id lives in a tiny external store
 * so the drawer, the smart-add dialog and the list can coordinate without prop drilling.
 */
const HIGHLIGHT_MS = 2000;

let current: number | null = null;
let timer: ReturnType<typeof setTimeout> | undefined;
const listeners = new Set<() => void>();

function emit(): void {
  listeners.forEach((listener) => listener());
}

export function flashTask(id: number): void {
  current = id;
  clearTimeout(timer);
  timer = setTimeout(() => {
    current = null;
    emit();
  }, HIGHLIGHT_MS);
  emit();
}

function subscribe(listener: () => void): () => void {
  listeners.add(listener);
  return () => listeners.delete(listener);
}

export function useFlashedTask(): number | null {
  return useSyncExternalStore(
    subscribe,
    () => current,
    () => null,
  );
}
