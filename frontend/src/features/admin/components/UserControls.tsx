import { RoleBadge } from '@/components/shared/RoleBadge';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import type { AdminUser, UserRole } from '../api';
import { SELF_PROTECTED } from '../lib/users';
import { ProtectedControl } from './ProtectedControl';

interface ControlProps {
  user: AdminUser;
  isSelf: boolean;
  busy: boolean;
}

/** A Select on other people's rows; your own row shows the badge only (with the reason on focus or hover). */
export function RoleControl({
  user,
  isSelf,
  busy,
  onChange,
}: ControlProps & { onChange: (role: UserRole) => void }) {
  if (isSelf) {
    return (
      <ProtectedControl reason={SELF_PROTECTED}>
        <RoleBadge role={user.role} />
      </ProtectedControl>
    );
  }
  return (
    <div className="flex items-center gap-2">
      <Select value={user.role} onValueChange={(value) => onChange(value as UserRole)} disabled={busy}>
        <SelectTrigger aria-label={`Role of ${user.name}`} className="h-8 w-28">
          <SelectValue />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value="user">User</SelectItem>
          <SelectItem value="admin">Admin</SelectItem>
        </SelectContent>
      </Select>
      {busy && <Spinner />}
    </div>
  );
}

export function ActiveControl({
  user,
  isSelf,
  busy,
  onChange,
}: ControlProps & { onChange: (active: boolean) => void }) {
  const label = `${user.name} is ${user.is_active ? 'active' : 'deactivated'}`;
  const toggle = (
    <Switch
      checked={user.is_active}
      onCheckedChange={onChange}
      disabled={isSelf || busy}
      aria-label={label}
    />
  );
  return (
    <div className="flex items-center gap-2">
      {isSelf ? <ProtectedControl reason={SELF_PROTECTED}>{toggle}</ProtectedControl> : toggle}
      <span className="text-xs text-muted-foreground">{user.is_active ? 'Active' : 'Deactivated'}</span>
    </div>
  );
}
