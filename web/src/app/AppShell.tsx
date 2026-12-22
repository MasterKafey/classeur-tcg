import { Outlet } from 'react-router-dom';
import { LegalNotice } from '../components/LegalNotice';
import { ToastProvider } from '../components/ToastProvider';
import { TopNav } from '../components/nav/TopNav';

export function AppShell() {
  return (
    <div className="app-shell">
      <TopNav />
      <ToastProvider>
        <main>
          <Outlet />
        </main>
      </ToastProvider>
      <LegalNotice />
    </div>
  );
}
