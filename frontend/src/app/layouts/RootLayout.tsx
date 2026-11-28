import { Outlet } from 'react-router';
import { CustomCursor } from '@/components/shared/CustomCursor';
import { TopProgress } from '@/components/shared/TopProgress';
import { SessionExpiredDialog } from './SessionExpiredDialog';

/** Top of every route: skip link, the top progress bar, the polite route announcer, the session-expired dialog and the decorative cursor ring. */
export default function RootLayout() {
  return (
    <>
      <a
        href="#main-content"
        className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[100] focus:rounded-md focus:bg-primary focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-primary-foreground"
      >
        Skip to content
      </a>
      <div id="route-announcer" role="status" aria-live="polite" className="sr-only" />
      <TopProgress />
      <Outlet />
      <SessionExpiredDialog />
      <CustomCursor />
    </>
  );
}
