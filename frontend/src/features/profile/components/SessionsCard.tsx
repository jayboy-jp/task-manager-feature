import { LogOut } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmDialog } from '@/components/shared/ConfirmDialog';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/lib/auth-context';
import { formatDateTime } from '@/lib/format';
import type { User } from '@/lib/types';
import { SettingsCard } from './SettingsCard';

export function SessionsCard({ user }: { user: User }) {
  const { logoutAll } = useAuth();
  const [confirming, setConfirming] = useState(false);
  const [working, setWorking] = useState(false);

  const signOutEverywhere = async () => {
    setWorking(true);
    // logoutAll always ends the local session (the route guard then shows the login page); the toast survives that.
    await logoutAll();
    toast.success('You were signed out on all devices.');
  };

  return (
    <SettingsCard title="Sessions" description="Where you are signed in.">
      <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]">
        <dt className="text-muted-foreground">Signed in as</dt>
        <dd>{user.email}</dd>
        <dt className="text-muted-foreground">Member since</dt>
        <dd>{formatDateTime(user.created_at) || 'Unknown'}</dd>
        <dt className="text-muted-foreground">Last sign-in</dt>
        <dd>{formatDateTime(user.last_login_at) || 'This is your first session'}</dd>
      </dl>
      <div className="mt-5">
        <Button variant="outline" loading={working} onClick={() => setConfirming(true)}>
          <LogOut aria-hidden="true" />
          Sign out everywhere
        </Button>
      </div>
      <ConfirmDialog
        open={confirming}
        title="Sign out on all devices?"
        body="Every browser and device signed in to your account, including this one, will be signed out. You can sign in again at any time."
        confirmLabel="Sign out everywhere"
        tone="danger"
        onCancel={() => setConfirming(false)}
        onConfirm={() => {
          setConfirming(false);
          void signOutEverywhere();
        }}
      />
    </SettingsCard>
  );
}
