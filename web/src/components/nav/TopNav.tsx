import { useState } from 'react';
import { NavLink } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useSession } from '../../features/auth/useSession';
import { AccountMenu } from './AccountMenu';

export function TopNav() {
  const { t } = useTranslation();
  const { me } = useSession();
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
      <div className="brand">
        <span className="logo" aria-hidden="true" />
        <b>{t('app.name')}</b>
      </div>
      <nav className="topnav__links" aria-label={t('nav.label')}>
        {links.map((l) => (
          <NavLink key={l.to} to={l.to} end={l.end} className="topnav__link">
            {l.label}
          </NavLink>
        ))}
      </nav>
      <AccountMenu />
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
        </nav>
      )}
    </header>
  );
}
