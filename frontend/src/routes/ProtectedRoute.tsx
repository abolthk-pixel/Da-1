import { Navigate, useLocation } from 'react-router-dom';
import { useAppSelector } from '@/store/hooks';
import { NAV_ACCESS } from '@/constants/roles';
import type { ReactNode } from 'react';

interface ProtectedRouteProps {
  children: ReactNode;
  navKey?: keyof typeof NAV_ACCESS; // if provided, role must also be allowed for this nav item
}

/**
 * Two-layer guard:
 *  1) Not logged in at all -> bounce to /login (remembers where they were
 *     headed via `state.from`, so login can send them back).
 *  2) Logged in but their role isn't in NAV_ACCESS[navKey] -> bounce to
 *     /dashboard with a toast-free redirect (no dead page, no console
 *     error, no flash of forbidden content).
 * This is the actual fix for "role access": every route in AppRouter.tsx
 * is wrapped with this, using the SAME table the sidebar uses to decide
 * what to render — so a user can never reach (by typing a URL) a page
 * their own sidebar wouldn't have shown them.
 */
export function ProtectedRoute({ children, navKey }: ProtectedRouteProps) {
  const { user, accessToken } = useAppSelector((s) => s.auth);
  const location = useLocation();

  if (!user || !accessToken) {
    return <Navigate to="/login" state={{ from: location }} replace />;
  }

  if (navKey && !NAV_ACCESS[navKey]?.includes(user.role)) {
    return <Navigate to="/dashboard" replace />;
  }

  return <>{children}</>;
}
