import { LayoutDashboard, ListChecks, ScrollText, Users, UsersRound, type LucideIcon } from 'lucide-react';

export interface NavItem {
  to: string;
  label: string;
  icon: LucideIcon;
}

export interface NavGroup {
  label: string;
  adminOnly?: boolean;
  items: NavItem[];
}

/** Sidebar groups (docs/ux-spec.md 2). The Admin group is hidden for users; the API and RequireAdmin enforce it. */
export const NAV_GROUPS: NavGroup[] = [
  {
    label: 'Workspace',
    items: [
      { to: '/dashboard', label: 'Dashboard', icon: LayoutDashboard },
      { to: '/tasks', label: 'Tasks', icon: ListChecks },
    ],
  },
  {
    label: 'Admin',
    adminOnly: true,
    items: [
      { to: '/admin/tasks', label: 'All tasks', icon: UsersRound },
      { to: '/admin/users', label: 'Users', icon: Users },
      { to: '/admin/audit-log', label: 'Audit log', icon: ScrollText },
    ],
  },
];
