import { useEffect } from 'react';
import { APP_NAME } from '@/lib/brand';

let isFirstPage = true;

/**
 * Route-change behaviour (docs/ux-spec.md 5.1): set `document.title` ("Tasks - TaskFlow"), and on every navigation
 * after the first page load scroll to the top, move focus to the page `<h1>` and announce the page in the polite
 * live region (#route-announcer, rendered by RootLayout). On the very first load focus is left alone so the
 * skip link stays the first tab stop. PageHeader calls this; pages with their own `<h1>` call it directly.
 */
export function usePageTitle(title: string): void {
  useEffect(() => {
    document.title = `${title} - ${APP_NAME}`;
    if (isFirstPage) {
      isFirstPage = false;
      return;
    }
    window.scrollTo?.(0, 0);
    document.querySelector<HTMLElement>('[data-page-title]')?.focus({ preventScroll: true });
    const announcer = document.getElementById('route-announcer');
    if (announcer) announcer.textContent = title;
  }, [title]);
}
