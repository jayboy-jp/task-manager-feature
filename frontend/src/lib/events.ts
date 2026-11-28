/** Tiny typed pub/sub for cross-component commands (keyboard shortcuts, topbar buttons) that have no common ancestor. */
export interface AppEventMap {
  /** Open the new-task drawer; optionally preselect a status. */
  'task:new': { status?: 'todo' | 'in-progress' | 'done' } | undefined;
  'smart-add:open': undefined;
  'search:focus': undefined;
  'shortcuts:help': undefined;
  /** The API could not be reached (true) or answered (false). Drives the offline banner. */
  'api:reachable': boolean;
}

type Handler<K extends keyof AppEventMap> = (payload: AppEventMap[K]) => void;

class Emitter {
  private handlers = new Map<keyof AppEventMap, Set<Handler<keyof AppEventMap>>>();

  on<K extends keyof AppEventMap>(event: K, handler: Handler<K>): () => void {
    const set = this.handlers.get(event) ?? new Set();
    set.add(handler as Handler<keyof AppEventMap>);
    this.handlers.set(event, set);
    return () => set.delete(handler as Handler<keyof AppEventMap>);
  }

  emit<K extends keyof AppEventMap>(
    event: K,
    ...payload: undefined extends AppEventMap[K] ? [payload?: AppEventMap[K]] : [payload: AppEventMap[K]]
  ): void {
    this.handlers.get(event)?.forEach((handler) => handler(payload[0] as AppEventMap[K]));
  }
}

export const appEvents = new Emitter();
