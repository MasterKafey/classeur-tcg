import { Navigate, Outlet } from 'react-router-dom';
import { useSession } from '../features/auth/useSession';

export function RequireAdmin() {
  const { me } = useSession();
  if (!me?.roles.includes('ROLE_ADMIN')) {
    return <Navigate to="/" replace />;
  }
  return <Outlet />;
}
