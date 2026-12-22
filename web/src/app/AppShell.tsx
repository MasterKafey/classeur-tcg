import { Link, Outlet, useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { LegalNotice } from '../components/LegalNotice';
import { ToastProvider } from '../components/ToastProvider';
import { useSession } from '../features/auth/useSession';

export function AppShell() {
  const { t } = useTranslation();
  const { me, logout } = useSession();
  const navigate = useNavigate();
  const isAdmin = me?.roles.includes('ROLE_ADMIN') ?? false;

  return (
    <div className="app-shell">
      <header className="app-shell__top">
        <div className="brand">
          <span className="logo" aria-hidden="true" />
          <div>
            <b>{t('app.name')}</b>
          </div>
        </div>
        <nav className="app-shell__nav" aria-label="Navigation">
          <Link to="/">{t('nav.home')}</Link>
          <Link to="/extensions">{t('nav.sets')}</Link>
          <Link to="/compte">{t('nav.account')}</Link>
          {isAdmin && <Link to="/admin">{t('nav.admin')}</Link>}
        </nav>
        <button
          type="button"
          className="btn ghost"
          onClick={() => void logout().finally(() => navigate('/connexion'))}
        >
          {t('nav.logout')}
        </button>
      </header>
      <ToastProvider>
        <main>
          <Outlet />
        </main>
      </ToastProvider>
      <LegalNotice />
    </div>
  );
}
