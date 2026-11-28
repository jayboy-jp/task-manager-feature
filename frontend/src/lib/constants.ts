/** localStorage keys (per-viewer conveniences only; the access token is never persisted). */
export const STORAGE_KEYS = {
  theme: 'tf-theme',
  density: 'tf-density',
  shortcuts: 'tf-shortcuts',
  sidebarCollapsed: 'tf-sidebar-collapsed',
} as const;

/** Base path of the API; same-origin (Vite proxy in dev, nginx in Docker). */
export const API_BASE = '/api';

/** Below this width the shell switches to the mobile layout (Tailwind `md`). */
export const MOBILE_QUERY = '(max-width: 767px)';

export const DEMO_MODE = import.meta.env.VITE_DEMO_MODE === 'true';
export const USE_MOCKS = import.meta.env.VITE_USE_MOCKS === 'true';
export const DEV_MAIL_URL: string = import.meta.env.VITE_DEV_MAIL_URL ?? '';
