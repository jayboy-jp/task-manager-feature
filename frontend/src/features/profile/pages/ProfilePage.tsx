import { PageHeader } from '@/components/shared/PageHeader';
import { useAuth } from '@/lib/auth-context';
import { AccountCard } from '../components/AccountCard';
import { PreferencesCard } from '../components/PreferencesCard';
import { PasswordCard } from '../components/PasswordCard';
import { SessionsCard } from '../components/SessionsCard';

export default function ProfilePage() {
  const { user } = useAuth();
  if (!user) return null; // RequireAuth guarantees a user; this only narrows the type

  return (
    <div className="flex w-full max-w-2xl flex-col gap-6">
      <PageHeader
        breadcrumb={[{ label: 'Account' }]}
        title="Profile"
        description="Your account, password and how TaskFlow looks for you."
      />
      <AccountCard user={user} />
      <PasswordCard user={user} />
      <PreferencesCard />
      <SessionsCard user={user} />
    </div>
  );
}
