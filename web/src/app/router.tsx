import { createBrowserRouter, createMemoryRouter, type RouteObject } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { AppShell } from './AppShell';
import { RequireAdmin } from './RequireAdmin';
import { RequireAuth } from './RequireAuth';
import { AccountPage } from '../features/account/AccountPage';
import { AdminUsersPage } from '../features/admin/AdminUsersPage';
import { AuthLayout } from '../features/auth/AuthLayout';
import { ConfirmEmailPage } from '../features/auth/ConfirmEmailPage';
import { ForgotPasswordPage } from '../features/auth/ForgotPasswordPage';
import { LoginPage } from '../features/auth/LoginPage';
import { RegisterPage } from '../features/auth/RegisterPage';
import { ResetPasswordPage } from '../features/auth/ResetPasswordPage';
import { BinderPage } from '../features/binder/BinderPage';
import { SetsPage } from '../features/catalog/SetsPage';

function HomePage() {
  const { t } = useTranslation();
  return (
    <>
      <h1>{t('home.title')}</h1>
      <p>{t('home.soon')}</p>
    </>
  );
}

export const routes: RouteObject[] = [
  {
    element: <AuthLayout />,
    children: [
      { path: '/connexion', element: <LoginPage /> },
      { path: '/inscription', element: <RegisterPage /> },
      { path: '/confirmer-email', element: <ConfirmEmailPage /> },
      { path: '/mot-de-passe-oublie', element: <ForgotPasswordPage /> },
      { path: '/reinitialiser-mot-de-passe', element: <ResetPasswordPage /> },
    ],
  },
  {
    element: <RequireAuth />,
    children: [
      {
        element: <AppShell />,
        children: [
          { path: '/', element: <HomePage /> },
          { path: '/compte', element: <AccountPage /> },
          { path: '/extensions', element: <SetsPage /> },
          { path: '/extensions/:setId', element: <BinderPage /> },
          {
            element: <RequireAdmin />,
            children: [{ path: '/admin/comptes', element: <AdminUsersPage /> }],
          },
        ],
      },
    ],
  },
];

export const createAppRouter = () => createBrowserRouter(routes);
export const createTestRouter = (initialEntries: string[]) =>
  createMemoryRouter(routes, { initialEntries });
