import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../../test-utils';

afterEach(() => vi.unstubAllGlobals());

const ADMIN = { ...ME, roles: ['ROLE_USER', 'ROLE_ADMIN'] };
const DETAIL = { id: 'set-1', game: 'yugioh', code: 'MAMO', name: 'Mystic Armory', cards: [] };
const PRINTING = {
  printingId: 'p1',
  cardNumber: '001',
  englishName: 'Blue-Eyes White Dragon',
  rarityCode: 'UR',
  finish: 'normal',
  mapping: null,
};
const MAPPED = {
  ...PRINTING,
  printingId: 'p2',
  cardNumber: '002',
  englishName: 'Dark Magician',
  mapping: { productId: 11, productName: 'Dark Magician (V1)', variant: 'normal', origin: 'manual' },
};
const CANDIDATE = { expansionId: 7, matchedNames: 40, productCount: 55, sampleNames: ['Alpha', 'Beta', 'Gamma'] };
const PRICING = { link: { expansionId: 7, origin: 'manual' }, candidates: [CANDIDATE], printings: [PRINTING, MAPPED], editions: [] };
const GET = 'GET /api/admin/pricing/sets/set-1';
const DETAIL_KEY = 'GET /api/catalog/sets/set-1';
const PRODUCTS = 'GET /api/admin/pricing/games/yugioh/expansions/7/products';
const EXPANSION = '/api/admin/pricing/sets/set-1/expansion';
const MAPPING = (id: string) => `/api/admin/pricing/printings/${id}/mapping`;

function base(pricing: unknown = PRICING) {
  return {
    'GET /api/me': reply.json(ADMIN),
    [GET]: reply.json(pricing),
    [DETAIL_KEY]: reply.json(DETAIL),
    [PRODUCTS]: reply.json([
      { productId: 10, name: 'Blue-Eyes White Dragon (V1)' },
      { productId: 11, name: 'Dark Magician (V1)' },
    ]),
  };
}

describe("Cotes d'une extension", () => {
  it('affiche le fil d’Ariane Administration › Catalogue › extension', async () => {
    mockApi(base());
    renderRoute('/admin/catalogue/set-1');

    const crumbs = await screen.findByRole('navigation', { name: "Fil d'Ariane" });
    expect(within(crumbs).getByRole('link', { name: 'Administration' })).toHaveAttribute('href', '/admin');
    expect(within(crumbs).getByRole('link', { name: 'Catalogue' })).toHaveAttribute('href', '/admin/catalogue');
    await waitFor(() => expect(within(crumbs).getByText(/MAMO/)).toHaveAttribute('aria-current', 'page'));
    expect(screen.queryByRole('link', { name: '← Catalogue' })).toBeNull();
  });

  it('affiche le lien actuel manuel, les candidates et les versions', async () => {
    mockApi(base());
    renderRoute('/admin/catalogue/set-1');

    expect(await screen.findByText('Origine : manuel')).toBeInTheDocument();
    const candidate = screen.getByText('Alpha, Beta, Gamma').closest('tr') as HTMLElement;
    expect(within(candidate).getByText('55')).toBeInTheDocument();
    expect(within(candidate).getByText('40')).toBeInTheDocument();
    const row = screen.getByText('Dark Magician').closest('tr') as HTMLElement;
    expect(within(row).getByText('manuel')).toBeInTheDocument();
  });

  it('affiche « — » pour une version sans nom anglais', async () => {
    mockApi(base({ ...PRICING, printings: [{ ...PRINTING, englishName: null }] }));
    renderRoute('/admin/catalogue/set-1');

    const row = (await screen.findByText('001')).closest('tr') as HTMLElement;
    expect(within(row).getByText('—')).toBeInTheDocument();
  });

  it('« Lier » envoie PUT expansion {expansionId}', async () => {
    const api = mockApi({ ...base(), ['PUT ' + EXPANSION]: reply.empty() });
    renderRoute('/admin/catalogue/set-1');
    const user = userEvent.setup();
    const candidate = (await screen.findByText('Alpha, Beta, Gamma')).closest('tr') as HTMLElement;
    await user.click(within(candidate).getByRole('button', { name: 'Lier' }));
    await waitFor(() => expect(api.called('PUT ' + EXPANSION)).toHaveLength(1));
    expect(api.called('PUT ' + EXPANSION)[0].body).toEqual({ expansionId: 7 });
    expect(await screen.findByText('Les cotes seront mises à jour par la prochaine tâche')).toHaveAttribute('role', 'status');
    await waitFor(() => expect(api.called(GET).length).toBeGreaterThan(1));
  });

  it('« Lier » en cours ne fait pas tourner « Lier cet identifiant », et inversement', async () => {
    mockApi({ ...base(), ['PUT ' + EXPANSION]: () => new Promise(() => {}) });
    renderRoute('/admin/catalogue/set-1');
    const user = userEvent.setup();
    const candidate = (await screen.findByText('Alpha, Beta, Gamma')).closest('tr') as HTMLElement;
    await user.type(screen.getByLabelText("Identifiant d'extension"), '7');
    await user.click(within(candidate).getByRole('button', { name: 'Lier' }));
    await waitFor(() => expect(within(candidate).getByRole('button', { name: 'Lier' })).toHaveAttribute('aria-busy', 'true'));
    expect(screen.getByRole('button', { name: 'Lier cet identifiant' })).not.toHaveAttribute('aria-busy');
  });

  it('« Lier cet identifiant » en cours est seul occupé, même si l’identifiant est celui d’un candidat', async () => {
    mockApi({ ...base(), ['PUT ' + EXPANSION]: () => new Promise(() => {}) });
    renderRoute('/admin/catalogue/set-1');
    const user = userEvent.setup();
    const candidate = (await screen.findByText('Alpha, Beta, Gamma')).closest('tr') as HTMLElement;
    await user.type(screen.getByLabelText("Identifiant d'extension"), '7');
    await user.click(screen.getByRole('button', { name: 'Lier cet identifiant' }));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Lier cet identifiant' })).toHaveAttribute('aria-busy', 'true'));
    expect(within(candidate).getByRole('button', { name: 'Lier' })).not.toHaveAttribute('aria-busy');
  });

  it('un identifiant libre est lié', async () => {
    const api = mockApi({ ...base(), ['PUT ' + EXPANSION]: reply.empty() });
    renderRoute('/admin/catalogue/set-1');
    const user = userEvent.setup();
    await user.type(await screen.findByLabelText("Identifiant d'extension"), '99');
    await user.click(screen.getByRole('button', { name: 'Lier cet identifiant' }));
    await waitFor(() => expect(api.called('PUT ' + EXPANSION)[0].body).toEqual({ expansionId: 99 }));
  });

  it("« Revenir à l'automatique » supprime le lien manuel", async () => {
    const api = mockApi({ ...base(), ['DELETE ' + EXPANSION]: reply.empty() });
    renderRoute('/admin/catalogue/set-1');
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: "Revenir à l'automatique" }));
    await waitFor(() => expect(api.called('DELETE ' + EXPANSION)).toHaveLength(1));
  });

  it("pas de bouton « automatique » pour un lien heuristique", async () => {
    mockApi(base({ ...PRICING, link: { expansionId: 7, origin: 'heuristic' } }));
    renderRoute('/admin/catalogue/set-1');
    expect(await screen.findByText('Origine : automatique')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: "Revenir à l'automatique" })).not.toBeInTheDocument();
  });

  it('« Fixer » envoie PUT mapping {productId, variant: normal}', async () => {
    const api = mockApi({ ...base(), ['PUT ' + MAPPING('p1')]: reply.empty() });
    renderRoute('/admin/catalogue/set-1');
    const user = userEvent.setup();
    const row = (await screen.findByText('Blue-Eyes White Dragon')).closest('tr') as HTMLElement;
    const select = await within(row).findByLabelText('Produit Cardmarket');
    await waitFor(() => expect(within(select).getByText('Blue-Eyes White Dragon (V1)')).toBeInTheDocument());
    await user.selectOptions(select, '10');
    await user.click(within(row).getByRole('button', { name: 'Fixer' }));
    await waitFor(() => expect(api.called('PUT ' + MAPPING('p1'))).toHaveLength(1));
    expect(api.called('PUT ' + MAPPING('p1'))[0].body).toEqual({ productId: 10, variant: 'normal' });
  });

  it("après un changement de lien, un produit absent de la nouvelle extension n'est jamais envoyé", async () => {
    let pricing: unknown = PRICING;
    const api = mockApi({
      ...base(),
      [GET]: () => reply.json(pricing),
      ['PUT ' + EXPANSION]: () => {
        pricing = { ...PRICING, link: { expansionId: 8, origin: 'manual' } };
        return reply.empty();
      },
      'GET /api/admin/pricing/games/yugioh/expansions/8/products': reply.json([
        { productId: 20, name: 'Blue-Eyes White Dragon (V2)' },
        { productId: 21, name: 'Dark Magician (V2)' },
      ]),
    });
    renderRoute('/admin/catalogue/set-1');
    const user = userEvent.setup();
    const row = (await screen.findByText('Blue-Eyes White Dragon')).closest('tr') as HTMLElement;
    const select = await within(row).findByLabelText('Produit Cardmarket');
    await waitFor(() => expect(within(select).getByText('Blue-Eyes White Dragon (V1)')).toBeInTheDocument());
    await user.selectOptions(select, '10');

    await user.type(screen.getByLabelText("Identifiant d'extension"), '8');
    await user.click(screen.getByRole('button', { name: 'Lier cet identifiant' }));

    const freshRow = (await screen.findByText('Blue-Eyes White Dragon')).closest('tr') as HTMLElement;
    await waitFor(() => expect(within(freshRow).getByText('Blue-Eyes White Dragon (V2)')).toBeInTheDocument());
    expect(within(freshRow).getByLabelText('Produit Cardmarket')).toHaveValue('');
    expect(within(freshRow).getByRole('button', { name: 'Fixer' })).toBeDisabled();
    const mappedRow = screen.getByText('Dark Magician').closest('tr') as HTMLElement;
    expect(within(mappedRow).getByLabelText('Produit Cardmarket')).toHaveValue('');
    expect(within(mappedRow).getByRole('button', { name: 'Fixer' })).toBeDisabled();

    await user.click(within(freshRow).getByRole('button', { name: 'Fixer' }));
    await user.click(within(mappedRow).getByRole('button', { name: 'Fixer' }));
    expect(api.called('PUT ' + MAPPING('p1'))).toHaveLength(0);
    expect(api.called('PUT ' + MAPPING('p2'))).toHaveLength(0);
  });

  it('« Retirer » envoie DELETE', async () => {
    const api = mockApi({ ...base(), ['DELETE ' + MAPPING('p2')]: reply.empty() });
    renderRoute('/admin/catalogue/set-1');
    const user = userEvent.setup();
    const row = (await screen.findByText('Dark Magician')).closest('tr') as HTMLElement;
    await user.click(await within(row).findByRole('button', { name: 'Retirer' }));
    await waitFor(() => expect(api.called('DELETE ' + MAPPING('p2'))).toHaveLength(1));
  });

  it('sans lien : menu masqué et indication', async () => {
    mockApi(base({ link: null, candidates: [CANDIDATE], printings: [PRINTING], editions: [] }));
    renderRoute('/admin/catalogue/set-1');
    expect(await screen.findByText("Liez d'abord une extension")).toBeInTheDocument();
    expect(screen.queryByLabelText('Produit Cardmarket')).not.toBeInTheDocument();
  });

  it('sans lien ni candidate : état vide', async () => {
    mockApi(base({ link: null, candidates: [], printings: [], editions: [] }));
    renderRoute('/admin/catalogue/set-1');
    expect(await screen.findByText('Aucune extension Cardmarket trouvée')).toBeInTheDocument();
  });

  it("le message de changement de lien s'efface à l'action suivante", async () => {
    mockApi({
      ...base(),
      ['PUT ' + EXPANSION]: reply.empty(),
      ['DELETE ' + EXPANSION]: reply.problem(500, 'internal_error'),
    });
    renderRoute('/admin/catalogue/set-1');
    const user = userEvent.setup();
    const candidate = (await screen.findByText('Alpha, Beta, Gamma')).closest('tr') as HTMLElement;
    await user.click(within(candidate).getByRole('button', { name: 'Lier' }));
    expect(await screen.findByText('Les cotes seront mises à jour par la prochaine tâche')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: "Revenir à l'automatique" }));
    expect(await screen.findByRole('alert')).toBeInTheDocument();
    expect(screen.queryByText('Les cotes seront mises à jour par la prochaine tâche')).not.toBeInTheDocument();
  });

  it('shows one expansion panel per separate edition and lists the products of the edition', async () => {
    const beta = { ...PRINTING, printingId: 'p3', finish: 'beta' };
    const api = mockApi({
      ...base({
        link: { expansionId: 200, origin: 'heuristic' },
        candidates: [],
        printings: [PRINTING, beta],
        editions: [{ edition: 'beta', expansionId: 100, origin: 'manual', candidates: [CANDIDATE] }],
      }),
      'GET /api/admin/pricing/games/yugioh/expansions/100/products': reply.json([{ productId: 1001, name: 'Blue-Eyes (Beta)' }]),
      'GET /api/admin/pricing/games/yugioh/expansions/200/products': reply.json([{ productId: 2001, name: 'Blue-Eyes (Normal)' }]),
      ['PUT ' + EXPANSION]: reply.empty(),
      ['DELETE ' + EXPANSION]: reply.empty(),
    });
    renderRoute('/admin/catalogue/set-1');
    const user = userEvent.setup();

    const panel = (await screen.findByRole('heading', { name: 'Extension Cardmarket des versions Beta' })).closest('section') as HTMLElement;
    const [normalRow, betaRow] = screen.getAllByText('Blue-Eyes White Dragon').map((cell) => cell.closest('tr') as HTMLElement);
    await waitFor(() => expect(within(betaRow).getByText('Blue-Eyes (Beta)')).toBeInTheDocument());
    expect(within(betaRow).queryByText('Blue-Eyes (Normal)')).toBeNull();
    await waitFor(() => expect(within(normalRow).getByText('Blue-Eyes (Normal)')).toBeInTheDocument());
    expect(within(normalRow).queryByText('Blue-Eyes (Beta)')).toBeNull();

    await user.click(within(panel).getByRole('button', { name: 'Lier' }));
    await waitFor(() => expect(api.called('PUT ' + EXPANSION)).toHaveLength(1));
    expect(api.called('PUT ' + EXPANSION)[0].body).toEqual({ expansionId: 7, edition: 'beta' });

    await user.click(within(panel).getByRole('button', { name: "Revenir à l'automatique" }));
    await waitFor(() => expect(api.called('DELETE ' + EXPANSION)).toHaveLength(1));
    expect(api.fetchMock.mock.calls.map(([url]) => String(url))).toContain(`${EXPANSION}?edition=beta`);
  });
});
