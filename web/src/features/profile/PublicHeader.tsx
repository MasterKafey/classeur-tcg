import { Link, useLocation } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Logo } from '../../components/Logo';
import { TopNav } from '../../components/nav/TopNav';
import { useSession } from '../auth/useSession';
import './profile.css';

/** Header of the public pages: the usual bar for a signed-in visitor, else a minimal one (logo, « Classeur », « Se connecter »). */
export function PublicHeader() {
  const { t } = useTranslation();
  const { me, isLoading } = useSession();
  const location = useLocation();

  if (me) {
    return <TopNav />;
  }
  const back = encodeURIComponent(location.pathname + location.search);
  return (
    <header className="topnav public-header">
      <Link to="/" className="brand">
        <Logo />
        <b>{t('app.name')}</b>
      </Link>
      {/* Hidden while the session is unknown, so a signed-in visitor never sees it flash. */}
      {!isLoading && (
        <Link className="btn public-header__login" to={`/connexion?retour=${back}`}>
          {t('profile.login')}
        </Link>
      )}
    </header>
  );
}
