import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../../test-utils';

afterEach(() => vi.unstubAllGlobals());

const ADMIN = { ...ME, roles: ['ROLE_USER', 'ROLE_ADMIN'] };
const SET = {
  id: 'set-1',
  code: 'MAMO',
  name: 'Mystic Armory',
  releaseDate: '2026-01-16',
  status: 'failed',
  enabledByAdmin: false,
  followers: 3,
  contentSyncedAt: '2026-12-20T10:00:00+00:00',
  syncError: 'source_unavailable',
};
const GAMES = 'GET /api/catalog/games';
const GAME_LIST = [
  { code: 'yugioh', name: 'Yu-Gi-Oh!' },
  { code: 'magic', name: 'Magic' },
];
const LIST = 'GET /api/admin/catalog/games/yugioh/sets';
const ENABLED = 'POST /api/admin/catalog/sets/set-1/enabled';
const SET_SYNC = 'POST /api/admin/catalog/sets/set-1/sync';
const GAME_SYNC = 'POST /api/admin/catalog/games/yugioh/sync';
const REFRESH = 'POST /api/admin/pricing/games/yugioh/refresh';

function listUrls(api: ReturnType<typeof mockApi>) {
  return api.fetchMock.mock.calls.map((c) => String(c[0])).filter((u) => u.includes('/admin/catalog/games/yugioh/sets'));
}

describe('Administration du catalogue', () => {
  it("affiche les extensions avec leur état et l'erreur", async () => {
    mockApi({ 'GET /api/me': reply.json(ADMIN), [GAMES]: reply.json(GAME_LIST), [LIST]: reply.json([SET]) });
    renderRoute('/admin/catalogue');

    const row = (await screen.findByText('Mystic Armory')).closest('tr') as HTMLElement;
    expect(within(row).getByText('MAMO')).toBeInTheDocument();
    expect(within(row).getByText('Erreur, nouvel essai prévu')).toBeInTheDocument();
    expect(within(row).getByText('3')).toBeInTheDocument();
    expect(within(row).getByText('source_unavailable')).toBeInTheDocument();
    expect(within(row).getByRole('link', { name: 'Cotes' })).toHaveAttribute('href', '/admin/catalogue/set-1');
  });

  it("affiche l'état vide", async () => {
    mockApi({ 'GET /api/me': reply.json(ADMIN), [GAMES]: reply.json(GAME_LIST), [LIST]: reply.json([]) });
    renderRoute('/admin/catalogue');
    expect(await screen.findByText('Aucune extension.')).toBeInTheDocument();
  });

  it("ne cherche qu'à partir de 2 caractères, après le délai", async () => {
    const api = mockApi({ 'GET /api/me': reply.json(ADMIN), [GAMES]: reply.json(GAME_LIST), [LIST]: reply.json([SET]) });
    renderRoute('/admin/catalogue');
    const user = userEvent.setup();
    await screen.findByText('Mystic Armory');
    const input = screen.getByLabelText('Rechercher (code ou nom)');

    await user.type(input, 'm');
    await new Promise((r) => setTimeout(r, 450));
    expect(listUrls(api).every((u) => !u.includes('q='))).toBe(true);

    await user.type(input, 'a');
    await waitFor(() => expect(listUrls(api).some((u) => u.includes('q=ma'))).toBe(true));
  });

  it('« Activer » envoie {enabled: true}', async () => {
    const api = mockApi({ 'GET /api/me': reply.json(ADMIN), [GAMES]: reply.json(GAME_LIST), [LIST]: reply.json([SET]), [ENABLED]: reply.empty() });
    renderRoute('/admin/catalogue');
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Activer' }));
    await waitFor(() => expect(api.called(ENABLED)).toHaveLength(1));
    expect(api.called(ENABLED)[0].body).toEqual({ enabled: true });
    await waitFor(() => expect(listUrls(api).length).toBeGreaterThan(1));
  });

  it('« Désactiver » envoie {enabled: false}', async () => {
    const api = mockApi({
      'GET /api/me': reply.json(ADMIN), [GAMES]: reply.json(GAME_LIST),
      [LIST]: reply.json([{ ...SET, enabledByAdmin: true }]),
      [ENABLED]: reply.empty(),
    });
    renderRoute('/admin/catalogue');
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Désactiver' }));
    await waitFor(() => expect(api.called(ENABLED)[0].body).toEqual({ enabled: false }));
  });

  it('« Resynchroniser » met l\'extension en file', async () => {
    const api = mockApi({
      'GET /api/me': reply.json(ADMIN), [GAMES]: reply.json(GAME_LIST),
      [LIST]: reply.json([SET]),
      [SET_SYNC]: reply.empty(202),
    });
    renderRoute('/admin/catalogue');
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Resynchroniser' }));
    await waitFor(() => expect(api.called(SET_SYNC)).toHaveLength(1));
    expect(await screen.findByText('Mise en file')).toHaveAttribute('role', 'status');
  });

  it('les boutons du haut visent le jeu yugioh', async () => {
    const api = mockApi({
      'GET /api/me': reply.json(ADMIN), [GAMES]: reply.json(GAME_LIST),
      [LIST]: reply.json([SET]),
      [GAME_SYNC]: reply.empty(202),
      [REFRESH]: reply.empty(202),
    });
    renderRoute('/admin/catalogue');
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Resynchroniser la liste des extensions' }));
    await waitFor(() => expect(api.called(GAME_SYNC)).toHaveLength(1));
    await user.click(screen.getByRole('button', { name: 'Rafraîchir les cotes du jeu' }));
    await waitFor(() => expect(api.called(REFRESH)).toHaveLength(1));
    expect(await screen.findByText('Mise en file')).toHaveAttribute('role', 'status');
  });

  it("change de jeu avec le sélecteur et le garde dans l'adresse", async () => {
    const api = mockApi({
      'GET /api/me': reply.json(ADMIN),
      [GAMES]: reply.json(GAME_LIST),
      [LIST]: reply.json([SET]),
      'GET /api/admin/catalog/games/magic/sets': reply.json([]),
      'POST /api/admin/catalog/games/magic/sync': reply.empty(),
    });
    const { router } = renderRoute('/admin/catalogue');
    const user = userEvent.setup();
    await screen.findByText('Mystic Armory');

    await user.selectOptions(screen.getByLabelText('Jeu'), 'magic');
    await waitFor(() => expect(api.called('GET /api/admin/catalog/games/magic/sets')).toHaveLength(1));
    expect(router.state.location.search).toBe('?game=magic');

    await user.click(screen.getByRole('button', { name: /Resynchroniser la liste/ }));
    await waitFor(() => expect(api.called('POST /api/admin/catalog/games/magic/sync')).toHaveLength(1));
  });

  it("lit la date de sortie comme une date locale, sans décalage", async () => {
    mockApi({ 'GET /api/me': reply.json(ADMIN), [GAMES]: reply.json(GAME_LIST), [LIST]: reply.json([SET]) });
    renderRoute('/admin/catalogue');
    const row = (await screen.findByText('Mystic Armory')).closest('tr') as HTMLElement;
    expect(within(row).getByText('16/01/2026')).toBeInTheDocument();
  });

  it("démarre sur le jeu de l'adresse quand il existe", async () => {
    const api = mockApi({
      'GET /api/me': reply.json(ADMIN),
      [GAMES]: reply.json(GAME_LIST),
      'GET /api/admin/catalog/games/magic/sets': reply.json([]),
    });
    renderRoute('/admin/catalogue?game=magic');
    await waitFor(() => expect(api.called('GET /api/admin/catalog/games/magic/sets')).toHaveLength(1));
    expect(await screen.findByLabelText('Jeu')).toHaveValue('magic');
    expect(api.called(LIST)).toHaveLength(0);
  });

  it("un jeu inconnu dans l'adresse ramène au premier jeu", async () => {
    const api = mockApi({
      'GET /api/me': reply.json(ADMIN),
      [GAMES]: reply.json(GAME_LIST),
      [LIST]: reply.json([SET]),
    });
    renderRoute('/admin/catalogue?game=inconnu');
    expect(await screen.findByText('Mystic Armory')).toBeInTheDocument();
    expect(screen.getByLabelText('Jeu')).toHaveValue('yugioh');
    expect(api.called('GET /api/admin/catalog/games/inconnu/sets')).toHaveLength(0);
  });

  it("le message « Mise en file » s'efface à l'action suivante", async () => {
    let release!: () => void;
    mockApi({
      'GET /api/me': reply.json(ADMIN),
      [GAMES]: reply.json(GAME_LIST),
      [LIST]: reply.json([SET]),
      [SET_SYNC]: reply.empty(202),
      [ENABLED]: () => new Promise((resolve) => { release = () => resolve(reply.empty()); }),
    });
    renderRoute('/admin/catalogue');
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Resynchroniser' }));
    expect(await screen.findByText('Mise en file')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Activer' }));
    await waitFor(() => expect(screen.queryByText('Mise en file')).not.toBeInTheDocument());
    release();
  });

  it("le message « Mise en file » s'efface si l'action suivante échoue", async () => {
    mockApi({
      'GET /api/me': reply.json(ADMIN),
      [GAMES]: reply.json(GAME_LIST),
      [LIST]: reply.json([SET]),
      [SET_SYNC]: reply.empty(202),
      [GAME_SYNC]: reply.problem(500, 'internal_error'),
    });
    renderRoute('/admin/catalogue');
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Resynchroniser' }));
    expect(await screen.findByText('Mise en file')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Resynchroniser la liste des extensions' }));
    expect(await screen.findByRole('alert')).toBeInTheDocument();
    expect(screen.queryByText('Mise en file')).not.toBeInTheDocument();
  });
});
