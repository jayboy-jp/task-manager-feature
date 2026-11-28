import { isRouteErrorResponse, useRouteError } from 'react-router';
import { Button } from '@/components/ui/button';
import { CloudIllustration, ErrorLayout } from '@/app/pages/ErrorLayout';
import NotFoundPage from '@/app/pages/NotFoundPage';
import { requestIdOf } from '@/lib/errors';

/** Router `errorElement`: anything that throws while rendering a route lands here instead of a white screen. */
export default function ErrorPage() {
  const error = useRouteError();
  if (isRouteErrorResponse(error) && error.status === 404) return <NotFoundPage />;
  return (
    <ErrorLayout
      title="Something went wrong on our side"
      description="Try again in a moment. If it keeps happening, quote the reference below."
      illustration={<CloudIllustration />}
      reference={requestIdOf(error)}
      actions={
        <>
          <Button onClick={() => window.location.reload()}>Try again</Button>
          {/* A plain anchor on purpose: a full load recovers even when the router state is what broke. */}
          <Button variant="outline" asChild>
            <a href="/dashboard">Go to dashboard</a>
          </Button>
        </>
      }
    />
  );
}
