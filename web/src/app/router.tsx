import { createBrowserRouter, createMemoryRouter, Navigate, type RouteObject } from 'react-router-dom';
import { AppShell } from './AppShell';
import { RequireAdmin } from './RequireAdmin';
import { RequireAuth } from './RequireAuth';
import { AccountPage } from '../features/account/AccountPage';
import { AdminCatalogPage } from '../features/admin/AdminCatalogPage';
import { AdminCorrectionsPage } from '../features/admin/AdminCorrectionsPage';
import { AdminLayout } from '../features/admin/AdminLayout';
import { AdminSetPricingPage } from '../features/admin/AdminSetPricingPage';
import { AdminUsersPage } from '../features/admin/AdminUsersPage';
import { AuthLayout } from '../features/auth/AuthLayout';
import { ConfirmEmailPage } from '../features/auth/ConfirmEmailPage';
import { ForgotPasswordPage } from '../features/auth/ForgotPasswordPage';
import { LoginPage } from '../features/auth/LoginPage';
import { RegisterPage } from '../features/auth/RegisterPage';
import { ResetPasswordPage } from '../features/auth/ResetPasswordPage';
import { BinderPage } from '../features/binder/BinderPage';
import { SetsPage } from '../features/catalog/SetsPage';
import { DashboardPage } from '../features/dashboard/DashboardPage';
import { ProfilePage } from '../features/profile/ProfilePage';
import { PublicBinderPage } from '../features/profile/PublicBinderPage';
import { PublicHeader } from '../features/profile/PublicHeader';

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
    // Public profiles: readable without a session, with the usual bar for a signed-in visitor.
    element: <AppShell header={<PublicHeader />} />,
    children: [
      { path: '/u/:handle', element: <ProfilePage /> },
      { path: '/u/:handle/:setId', element: <PublicBinderPage /> },
    ],
  },
  {
    element: <RequireAuth />,
    children: [
      {
        element: <AppShell />,
        children: [
          { path: '/', element: <DashboardPage /> },
          { path: '/compte', element: <AccountPage /> },
          { path: '/extensions', element: <SetsPage /> },
          { path: '/extensions/:setId', element: <BinderPage /> },
          {
            element: <RequireAdmin />,
            children: [
              {
                element: <AdminLayout />,
                children: [
                  { path: '/admin', element: <Navigate to="/admin/corrections" replace /> },
                  { path: '/admin/comptes', element: <AdminUsersPage /> },
                  { path: '/admin/catalogue', element: <AdminCatalogPage /> },
                  { path: '/admin/catalogue/:setId', element: <AdminSetPricingPage /> },
                  { path: '/admin/corrections', element: <AdminCorrectionsPage /> },
                ],
              },
            ],
          },
        ],
      },
    ],
  },
];

export const createAppRouter = () => createBrowserRouter(routes);
export const createTestRouter = (initialEntries: string[]) =>
  createMemoryRouter(routes, { initialEntries });
