import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useSession } from '../features/auth/useSession';

export function RequireAuth() {
  const { t } = useTranslation();
  const { me, isLoading } = useSession();
  const location = useLocation();

  if (isLoading) {
    return (
      <p className="note" role="status">
        {t('app.loading')}
      </p>
    );
  }
  if (!me) {
    const back = encodeURIComponent(location.pathname + location.search);
    return <Navigate to={`/connexion?retour=${back}`} replace />;
  }
  return <Outlet />;
}
