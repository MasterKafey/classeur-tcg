import type { ReactNode } from 'react';
import { Outlet } from 'react-router-dom';
import { LegalNotice } from '../components/LegalNotice';
import { ToastProvider } from '../components/ToastProvider';
import { TopNav } from '../components/nav/TopNav';

/** Page frame: header (the navigation bar by default), notifications, content and legal notice. */
export function AppShell({ header = <TopNav /> }: { header?: ReactNode }) {
  return (
    <div className="app-shell">
      {header}
      <ToastProvider>
        <main>
          <Outlet />
        </main>
      </ToastProvider>
      <LegalNotice />
    </div>
  );
}
