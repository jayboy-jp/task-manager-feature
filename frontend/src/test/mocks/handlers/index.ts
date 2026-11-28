import type { RequestHandler } from 'msw';

/**
 * Collects every handler module in this folder (`export const <name>Handlers = [...]`), so a feature adds
 * `handlers/<feature>.ts` and nothing else. Handlers behave like the REAL API (docs/openapi.yaml).
 */
const modules = import.meta.glob<Record<string, unknown>>('./*.ts', { eager: true });

export const handlers: RequestHandler[] = Object.entries(modules)
  .filter(([path]) => !path.endsWith('/index.ts'))
  .flatMap(([, mod]) =>
    Object.entries(mod)
      .filter(([name, value]) => name.endsWith('Handlers') && Array.isArray(value))
      .flatMap(([, value]) => value as RequestHandler[]),
  );
