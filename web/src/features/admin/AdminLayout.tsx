import { NavLink, Outlet } from 'react-router-dom';
import { useTranslation } from 'react-i18next';

export function AdminLayout() {
  const { t } = useTranslation();
  return (
    <>
      <nav className="tabs" aria-label={t('admin.tabs.label')}>
        <NavLink className="tab" to="/admin/comptes">
          {t('admin.tabs.users')}
        </NavLink>
        <NavLink className="tab" to="/admin/catalogue">
          {t('admin.tabs.catalog')}
        </NavLink>
        <NavLink className="tab" to="/admin/corrections">
          {t('admin.tabs.corrections')}
        </NavLink>
      </nav>
      <Outlet />
    </>
  );
}
