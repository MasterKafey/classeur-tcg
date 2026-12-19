import { createBrowserRouter, createMemoryRouter, type RouteObject } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { AppShell } from './AppShell';

function Page({ titleKey }: { titleKey: string }) {
  const { t } = useTranslation();
  return <h1>{t(titleKey)}</h1>;
}

export const routes: RouteObject[] = [
  {
    element: <AppShell />,
    children: [
      { path: '/', element: <Page titleKey="home.title" /> },
      { path: '/connexion', element: <Page titleKey="auth.login.title" /> },
      { path: '/inscription', element: <Page titleKey="auth.register.title" /> },
    ],
  },
];

export const createAppRouter = () => createBrowserRouter(routes);
export const createTestRouter = (initialEntries: string[]) =>
  createMemoryRouter(routes, { initialEntries });
