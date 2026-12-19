import { Outlet } from 'react-router-dom';
import { useTranslation } from 'react-i18next';

export function AppShell() {
  const { t } = useTranslation();
  return (
    <div className="app-shell">
      <header className="app-shell__top">{t('app.name')}</header>
      <main>
        <Outlet />
      </main>
    </div>
  );
}
