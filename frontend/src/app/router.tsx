import { createBrowserRouter, Navigate, type RouteObject } from 'react-router';
import { PublicOnly, RequireAdmin, RequireAuth } from '@/app/guards';
import AppLayout from '@/app/layouts/AppLayout';
import AuthLayout from '@/app/layouts/AuthLayout';
import RootLayout from '@/app/layouts/RootLayout';
import ErrorPage from '@/app/pages/ErrorPage';
import NotFoundPage from '@/app/pages/NotFoundPage';
import NotFoundRoute from '@/app/pages/NotFoundRoute';

/** Route-level code splitting: each page is its own chunk, so the entry bundle stays small. */
const page = (load: () => Promise<{ default: React.ComponentType }>) => ({
  lazy: async () => ({ Component: (await load()).default }),
});

export const routes: RouteObject[] = [
  {
    element: <RootLayout />,
    errorElement: <ErrorPage />,
    children: [
      {
        element: <AuthLayout />,
        children: [
          {
            element: <PublicOnly />,
            children: [
              { path: 'login', ...page(() => import('@/features/auth/pages/LoginPage')) },
              { path: 'register', ...page(() => import('@/features/auth/pages/RegisterPage')) },
              { path: 'forgot-password', ...page(() => import('@/features/auth/pages/ForgotPasswordPage')) },
            ],
          },
          // Reachable signed in or out: the emailed link must work whichever state the browser is in.
          { path: 'reset-password', ...page(() => import('@/features/auth/pages/ResetPasswordPage')) },
        ],
      },
      {
        element: <RequireAuth />,
        children: [
          {
            element: <AppLayout />,
            children: [
              { index: true, element: <Navigate to="/dashboard" replace /> },
              { path: 'dashboard', ...page(() => import('@/features/dashboard/pages/DashboardPage')) },
              // `/tasks/new` and `/tasks/:id` open the drawer over the same page, so the splat keeps one instance.
              { path: 'tasks/*', ...page(() => import('@/features/tasks/pages/TasksPage')) },
              { path: 'profile', ...page(() => import('@/features/profile/pages/ProfilePage')) },
              {
                path: 'admin',
                element: <RequireAdmin />,
                children: [
                  { index: true, element: <Navigate to="/admin/users" replace /> },
                  { path: 'users', ...page(() => import('@/features/admin/pages/AdminUsersPage')) },
                  { path: 'tasks/*', ...page(() => import('@/features/admin/pages/AdminTasksPage')) },
                  { path: 'audit-log', ...page(() => import('@/features/admin/pages/AdminAuditLogPage')) },
                  { path: '*', element: <NotFoundPage /> },
                ],
              },
            ],
          },
        ],
      },
      // Unknown URLs: NotFoundRoute draws the 404 inside the shell when signed in, bare when signed out.
      { path: '*', element: <NotFoundRoute /> },
    ],
  },
];

export const createAppRouter = () => createBrowserRouter(routes);
