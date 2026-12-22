import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { SplashScreen } from '../components/loading/SplashScreen';
import { useSession } from '../features/auth/useSession';

export function RequireAuth() {
  const { me, isLoading } = useSession();
  const location = useLocation();

  if (isLoading) {
    return <SplashScreen />;
  }
  if (!me) {
    const back = encodeURIComponent(location.pathname + location.search);
    return <Navigate to={`/connexion?retour=${back}`} replace />;
  }
  return <Outlet />;
}
