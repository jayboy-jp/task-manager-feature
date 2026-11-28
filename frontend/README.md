# TaskFlow frontend

React 19 + TypeScript (strict) + Vite 7 + Tailwind CSS v4 + TanStack Query + React Router 7. UI primitives are
shadcn-style (Radix underneath, `cva` variants). The visual and UX contract is `../docs/ux-spec.md`; the API contract
is `../docs/openapi.yaml`.

## Scripts

| Script                          | What it does                                                                                                                                         |
| ------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| `npm run dev`                   | Vite dev server on :5173, `/api` proxied to `VITE_API_PROXY_TARGET` (default `http://localhost:8080`)                                                |
| `npm run dev:mock`              | Same, against the in-browser MSW mock API (no backend needed); signed out at start                                                                   |
| `npm run build`                 | `tsc -b` then `vite build` (route-level code splitting)                                                                                              |
| `npm run preview`               | Serve the production build on :4173                                                                                                                  |
| `npm run lint` / `format:check` | ESLint (typescript-eslint, react-hooks, jsx-a11y) / Prettier                                                                                         |
| `npm run typecheck`             | `tsc -b --noEmit`                                                                                                                                    |
| `npm test` / `test:watch`       | Vitest + Testing Library + MSW (single worker, low memory)                                                                                           |
| `npm run test:e2e`              | Playwright against a running stack (see End-to-end tests)                                                                                            |
| `npm run gen:api`               | Regenerates `src/lib/api-types.ts` from `../docs/openapi.yaml` (commit the result)                                                                   |
| `npm run shots`                 | Visual QA: mock-mode build into a temp folder, headless Chrome screenshots of the main screens in `.screenshots/` (git-ignored; needs Google Chrome) |

Copy `.env.example` to `.env.local` to change `VITE_*` variables (all optional, build-time, public).

## Layout

```
src/
  main.tsx            boot (starts MSW first when VITE_USE_MOCKS=true)
  app/                App, providers, router (lazy routes), guards, layouts/, pages/ (404, 403, error)
  components/ui/      primitives, one file each, named exports, forwardRef + cva
  components/shared/  app-level pieces: PageHeader, ConfirmDialog/useConfirm, badges, EmptyState, ErrorState ...
  features/<name>/    auth, tasks, dashboard, admin, ai, profile: api.ts (query hooks), pages/, components/
  lib/                api-client, auth-context, api-types (generated), types, format, due, errors, events
  hooks/              use-url-state, use-hotkeys, use-theme, use-debounce, use-media-query, use-page-title
  styles/globals.css  design tokens (light + dark) and the Tailwind theme
  test/               setup, test-utils (renderWithProviders), mocks/ (MSW db + handlers)
```

## Conventions

- **Tokens, not colours.** Use `bg-surface`, `text-muted-foreground`, `border-border`, `bg-primary-soft` ... Never raw
  hex or palette classes. Dark mode is the `.dark` class on `<html>`, set before first paint by `index.html`.
- **Theme.** Two states, dark (the default, regardless of the OS) and light, stored under `tf-theme`; a stored `system`
  or any unreadable value means dark. `useTheme()` gives `{ theme, resolved, setTheme, toggleTheme }`. The change runs
  inside `document.startViewTransition` (top-to-bottom curtain wipe, `theme-wipe-down` in `globals.css`) and is applied
  instantly when the API is missing or `prefers-reduced-motion` is set. `html.theme-switching` suppresses CSS
  transitions while it happens, so use `useTheme` rather than toggling the class by hand.
- **Cursor.** `CustomCursor` (mounted once in `RootLayout`) is a decorative 36 px ring that trails the real pointer (per-frame lerp,
  written straight to the DOM, no state at mouse-move frequency). It only runs under `(min-width: 769px) and (hover: hover) and
(pointer: fine)`, follows without easing under reduced motion, hides when the pointer leaves the window or sits on a focused
  text field. It stays visible during the theme wipe (a `view-transition-name` was tried and drops the blend mode).
- **Motion.** Tokens (`--ease-out`, `--ease-in-out`, `--dur-fast|base|slow`) and the keyframes live in `globals.css`;
  everything is CSS-first and only animates transform, opacity, colour and shadow. Reduced motion removes the
  animations and movement globally. Use the `animate-*` utilities (`animate-rise-in`, `animate-pop-in`, `animate-grow-x`,
  ...), `lift` and `skeleton` instead of one-off keyframes.
- **Server state is TanStack Query**; query keys start with the domain (`['tasks', ...]`, `['admin', 'users', ...]`).
  Task mutations invalidate `['tasks']` and `['admin', 'users']`. Filters, tab, sort, page and the open task live in the
  URL (`useUrlState`).
- **API access** goes through `api` from `@/lib/api-client`: it returns `{ data, meta }`, throws `ApiError`
  (`status`, `code`, `fields`, `requestId`, `retryAfter`), adds the bearer token (kept in memory only) and
  `X-Timezone`, and refreshes the session once (single flight) on `401 token_expired|token_invalid`.
- **Four states everywhere**: skeleton (shaped like the final layout), empty (`EmptyState`), error (`ErrorState` with
  Retry), success. Show `meta` from the list responses, not guesses.
- **Accessibility**: one `<h1>` per page via `PageHeader` (focused on route change, sets `document.title`), labelled
  controls, `aria-*` on custom widgets, no information by colour alone. `jsx-a11y` runs in lint.
- **Errors**: `errorMessage(error)` gives user-facing copy; map `422` `fields` onto inputs with `firstFieldErrors`.
- **Global commands** are app events (`appEvents`): `task:new` (the shell navigates to `/tasks/new`),
  `smart-add:open`, `search:focus`, `shortcuts:help`.

## Adding a feature

1. `src/features/<name>/api.ts`: typed query/mutation hooks over `api`.
2. `src/features/<name>/pages/<Name>Page.tsx` (default export) and a lazy route in `src/app/router.tsx`.
3. Wrap the page in `PageHeader`; use `components/ui` primitives and `components/shared` helpers.
4. Add `src/test/mocks/handlers/<name>.ts` exporting `<name>Handlers = [http...]` (auto-collected by
   `handlers/index.ts`) that behaves like the real API, then test with `renderWithProviders`.

## End-to-end tests

`e2e/` holds a compact Playwright suite that drives the real SPA against the real API (no MSW): sign-in, task CRUD
through the drawer, status and board moves, filters and pagination, role-based UI, password reset through Mailpit,
Smart add, a phone-width layout check, and a **navigation matrix** (`navigation.spec.ts`: for every pair of screens, load
one fresh and click through to the other without a reload; it exists because a screen can pass every unit test and
still crash only when it is opened after another one). It uses the system Chrome and one worker. Start the stack
first, then:

```sh
docker compose up --build -d --wait
E2E_BASE_URL=http://localhost:8080 E2E_MAILPIT_URL=http://localhost:8025 npm run test:e2e
```

Each test signs in again (the refresh cookie rotates, so sessions cannot be shared). A run makes about a dozen logins
and the API allows 30 per 15 minutes per IP, so do not repeat the suite more than twice in that window, or start the
stack with `RATE_LIMIT_ENABLED=false`.

## Mock mode

`npm run dev:mock` runs the SPA against MSW with seeded demo data (`admin@example.com`, `user@example.com`,
`jane@example.com`; passwords in the architecture doc). It starts signed out; in the console, `__mockLogin('admin' | 'user' | 'jane')`
signs in and reloads. Mocks are dead code in a normal build (the flag is replaced at build time).
