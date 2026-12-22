import { useState } from 'react';
import { Link, NavLink } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useLogout } from '../../features/auth/useLogout';
import { useSession } from '../../features/auth/useSession';
import { AccountMenu } from './AccountMenu';

export function TopNav() {
  const { t } = useTranslation();
  const { me } = useSession();
  const logout = useLogout();
  const [mobileOpen, setMobileOpen] = useState(false);
  const isAdmin = me?.roles.includes('ROLE_ADMIN') ?? false;
  const links = [
    { to: '/', label: t('nav.home'), end: true },
    { to: '/extensions', label: t('nav.sets') },
    { to: '/compte', label: t('nav.account') },
    ...(isAdmin ? [{ to: '/admin', label: t('nav.admin') }] : []),
  ];

  return (
    <header className="topnav">
      <Link to="/" className="brand">
        <span className="logo" aria-hidden="true" />
        <b>{t('app.name')}</b>
      </Link>
      <nav className="topnav__links" aria-label={t('nav.label')}>
        {links.map((l) => (
          <span key={l.to} className="topnav__item">
            <NavLink to={l.to} end={l.end} className="topnav__link">
              {l.label}
            </NavLink>
            {l.to === '/compte' && <AccountMenu />}
          </span>
        ))}
      </nav>
      <button
        type="button"
        className="topnav__burger"
        aria-expanded={mobileOpen}
        onClick={() => setMobileOpen((v) => !v)}
      >
        {t('nav.menu')}
      </button>
      {mobileOpen && (
        <nav className="topnav__mobile" data-testid="mobile-menu" aria-label={t('nav.menu')}>
          {links.map((l) => (
            <NavLink key={l.to} to={l.to} end={l.end} className="topnav__link" onClick={() => setMobileOpen(false)}>
              {l.label}
            </NavLink>
          ))}
          <button type="button" className="topnav__link topnav__logout" onClick={logout}>
            {t('nav.logout')}
          </button>
        </nav>
      )}
    </header>
  );
}
