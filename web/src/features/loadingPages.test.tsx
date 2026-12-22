import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../test-utils';
import { PricePanel } from './pricing/PricePanel';
import { DETAIL } from './binder/testData';

afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

const ADMIN = { ...ME, roles: ['ROLE_USER', 'ROLE_ADMIN'] };
/** A request that never answers: the page stays in its loading state. */
const hang = () => new Promise<never>(() => {});

/** The loading zone is announced at once; its silhouettes (aria-hidden) show up after the 150 ms delay. */
async function expectLoading(name: string, silhouette = '.skeleton', scope: HTMLElement = document.body) {
  // A status region takes no accessible name from its content: match on its (sr-only) text instead.
  const status = await waitFor(() => {
    const found = within(scope)
      .getAllByRole('status')
      .find((candidate) => candidate.classList.contains('loading') && candidate.textContent?.startsWith(name));
    expect(found).toBeDefined();
    return found as HTMLElement;
  });
  await waitFor(() => expect(status.querySelector(silhouette)).not.toBeNull());
  expect(status.querySelector('.loading__content')).toHaveAttribute('aria-hidden', 'true');
  return status;
}

describe('silhouettes de chargement', () => {
  it('tableau de bord', async () => {
    mockApi({ 'GET /api/me': reply.json(ME), 'GET /api/collection/followed-sets': hang, 'GET /api/collection/showcase': hang });
    renderRoute('/');
    await expectLoading('Chargement…');
    expect(screen.queryByText('Chargement…', { selector: 'p' })).not.toBeInTheDocument();
  });

  it('tableau de bord : la silhouette de progression d’une carte attend 150 ms', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/collection/followed-sets': reply.json([{ id: 's1', code: 'DEMO1', name: 'Démo', status: 'ready' }]),
      'GET /api/collection/progress': hang,
    });
    renderRoute('/');
    const reserve = await screen.findByTestId('progress-reserve');
    expect(reserve.querySelector('.skeleton')).toBeNull();
    await waitFor(() => expect(reserve.querySelector('.skeleton')).not.toBeNull());
  });

  it('classeur : grille de 12 cartes tant que l’extension charge', async () => {
    mockApi({ 'GET /api/me': reply.json(ME), [`GET /api/catalog/sets/${DETAIL.id}`]: hang });
    renderRoute(`/extensions/${DETAIL.id}`);
    const status = await expectLoading('Chargement…', '.card-skeleton-grid');
    expect(status.querySelectorAll('.binder-item')).toHaveLength(12);
  });

  it('classeur : silhouette de la collection pendant le chargement des possessions', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      [`GET /api/catalog/sets/${DETAIL.id}`]: reply.json(DETAIL),
      [`GET /api/collection/sets/${DETAIL.id}/holdings`]: hang,
    });
    renderRoute(`/extensions/${DETAIL.id}`);
    await expectLoading('Chargement de ta collection…');
  });

  it('extensions : lignes de résultats', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/catalog/games': reply.json([{ code: 'yugioh', name: 'Yu-Gi-Oh!' }]),
      'GET /api/catalog/games/yugioh/sets': hang,
      'GET /api/collection/followed-sets': reply.json([]),
      'GET /api/collection/progress': reply.json([]),
    });
    renderRoute('/extensions');
    await expectLoading('Chargement…', '.set-row-skeleton', await screen.findByRole('tabpanel'));
  });

  it('compte : propositions', async () => {
    mockApi({ 'GET /api/me': reply.json(ME), 'GET /api/me/name-corrections': hang });
    renderRoute('/compte');
    const heading = await screen.findByRole('heading', { name: 'Mes propositions' });
    await expectLoading('Chargement…', '.skeleton', heading.closest('section') as HTMLElement);
  });

  it('admin comptes', async () => {
    mockApi({ 'GET /api/me': reply.json(ADMIN), 'GET /api/admin/users': hang });
    renderRoute('/admin/comptes');
    await expectLoading('Chargement…', 'table .skeleton');
  });

  it('admin corrections', async () => {
    mockApi({ 'GET /api/me': reply.json(ADMIN), 'GET /api/admin/catalog/name-corrections': hang });
    renderRoute('/admin/corrections');
    await expectLoading('Chargement…', 'table .skeleton');
  });

  it('admin catalogue', async () => {
    mockApi({ 'GET /api/me': reply.json(ADMIN), 'GET /api/catalog/games': hang });
    renderRoute('/admin/catalogue');
    await expectLoading('Chargement…', 'table .skeleton');
  });

  it('admin cotes d’une extension', async () => {
    mockApi({
      'GET /api/me': reply.json(ADMIN),
      'GET /api/admin/pricing/sets/set-1': hang,
      'GET /api/catalog/sets/set-1': hang,
    });
    renderRoute('/admin/catalogue/set-1');
    await expectLoading('Chargement…', 'table .skeleton');
  });

  it('cote : silhouette du graphique', async () => {
    const ID = 'printing-1';
    mockApi({ [`GET /api/pricing/printings/${ID}/history`]: hang, [`GET /api/catalog/printings/${ID}/links`]: hang });
    render(
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
        <PricePanel printingId={ID} language="fr" />
      </QueryClientProvider>,
    );
    await expectLoading('Chargement de la cote…');
  });
});

describe('fondu des images de tuile', () => {
  function renderBinder() {
    mockApi({
      'GET /api/me': reply.json(ME),
      [`GET /api/catalog/sets/${DETAIL.id}`]: reply.json(DETAIL),
      [`GET /api/collection/sets/${DETAIL.id}/holdings`]: reply.json([]),
    });
    renderRoute(`/extensions/${DETAIL.id}`);
  }

  it('porte tile__img--loading puis tile__img--loaded après le chargement', async () => {
    renderBinder();
    const image = await screen.findByRole('img', { name: 'Sentinelle Gardebrume' });
    expect(image).toHaveClass('tile__img--loading');
    fireEvent.load(image);
    expect(image).toHaveClass('tile__img--loaded');
    expect(image).not.toHaveClass('tile__img--loading');
  });

  it('retombe sur tile__empty en cas d’erreur', async () => {
    renderBinder();
    const image = await screen.findByRole('img', { name: 'Sentinelle Gardebrume' });
    const tile = image.closest('.tile') as HTMLElement;
    fireEvent.error(image);
    expect(within(tile).getByTestId('card-placeholder')).toHaveClass('tile__empty');
    expect(within(tile).queryByRole('img')).not.toBeInTheDocument();
  });
});
