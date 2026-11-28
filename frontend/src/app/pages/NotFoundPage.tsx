import { Link, useNavigate } from 'react-router';
import { Button } from '@/components/ui/button';
import { CompassIllustration, ErrorLayout } from '@/app/pages/ErrorLayout';

export default function NotFoundPage() {
  const navigate = useNavigate();
  return (
    <ErrorLayout
      title="We can't find that page"
      description="The link may be broken, or the page may have moved."
      illustration={<CompassIllustration />}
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
