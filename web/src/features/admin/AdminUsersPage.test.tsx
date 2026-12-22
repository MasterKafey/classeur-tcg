import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../../test-utils';

afterEach(() => vi.unstubAllGlobals());

const ADMIN = { ...ME, roles: ['ROLE_USER', 'ROLE_ADMIN'] };
const PAGE = {
  items: [
    {
      id: ME.id,
      email: 'jean@exemple.fr',
      displayName: 'Jean',
      roles: ['ROLE_USER', 'ROLE_ADMIN'],
      status: 'active',
      createdAt: '2026-12-19T10:00:00+00:00',
      lastLoginAt: null,
    },
  ],
  total: 1,
  page: 1,
  perPage: 20,
};

describe('Administration des comptes', () => {
  it('redirige un non-administrateur vers l’accueil', async () => {
    mockApi({ 'GET /api/me': reply.json(ME) });
    const { router } = renderRoute('/admin/comptes');
    await waitFor(() => expect(router.state.location.pathname).toBe('/'));
    expect(screen.queryByRole('heading', { name: 'Comptes' })).not.toBeInTheDocument();
  });

  it('affiche last_admin en clair après une confirmation en deux temps', async () => {
    const api = mockApi({
      'GET /api/me': reply.json(ADMIN),
      'GET /api/admin/users': reply.json(PAGE),
      [`POST /api/admin/users/${ME.id}/admin`]: reply.problem(409, 'last_admin'),
    });
    renderRoute('/admin/comptes');
    const user = userEvent.setup();

    const row = (await screen.findByText('jean@exemple.fr')).closest('tr') as HTMLElement;
    await user.click(within(row).getByRole('button', { name: 'Retirer admin' }));
    expect(api.called(`POST /api/admin/users/${ME.id}/admin`)).toHaveLength(0);
    await user.click(within(row).getByRole('button', { name: 'Confirmer ?' }));

    expect(
      await screen.findByText('Impossible : il doit rester au moins un administrateur actif.'),
    ).toBeInTheDocument();
    expect(api.called(`POST /api/admin/users/${ME.id}/admin`)[0].body).toEqual({ admin: false });
  });

  it('marque le bouton occupé pendant la requête', async () => {
    let release: () => void = () => undefined;
    const gate = new Promise<void>((resolve) => {
      release = resolve;
    });
    mockApi({
      'GET /api/me': reply.json(ADMIN),
      'GET /api/admin/users': reply.json(PAGE),
      [`POST /api/admin/users/${ME.id}/admin`]: async () => {
        await gate;
        return reply.empty();
      },
    });
    renderRoute('/admin/comptes');
    const user = userEvent.setup();
    const row = (await screen.findByText('jean@exemple.fr')).closest('tr') as HTMLElement;
    await user.click(within(row).getByRole('button', { name: 'Retirer admin' }));
    await user.click(within(row).getByRole('button', { name: 'Confirmer ?' }));
    const busy = await within(row).findByRole('button', { name: 'Retirer admin' });
    await waitFor(() => expect(busy).toHaveAttribute('aria-busy', 'true'));
    expect(busy).toBeDisabled();
    release();
    await waitFor(() => expect(busy).not.toHaveAttribute('aria-busy'));
  });

  it('affiche cannot_block_self', async () => {
    mockApi({
      'GET /api/me': reply.json(ADMIN),
      'GET /api/admin/users': reply.json(PAGE),
      [`POST /api/admin/users/${ME.id}/blocked`]: reply.problem(409, 'cannot_block_self'),
    });
    renderRoute('/admin/comptes');
    const user = userEvent.setup();

    const row = (await screen.findByText('jean@exemple.fr')).closest('tr') as HTMLElement;
    await user.click(within(row).getByRole('button', { name: 'Bloquer' }));
    await user.click(within(row).getByRole('button', { name: 'Confirmer ?' }));

    expect(await screen.findByText('Tu ne peux pas bloquer ton propre compte.')).toBeInTheDocument();
  });
});
