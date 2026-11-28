import { Link, useNavigate } from 'react-router';
import { Button } from '@/components/ui/button';
import { ErrorLayout, LockIllustration } from '@/app/pages/ErrorLayout';

/** Rendered in place (the URL is kept) when a non-admin opens an admin route. */
export default function ForbiddenPage() {
  const navigate = useNavigate();
  return (
    <ErrorLayout
      title="You don't have access to this page"
      description="This area is for admins."
      illustration={<LockIllustration />}
      actions={
        <>
          <Button asChild>
            <Link to="/dashboard">Go to dashboard</Link>
          </Button>
          <Button variant="outline" onClick={() => navigate(-1)}>
            Go back
          </Button>
        </>
      }
    />
  );
}
