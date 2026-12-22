import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../../test-utils';

afterEach(() => vi.unstubAllGlobals());

const ADMIN = { ...ME, roles: ['ROLE_USER', 'ROLE_ADMIN'] };
const ITEM = {
  id: 'c1',
  cardId: 'card-1',
  setId: 'set-1',
  setCode: 'LOB',
  cardNumber: '001',
  language: 'fr',
  currentName: null,
  englishName: 'Blue-Eyes White Dragon',
  proposedName: 'Dragon Blanc aux Yeux Bleus',
  status: 'pending',
  proposedBy: 'u2',
  proposedByName: 'Marie',
  proposedAt: '2026-12-20T10:00:00+00:00',
  decidedAt: null,
  acceptedName: null,
};
const PAGE = { items: [ITEM], total: 1, page: 1, perPage: 20 };
const LIST = 'GET /api/admin/catalog/name-corrections';
const ACCEPT = 'POST /api/admin/catalog/name-corrections/c1/accept';
const REJECT = 'POST /api/admin/catalog/name-corrections/c1/reject';

describe('Administration des corrections', () => {
  it('affiche la liste des propositions', async () => {
    mockApi({ 'GET /api/me': reply.json(ADMIN), [LIST]: reply.json(PAGE) });
    renderRoute('/admin/corrections');

    const row = (await screen.findByText('Blue-Eyes White Dragon')).closest('tr') as HTMLElement;
    expect(within(row).getByText('LOB 001')).toBeInTheDocument();
    expect(within(row).getByText('(aucun)')).toBeInTheDocument();
    expect(within(row).getByText('Marie')).toBeInTheDocument();
    expect(within(row).getByLabelText('Nom proposé')).toHaveValue('Dragon Blanc aux Yeux Bleus');
    expect(within(row).getByText('En attente')).toBeInTheDocument();
  });

  it('affiche « Compte supprimé » sans auteur', async () => {
    mockApi({
      'GET /api/me': reply.json(ADMIN),
      [LIST]: reply.json({ ...PAGE, items: [{ ...ITEM, proposedBy: null, proposedByName: null }] }),
    });
    renderRoute('/admin/corrections');
    expect(await screen.findByText('Compte supprimé')).toBeInTheDocument();
  });

  it('accepte sans modification en envoyant {}', async () => {
    const api = mockApi({
      'GET /api/me': reply.json(ADMIN),
      [LIST]: reply.json(PAGE),
      [ACCEPT]: reply.empty(),
    });
    renderRoute('/admin/corrections');
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Accepter' }));
    await waitFor(() => expect(api.called(ACCEPT)).toHaveLength(1));
    expect(api.called(ACCEPT)[0].body).toEqual({});
    await waitFor(() => expect(api.called(LIST).length).toBeGreaterThan(1));
  });

  it('accepte avec modification en envoyant {name}', async () => {
    const api = mockApi({
      'GET /api/me': reply.json(ADMIN),
      [LIST]: reply.json(PAGE),
      [ACCEPT]: reply.empty(),
    });
    renderRoute('/admin/corrections');
    const user = userEvent.setup();
    const input = await screen.findByLabelText('Nom proposé');
    await user.clear(input);
    await user.type(input, 'Dragon Blanc');
    await user.click(screen.getByRole('button', { name: 'Accepter' }));
    await waitFor(() => expect(api.called(ACCEPT)).toHaveLength(1));
    expect(api.called(ACCEPT)[0].body).toEqual({ name: 'Dragon Blanc' });
  });

  it('refuse une proposition', async () => {
    const api = mockApi({
      'GET /api/me': reply.json(ADMIN),
      [LIST]: reply.json(PAGE),
      [REJECT]: reply.empty(),
    });
    renderRoute('/admin/corrections');
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Refuser' }));
    await waitFor(() => expect(api.called(REJECT)).toHaveLength(1));
    await waitFor(() => expect(api.called(LIST).length).toBeGreaterThan(1));
  });

  it('affiche « Déjà traitée » sur un 409 et recharge', async () => {
    const api = mockApi({
      'GET /api/me': reply.json(ADMIN),
      [LIST]: reply.json(PAGE),
      [ACCEPT]: reply.problem(409, 'correction_decided'),
    });
    renderRoute('/admin/corrections');
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Accepter' }));
    expect(await screen.findByText('Déjà traitée')).toBeInTheDocument();
    await waitFor(() => expect(api.called(LIST).length).toBeGreaterThan(1));
  });

  it('le filtre « Toutes » demande status=all', async () => {
    const api = mockApi({ 'GET /api/me': reply.json(ADMIN), [LIST]: reply.json(PAGE) });
    renderRoute('/admin/corrections');
    const user = userEvent.setup();
    await screen.findByText('Blue-Eyes White Dragon');
    await user.click(screen.getByRole('button', { name: 'Toutes' }));
    await waitFor(() => {
      const urls = api.fetchMock.mock.calls.map((c) => String(c[0]));
      expect(urls.some((u) => u.includes('status=all'))).toBe(true);
    });
  });

  it('les onglets mènent aux bonnes routes', async () => {
    mockApi({
      'GET /api/me': reply.json(ADMIN),
      [LIST]: reply.json(PAGE),
      'GET /api/admin/users': reply.json({ items: [], total: 0, page: 1, perPage: 20 }),
    });
    const { router } = renderRoute('/admin');
    const user = userEvent.setup();
    await waitFor(() => expect(router.state.location.pathname).toBe('/admin/corrections'));

    await user.click(await screen.findByRole('link', { name: 'Comptes' }));
    await waitFor(() => expect(router.state.location.pathname).toBe('/admin/comptes'));
    await user.click(screen.getByRole('link', { name: 'Catalogue' }));
    await waitFor(() => expect(router.state.location.pathname).toBe('/admin/catalogue'));
    await user.click(screen.getByRole('link', { name: 'Corrections' }));
    await waitFor(() => expect(router.state.location.pathname).toBe('/admin/corrections'));
  });

  it('pagine : « Suivant » demande la page 2 et « Précédent » revient', async () => {
    const api = mockApi({
      'GET /api/me': reply.json(ADMIN),
      [LIST]: reply.json({ ...PAGE, total: 45 }),
    });
    renderRoute('/admin/corrections');
    const user = userEvent.setup();
    await screen.findByText('Blue-Eyes White Dragon');
    expect(screen.getByRole('button', { name: 'Précédent' })).toBeDisabled();

    await user.click(screen.getByRole('button', { name: 'Suivant' }));
    expect(await screen.findByText('Page 2')).toBeInTheDocument();
    const urls = () => api.fetchMock.mock.calls.map((c) => String(c[0]));
    await waitFor(() => expect(urls().some((u) => u.includes('page=2'))).toBe(true));

    await user.click(screen.getByRole('button', { name: 'Précédent' }));
    expect(await screen.findByText('Page 1')).toBeInTheDocument();
  });

  it('une ligne déjà décidée montre son état sans champ ni boutons', async () => {
    mockApi({
      'GET /api/me': reply.json(ADMIN),
      [LIST]: reply.json({ ...PAGE, items: [{ ...ITEM, status: 'accepted', acceptedName: 'Dragon Blanc' }] }),
    });
    renderRoute('/admin/corrections');

    const row = (await screen.findByText('Blue-Eyes White Dragon')).closest('tr') as HTMLElement;
    expect(within(row).getByText('Acceptée')).toBeInTheDocument();
    expect(within(row).queryByRole('button')).not.toBeInTheDocument();
    expect(within(row).queryByLabelText('Nom proposé')).not.toBeInTheDocument();
    expect(within(row).getByText('Français')).toBeInTheDocument();
  });

  it('la flèche du changement de nom est masquée aux lecteurs d’écran', async () => {
    mockApi({ 'GET /api/me': reply.json(ADMIN), [LIST]: reply.json(PAGE) });
    renderRoute('/admin/corrections');
    const row = (await screen.findByText('Blue-Eyes White Dragon')).closest('tr') as HTMLElement;
    expect(within(row).getByText('→')).toHaveAttribute('aria-hidden', 'true');
  });

  it('une erreur autre que 409 s’affiche, puis disparaît au changement de filtre', async () => {
    mockApi({
      'GET /api/me': reply.json(ADMIN),
      [LIST]: reply.json(PAGE),
      [ACCEPT]: reply.problem(500, 'internal_error'),
    });
    renderRoute('/admin/corrections');
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Accepter' }));
    expect(await screen.findByRole('alert')).toHaveTextContent('Erreur du serveur. Réessaie plus tard.');

    await user.click(screen.getByRole('button', { name: 'Toutes' }));
    await waitFor(() => expect(screen.queryByRole('alert')).not.toBeInTheDocument());
  });

  it('l’erreur d’une décision disparaît au changement de page', async () => {
    mockApi({
      'GET /api/me': reply.json(ADMIN),
      [LIST]: reply.json({ ...PAGE, total: 45 }),
      [ACCEPT]: reply.problem(409, 'correction_decided'),
    });
    renderRoute('/admin/corrections');
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Accepter' }));
    expect(await screen.findByText('Déjà traitée')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Suivant' }));
    await waitFor(() => expect(screen.queryByText('Déjà traitée')).not.toBeInTheDocument());
  });

  it('remettre le nom proposé d’origine après une modification envoie {}', async () => {
    const api = mockApi({
      'GET /api/me': reply.json(ADMIN),
      [LIST]: reply.json(PAGE),
      [ACCEPT]: reply.empty(),
    });
    renderRoute('/admin/corrections');
    const user = userEvent.setup();
    const input = await screen.findByLabelText('Nom proposé');
    await user.clear(input);
    await user.type(input, 'Dragon');
    await user.clear(input);
    await user.type(input, 'Dragon Blanc aux Yeux Bleus');
    await user.click(screen.getByRole('button', { name: 'Accepter' }));
    await waitFor(() => expect(api.called(ACCEPT)).toHaveLength(1));
    expect(api.called(ACCEPT)[0].body).toEqual({});
  });
});
