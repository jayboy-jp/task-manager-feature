import { ShieldCheck } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import type { UserRole } from '@/lib/types';

export function RoleBadge({ role }: { role: UserRole }) {
  return role === 'admin' ? (
    <Badge tone="primary">
      <ShieldCheck aria-hidden="true" strokeWidth={1.75} />
      Admin
    </Badge>
  ) : (
    <Badge tone="neutral">User</Badge>
  );
}
