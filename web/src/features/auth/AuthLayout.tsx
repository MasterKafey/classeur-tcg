import { Outlet } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { LegalNotice } from '../../components/LegalNotice';
import { Logo } from '../../components/Logo';

/** Cadre commun des pages d'authentification (look de l'ancienne page de connexion). */
export function AuthLayout() {
  const { t } = useTranslation();
  return (
    <div className="auth-page">
      <main className="auth">
        <div className="brand auth-brand">
          <Logo />
          <div>
            <b>{t('app.name')}</b>
            <span>{t('app.tagline')}</span>
          </div>
        </div>
        <Outlet />
      </main>
      <LegalNotice />
    </div>
  );
}
