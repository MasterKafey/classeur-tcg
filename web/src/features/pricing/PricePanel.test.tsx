import { render, screen, within } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '../../i18n';
import { mockApi, reply } from '../../test-utils';
import { PricePanel } from './PricePanel';
import { priceView } from './priceTestData';

afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

const ID = '0197c4e0-0000-7000-a000-000000001C';
const HISTORY_URL = `GET /api/pricing/printings/${ID}/history`;
const LINKS_URL = `GET /api/catalog/printings/${ID}/links`;
const LINKS = {
  cardmarketUrl: 'https://www.cardmarket.com/fr/YuGiOh/Products/Search?searchString=Mistwarden%20Sentinel',
  ebayUrl: 'https://www.ebay.fr/sch/i.html?LH_Sold=1&LH_Complete=1&_nkw=DEMO1-FR001%20commune',
};
const plain = (text: string | null) => (text ?? '').replace(/[\u00a0\u202f]/g, ' ');

function renderPanel(history: unknown, links: unknown = LINKS) {
  const api = mockApi({ [HISTORY_URL]: reply.json(history), [LINKS_URL]: reply.json(links) });
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  render(
    <QueryClientProvider client={queryClient}>
      <PricePanel printingId={ID} language="fr" />
    </QueryClientProvider>,
  );
  return api;
}

describe('Panneau de cote', () => {
  it('leads with the 30-day average and lists the other prices, a dash for a missing one', async () => {
    const latest = priceView('2026-12-20', { avg30: 1234, trend: 1300, low: 990, avg7: null, avg1: 1100 });
    renderPanel({ latest, history: [latest], mapping: { origin: 'exact' } });

    const panel = await screen.findByRole('region', { name: 'Cote' });
    const hero = await within(panel).findByTestId('price-hero');
    expect(plain(hero.textContent)).toBe('12,34 €prix moyen de vente · 30 jours');
    const row = (label: string) => plain(within(panel).getByText(label).parentElement?.textContent ?? null);
    expect(row('Tendance')).toBe('Tendance13,00 €');
    expect(row('Plus bas en vente')).toBe('Plus bas en vente9,90 €');
    expect(row('Moyenne 7 j')).toBe('Moyenne 7 j—');
    expect(row('Moyenne 1 j')).toBe('Moyenne 1 j11,00 €');
    expect(within(panel).getByText('Cote Cardmarket du 20/12/2026')).toBeInTheDocument();
    // Un seul point : pas de graphique.
    expect(within(panel).queryByRole('table')).not.toBeInTheDocument();
  });

  it('falls back to the plain average without avg30', async () => {
    const latest = priceView('2026-12-20', { avg: 500, avg30: null });
    renderPanel({ latest, history: [latest], mapping: null });

    const hero = await screen.findByTestId('price-hero');
    expect(plain(hero.textContent)).toBe('5,00 €prix moyen de vente');
  });

  it('draws the reference day by day when there are at least two points', async () => {
    const history = [priceView('2026-12-19', { trend: 1000 }), priceView('2026-12-20', { trend: 1200 })];
    renderPanel({ latest: history[1], history, mapping: { origin: 'heuristic' } });

    const table = await screen.findByRole('table', { name: 'Évolution de la cote' });
    expect(within(table).getAllByRole('row').slice(1).map((r) => plain(r.textContent))).toEqual([
      '19/12/202610,00 €',
      '20/12/202612,00 €',
    ]);
  });

  it('says there is no price yet, links still shown', async () => {
    renderPanel({ latest: null, history: [], mapping: null });

    expect(await screen.findByText('Pas encore de cote pour cette version.')).toBeInTheDocument();
    expect(screen.queryByTestId('price-hero')).not.toBeInTheDocument();
    expect(await screen.findByRole('link', { name: 'Voir sur Cardmarket ↗' })).toBeInTheDocument();
  });

  it('market links come from the API and open in a new tab safely', async () => {
    const api = renderPanel({ latest: null, history: [], mapping: null });

    const cardmarket = await screen.findByRole('link', { name: 'Voir sur Cardmarket ↗' });
    const ebay = screen.getByRole('link', { name: 'Ventes eBay ↗' });
    expect(cardmarket).toHaveAttribute('href', LINKS.cardmarketUrl);
    expect(ebay).toHaveAttribute('href', LINKS.ebayUrl);
    for (const link of [cardmarket, ebay]) {
      expect(link).toHaveAttribute('target', '_blank');
      expect(link).toHaveAttribute('rel', 'noopener noreferrer');
    }
    expect(api.fetchMock.mock.calls.map(([url]) => String(url))).toContain(`/api/catalog/printings/${ID}/links?language=fr`);
  });

  it('hides the Cardmarket button when the game has no Cardmarket link', async () => {
    renderPanel({ latest: null, history: [], mapping: null }, { ...LINKS, cardmarketUrl: null });

    const ebay = await screen.findByRole('link', { name: 'Ventes eBay ↗' });
    expect(ebay).toHaveAttribute('href', LINKS.ebayUrl);
    // By text: an anchor without href would have no link role but would still be shown.
    expect(screen.queryByText('Voir sur Cardmarket ↗')).not.toBeInTheDocument();
  });

  it('says the price could not be loaded, not that there is none yet', async () => {
    mockApi({ [HISTORY_URL]: reply.problem(500, 'internal_error'), [LINKS_URL]: reply.json(LINKS) });
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(
      <QueryClientProvider client={queryClient}>
        <PricePanel printingId={ID} language="fr" />
      </QueryClientProvider>,
    );

    expect(await screen.findByRole('alert')).toHaveTextContent("La cote n'a pas pu être chargée.");
    expect(screen.queryByText('Pas encore de cote pour cette version.')).not.toBeInTheDocument();
    expect(await screen.findByRole('link', { name: 'Voir sur Cardmarket ↗' })).toBeInTheDocument();
  });
});
