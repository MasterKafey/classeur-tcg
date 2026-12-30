import { act, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../../test-utils';
import { DETAIL, holding, printingId } from '../binder/testData';
import { priceView } from '../pricing/priceTestData';
import { HANDLE, PROFILE, PROFILE_URL, PUBLIC_PRICES_URL, PUBLIC_SET_URL } from './profileTestData';

afterEach(() => {
  vi.unstubAllGlobals();
  localStorage.clear();
});

const PATH = `/u/${HANDLE}/${DETAIL.id}`;
const grid = () => screen.getByRole('list', { name: 'Cartes' });
const plain = (text: string | null | undefined) => (text ?? '').replace(/[\u00a0\u202f]/g, ' ');

const PRICES = {
  priceDate: '2026-12-29',
  prices: { [printingId('001', 'C')]: priceView('2026-12-29', { trend: 150, avg30: 130, low: 80, avg7: 115, avg1: 110 }) },
};

function mockPublicBinder(me = false) {
  return mockApi({
    ...(me && { 'GET /api/me': reply.json(ME) }),
    [PROFILE_URL]: reply.json(PROFILE),
    [PUBLIC_SET_URL]: reply.json({ set: DETAIL, holdings: [holding('001', 'C', 2)] }),
    [PUBLIC_PRICES_URL]: reply.json(PRICES),
  });
}

describe('Classeur public', () => {
  it('montre la grille en lecture seule : ni « Ajout rapide », ni valeur, ni historique', async () => {
    mockPublicBinder();
    renderRoute(PATH);

    expect(await screen.findByRole('list', { name: 'Cartes' })).toBeInTheDocument();
    expect(within(grid()).getAllByTestId('card-number')).toHaveLength(4);
    expect(within(grid()).getByText('×2')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Ajout rapide' })).toBeNull();
    expect(screen.queryByText('Valeur')).toBeNull();
    expect(screen.queryByText('Historique')).toBeNull();
    expect(screen.queryByText(/€/)).toBeNull();
    expect(screen.getByText('1 / 4')).toBeInTheDocument();
  });

  it('sans cotes (erreur de la route), le classeur reste affiché et le zoom n’a pas de prix', async () => {
    mockApi({
      [PROFILE_URL]: reply.json(PROFILE),
      [PUBLIC_SET_URL]: reply.json({ set: DETAIL, holdings: [] }),
      [PUBLIC_PRICES_URL]: reply.problem(404, 'not_found'),
    });
    renderRoute(PATH);
    const user = userEvent.setup();

    const tile = (await screen.findAllByTestId('card-number')).find((n) => n.textContent === '001')?.closest('li') as HTMLElement;
    await user.click(within(tile).getAllByRole('button')[0]);
    const zoom = await screen.findByRole('dialog');
    expect(within(zoom).queryByTestId('version-price')).toBeNull();
    expect(within(zoom).queryByRole('region', { name: 'Cote' })).toBeNull();
    expect(screen.queryByText("Ce profil n'existe pas ou n'est pas public.")).toBeNull();
  });

  it('les noms suivent la langue du propriétaire, pas celle du visiteur', async () => {
    mockPublicBinder(true);
    renderRoute(PATH);

    expect(await within(await screen.findByRole('list', { name: 'Cartes' })).findByText('Mistwarden Sentinel')).toBeInTheDocument();
    expect(screen.queryByText('Sentinelle Gardebrume')).toBeNull();
  });

  it('fil d’Ariane « {nom affiché} › {extension} »', async () => {
    mockPublicBinder();
    renderRoute(PATH);

    await screen.findByRole('list', { name: 'Cartes' });
    const nav = screen.getByRole('navigation', { name: "Fil d'Ariane" });
    expect(within(nav).getByRole('link', { name: 'Jean Dupont' })).toHaveAttribute('href', `/u/${HANDLE}`);
    expect(within(nav).getByText('Brumes du Marais')).toHaveAttribute('aria-current', 'page');
  });

  it('le zoom liste les versions et leur cote, sans + / −, sans historique ni proposition de nom', async () => {
    mockPublicBinder();
    renderRoute(PATH);
    const user = userEvent.setup();

    const tile = (await screen.findAllByTestId('card-number')).find((n) => n.textContent === '001')?.closest('li') as HTMLElement;
    await user.click(within(tile).getAllByRole('button')[0]);

    const zoom = await screen.findByRole('dialog');
    const versions = within(zoom).getByRole('list', { name: 'Versions' });
    expect(within(versions).getAllByRole('listitem')).toHaveLength(2);
    expect(within(versions).getByText('FR ×2')).toBeInTheDocument();
    expect(within(zoom).queryByRole('button', { name: /Ajouter un exemplaire/ })).toBeNull();
    expect(within(zoom).queryByRole('button', { name: /Retirer un exemplaire/ })).toBeNull();
    // The price of each printing, as the owner sees it, read-only: no chart (no history), no total.
    const prices = within(zoom).getAllByTestId('version-price').map((price) => plain(price.textContent));
    expect(prices).toEqual(['1,50 €', '—']);
    const panel = within(zoom).getByRole('region', { name: 'Cote' });
    expect(plain(within(panel).getByTestId('price-hero').textContent)).toContain('1,30 €');
    expect(within(panel).getByText('Tendance')).toBeInTheDocument();
    expect(within(panel).queryByRole('img')).toBeNull();
    expect(within(zoom).queryByText(/Évolution/)).toBeNull();
    expect(within(zoom).queryByRole('button', { name: /Proposer une correction/ })).toBeNull();
    expect(within(zoom).getByRole('button', { name: 'Fermer' })).toBeInTheDocument();
  });

  it('n’interroge ni la collection, ni les cotes privées, ni le catalogue : seulement les routes publiques', async () => {
    const api = mockPublicBinder(true);
    renderRoute(PATH);
    const user = userEvent.setup();

    const tile = (await screen.findAllByTestId('card-number')).find((n) => n.textContent === '001')?.closest('li') as HTMLElement;
    await user.click(within(tile).getAllByRole('button')[0]);
    await screen.findByRole('dialog');

    const forbidden = api.calls.filter(({ key }) => /^\w+ \/api\/(collection|pricing|catalog\/sets)\//.test(key));
    expect(forbidden).toEqual([]);
    expect(api.calls.every(({ key }) => key.startsWith('GET '))).toBe(true);
    expect(api.called(PUBLIC_PRICES_URL)).toHaveLength(1);
  });

  it('404 de l’extension : « Ce profil n’existe pas ou n’est pas public. »', async () => {
    mockApi({ [PROFILE_URL]: reply.json(PROFILE), [PUBLIC_SET_URL]: reply.problem(404, 'not_found') });
    renderRoute(PATH);

    expect(await screen.findByRole('heading', { name: "Ce profil n'existe pas ou n'est pas public." })).toBeInTheDocument();
  });
  it('une erreur autre que 404 au rechargement garde le classeur affiché', async () => {
    let answer = reply.json({ set: DETAIL, holdings: [holding('001', 'C', 2)] });
    const api = mockApi({ [PROFILE_URL]: reply.json(PROFILE), [PUBLIC_SET_URL]: () => answer });
    const { queryClient } = renderRoute(PATH);
    expect(await screen.findByRole('list', { name: 'Cartes' })).toBeInTheDocument();

    answer = reply.problem(429, 'too_many_requests');
    await act(() => queryClient.refetchQueries({ queryKey: ['public-profile', HANDLE, 'set', DETAIL.id] }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Trop de tentatives');
    expect(screen.getByRole('list', { name: 'Cartes' })).toBeInTheDocument();
    expect(api.called(PUBLIC_SET_URL)).toHaveLength(2);
  });
});
