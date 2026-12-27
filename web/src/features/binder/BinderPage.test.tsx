import { act, fireEvent, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply, stubViewport, type Handler } from '../../test-utils';
import { BATCHES_URL } from './quickEntryTestData';
import type { Holding, SetDetail } from '../../api/types';
import { card, CARDS, DETAIL, holding, printingId, RARITIES } from './testData';
import { priceView } from '../pricing/priceTestData';
import { setPricesKey } from '../pricing/usePrices';

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
  localStorage.clear();
});

const SET_URL = `GET /api/catalog/sets/${DETAIL.id}`;
const HOLDINGS_URL = `GET /api/collection/sets/${DETAIL.id}/holdings`;
const PRICES_URL = `GET /api/pricing/sets/${DETAIL.id}/prices`;
const plain = (text: string | null | undefined) => (text ?? '').replace(/[\u00a0\u202f]/g, ' ');

function mockBinder(set: Handler, holdings: Holding[] = []) {
  return mockApi({
    'GET /api/me': reply.json(ME),
    [SET_URL]: set,
    [HOLDINGS_URL]: reply.json(holdings),
  });
}

const grid = () => screen.getByRole('list', { name: 'Cartes' });
const tileNumbers = () => within(grid()).getAllByTestId('card-number').map((n) => n.textContent);

describe("Chargement du classeur d'une extension", () => {
  const FOLLOWED_MAGIC = {
    id: DETAIL.id,
    game: 'magic',
    code: 'TST',
    name: 'Test Magic',
    releaseDate: null,
    declaredCardCount: 20,
    status: 'ready',
    updatedAt: '2026-02-03T10:00:00+00:00',
  };

  it('prend le jeu et le nombre de cartes de l’extension suivie pour la silhouette', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      [SET_URL]: () => new Promise(() => {}),
      'GET /api/collection/followed-sets': reply.json([FOLLOWED_MAGIC]),
    });
    const { container } = renderRoute(`/extensions/${DETAIL.id}`);

    await waitFor(() => expect(container.querySelectorAll('.card-skeleton-grid .skeleton--card')).toHaveLength(20));
    expect((container.querySelector('.skeleton--card') as HTMLElement).style.aspectRatio).toBe('488 / 680');
  });

  it('affiche une silhouette, pas « Chargement… », dans le fil d’Ariane tant que l’extension charge', async () => {
    mockApi({ 'GET /api/me': reply.json(ME), [SET_URL]: () => new Promise(() => {}) });
    renderRoute(`/extensions/${DETAIL.id}`);
    const nav = await screen.findByRole('navigation', { name: "Fil d'Ariane" });
    expect(within(nav).queryByText('Chargement…')).toBeNull();
    expect(nav.querySelector('[aria-current="page"] .skeleton--line[aria-hidden="true"]')).not.toBeNull();
  });

  it('plafonne la silhouette à 36 cartes', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      [SET_URL]: () => new Promise(() => {}),
      'GET /api/collection/followed-sets': reply.json([{ ...FOLLOWED_MAGIC, declaredCardCount: 500 }]),
    });
    const { container } = renderRoute(`/extensions/${DETAIL.id}`);

    await waitFor(() => expect(container.querySelectorAll('.card-skeleton-grid .skeleton--card')).toHaveLength(36));
  });

  it('se rabat sur 12 cartes Yu-Gi-Oh! quand l’extension n’est pas connue', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      [SET_URL]: () => new Promise(() => {}),
      'GET /api/collection/followed-sets': reply.json([]),
    });
    const { container } = renderRoute(`/extensions/${DETAIL.id}`);

    await waitFor(() => expect(container.querySelectorAll('.card-skeleton-grid .skeleton--card')).toHaveLength(12));
    expect((container.querySelector('.skeleton--card') as HTMLElement).style.aspectRatio).toBe('421 / 614');
    expect(container.querySelector('.binder-layout .binder-side .skeleton--block')).not.toBeNull();
  });
});

describe("Classeur d'une extension", () => {
  it('affiche le fil d’Ariane Extensions › nom, sans lien de retour', async () => {
    mockBinder(reply.json(DETAIL));
    renderRoute(`/extensions/${DETAIL.id}`);

    await screen.findByRole('heading', { level: 1, name: /Brumes du Marais/ });
    const crumbs = screen.getByRole('navigation', { name: "Fil d'Ariane" });
    expect(within(crumbs).getByRole('link', { name: 'Extensions' })).toHaveAttribute('href', '/extensions');
    expect(within(crumbs).getByText('Brumes du Marais')).toHaveAttribute('aria-current', 'page');
    expect(screen.queryByRole('link', { name: '← Mes extensions' })).toBeNull();
  });

  it('lays the page out in two columns: a summary aside and the main area with the grid', async () => {
    mockBinder(reply.json(DETAIL));
    const { container } = renderRoute(`/extensions/${DETAIL.id}`);

    await screen.findByRole('heading', { level: 1, name: /Brumes du Marais/ });
    const layout = container.querySelector('.binder-layout') as HTMLElement;
    const side = layout.querySelector('aside.binder-side') as HTMLElement;
    const main = layout.querySelector('.binder-main') as HTMLElement;
    expect(within(side).getByRole('navigation', { name: "Fil d'Ariane" })).toBeInTheDocument();
    expect(within(side).getByRole('heading', { level: 1 })).toBeInTheDocument();
    expect(within(side).getByRole('button', { name: 'Ajout rapide' })).toBeInTheDocument();
    expect(within(main).getByRole('searchbox', { name: 'Rechercher une carte (numéro ou nom)' })).toBeInTheDocument();
    expect(within(main).getByRole('list', { name: 'Cartes' })).toBeInTheDocument();
    expect(within(main).queryByRole('button', { name: 'Possédées' })).not.toBeInTheDocument();
  });

  it('shows cards in natural order with name in user card language falling back to english and placeholder when no image', async () => {
    mockBinder(reply.json(DETAIL));
    renderRoute(`/extensions/${DETAIL.id}`);

    expect(await screen.findByRole('heading', { level: 1, name: /Brumes du Marais/ })).toBeInTheDocument();
    expect(screen.getByText('Prête')).toBeInTheDocument();
    expect(screen.getByText('4 cartes')).toBeInTheDocument();

    const tiles = within(grid()).getAllByRole('listitem');
    expect(tileNumbers()).toEqual(['001', '002', '010', 'A01']);
    expect(within(tiles[0]).getByText('Sentinelle Gardebrume')).toBeInTheDocument();
    expect(within(tiles[1]).getByText('Mistwarden Archer')).toBeInTheDocument();
    expect(within(tiles[0]).getByRole('img', { name: 'Sentinelle Gardebrume' })).toHaveAttribute(
      'src',
      '/api/catalog/images/yugioh/DEMO1/001.jpg',
    );
    expect(within(tiles[1]).queryByRole('img')).not.toBeInTheDocument();
    expect(within(tiles[1]).getByTestId('card-placeholder')).toBeInTheDocument();
  });

  it('shows the placeholder for an image url outside our API', async () => {
    mockBinder(
      reply.json({
        ...DETAIL,
        cards: [
          card('001', { en: 'Remote' }, undefined, { imageUrl: 'https://images.ygoprodeck.com/images/cards/1.jpg' }),
          card('002', { en: 'Protocol relative' }, undefined, { imageUrl: '//evil.example/2.jpg' }),
        ],
      }),
    );
    renderRoute(`/extensions/${DETAIL.id}`);

    await screen.findByRole('heading', { level: 1 });
    expect(within(grid()).queryByRole('img')).not.toBeInTheDocument();
    expect(within(grid()).getAllByTestId('card-placeholder')).toHaveLength(2);
  });

  it('card count uses the singular for one card', async () => {
    mockBinder(reply.json({ ...DETAIL, cards: [CARDS[0]] }));
    renderRoute(`/extensions/${DETAIL.id}`);

    expect(await screen.findByText('1 carte')).toBeInTheDocument();
  });

  it('shows quantity badge and dims missing cards', async () => {
    mockBinder(reply.json(DETAIL), [holding('001', 'C', 2), holding('001', 'C', 1, 'en'), holding('010', 'GR', 1)]);
    renderRoute(`/extensions/${DETAIL.id}`);

    await screen.findByRole('heading', { level: 1 });
    expect(await within(grid()).findByText('×3')).toBeInTheDocument();
    const tiles = within(grid()).getAllByRole('listitem');
    expect(within(tiles[0]).getByText('×3')).toBeInTheDocument();
    expect(within(tiles[0]).getByTestId('card-tile')).not.toHaveClass('tile--missing');
    expect(within(tiles[0]).getByTestId('card-tile')).toHaveClass('fx-C');
    expect(within(tiles[2]).getByText('×1')).toBeInTheDocument();
    expect(within(tiles[2]).getByTestId('card-tile')).toHaveClass('fx-GR');

    expect(within(tiles[1]).getByTestId('card-tile')).toHaveClass('tile--missing');
    expect(within(tiles[1]).getByText('Manquante')).toBeInTheDocument();
    expect(within(tiles[1]).queryByText(/^×/)).not.toBeInTheDocument();

    // Mini tableau de bord : 2 cartes sur 4, 4 exemplaires, 2 doubles
    const summary = screen.getByRole('group', { name: 'Progression' });
    expect(within(summary).getByRole('img', { name: '50 % des cartes possédées' })).toBeInTheDocument();
    expect(within(summary).getByText('2 / 4')).toBeInTheDocument();
    expect(within(summary).getByText('Exemplaires').previousSibling).toHaveTextContent('4');
    expect(within(summary).getByText('Doubles').previousSibling).toHaveTextContent('2');

    // Compteurs des statuts
    expect(screen.getByRole('button', { name: 'Possédées 2' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Manquantes 2' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Doubles 1' })).toBeInTheDocument();

    await userEvent.setup().click(screen.getByRole('button', { name: 'Manquantes 2' }));
    expect(tileNumbers()).toEqual(['002', 'A01']);
  });

  it('shows a neutral state, not every card missing, while holdings load or fail', async () => {
    let release: () => void = () => {};
    const pending = new Promise<void>((resolve) => {
      release = resolve;
    });
    mockApi({
      'GET /api/me': reply.json(ME),
      [SET_URL]: reply.json(DETAIL),
      [HOLDINGS_URL]: async () => {
        await pending;
        return reply.json([holding('001', 'C', 1)]);
      },
    });
    const first = renderRoute(`/extensions/${DETAIL.id}`);

    await screen.findByRole('heading', { level: 1 });
    const expectNeutral = () => {
      expect(screen.queryByText('Manquante')).not.toBeInTheDocument();
      expect(within(grid()).getAllByTestId('card-tile').some((tile) => tile.classList.contains('tile--missing'))).toBe(false);
      expect(screen.queryByRole('img', { name: /des cartes possédées/ })).not.toBeInTheDocument();
      expect(screen.queryByText(/^\d+\/\d+$/)).not.toBeInTheDocument();
      expect(screen.getByRole('button', { name: 'Manquantes' })).toBeInTheDocument();
      expect(screen.getByRole('button', { name: 'Commune' })).toBeInTheDocument();
    };
    expect(screen.getByText('Chargement de ta collection…')).toBeInTheDocument();
    expectNeutral();

    release();
    expect(await screen.findByRole('img', { name: '25 % des cartes possédées' })).toBeInTheDocument();
    expect(screen.getAllByText('Manquante')).toHaveLength(3);
    first.unmount();

    // Échec du chargement des possessions : message d'erreur, toujours sans compteurs à zéro.
    mockApi({
      'GET /api/me': reply.json(ME),
      [SET_URL]: reply.json(DETAIL),
      [HOLDINGS_URL]: reply.problem(500, 'internal_error'),
    });
    renderRoute(`/extensions/${DETAIL.id}`);
    expect(await screen.findByRole('alert')).toHaveTextContent('Erreur du serveur. Réessaie plus tard.');
    expect(screen.queryByText('Chargement de ta collection…')).not.toBeInTheDocument();
    expectNeutral();
  });

  it('clicking a rarity bar filters by rarity in version view', async () => {
    mockBinder(reply.json(DETAIL), [holding('001', 'SCR', 1)]);
    renderRoute(`/extensions/${DETAIL.id}`);
    const user = userEvent.setup();

    await screen.findByRole('heading', { level: 1 });
    const bars = screen.getByRole('group', { name: 'Raretés' });
    expect(await within(bars).findByText('1/1')).toBeInTheDocument();
    await user.click(within(bars).getByRole('button', { name: /Secret Rare/ }));

    expect(screen.getByRole('button', { name: 'Par version' })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByRole('button', { name: 'Secret Rare 1/1' })).toHaveAttribute('aria-pressed', 'true');
    expect(tileNumbers()).toEqual(['001']);
    expect(within(grid()).getByText('Secret')).toHaveClass('rarity--prestige');

    await user.click(screen.getByRole('button', { name: 'Toutes raretés' }));
    expect(tileNumbers()).toEqual(['001', '001', '002', '010', 'A01']);
  });

  it('filters by family with translated labels and by search', async () => {
    mockBinder(reply.json(DETAIL));
    renderRoute(`/extensions/${DETAIL.id}`);
    const user = userEvent.setup();

    await screen.findByRole('heading', { level: 1 });
    const family = screen.getByRole('combobox', { name: 'Famille' });
    expect(within(family).getAllByRole('option').map((o) => o.textContent)).toEqual([
      'Toutes les familles',
      'Monstre',
      'Magie',
      'relic',
    ]);
    await user.selectOptions(family, 'Magie');
    expect(tileNumbers()).toEqual(['010']);
    await user.selectOptions(family, 'Toutes les familles');

    await user.type(screen.getByRole('searchbox', { name: 'Rechercher une carte (numéro ou nom)' }), 'DEMO1-002');
    await waitFor(() => expect(tileNumbers()).toEqual(['002']));
  });

  it('waits 300 ms after the last keystroke to filter by search, and never stores the search', async () => {
    mockBinder(reply.json(DETAIL));
    renderRoute(`/extensions/${DETAIL.id}`);
    await screen.findByRole('heading', { level: 1 });
    vi.useFakeTimers();
    const store = vi.spyOn(Storage.prototype, 'setItem');
    const search = screen.getByRole('searchbox', { name: 'Rechercher une carte (numéro ou nom)' });

    fireEvent.change(search, { target: { value: 'D' } });
    await act(() => vi.advanceTimersByTimeAsync(200));
    fireEvent.change(search, { target: { value: 'DEMO1-002' } });
    await act(() => vi.advanceTimersByTimeAsync(299));
    expect(tileNumbers()).toEqual(['001', '002', '010', 'A01']);
    await act(() => vi.advanceTimersByTimeAsync(1));
    expect(tileNumbers()).toEqual(['002']);
    expect(store).not.toHaveBeenCalled();
  });

  it('stores only the explicit filter changes: a click on a rarity bar stores nothing and is not kept', async () => {
    mockBinder(reply.json(DETAIL), [holding('001', 'SCR', 1)]);
    renderRoute(`/extensions/${DETAIL.id}`);
    const user = userEvent.setup();
    await screen.findByRole('heading', { level: 1 });
    const store = vi.spyOn(Storage.prototype, 'setItem');

    const bars = screen.getByRole('group', { name: 'Raretés' });
    await user.click(await within(bars).findByRole('button', { name: /Secret Rare/ }));
    expect(screen.getByRole('button', { name: 'Par version' })).toHaveAttribute('aria-pressed', 'true');
    expect(store).not.toHaveBeenCalled();

    await user.selectOptions(screen.getByRole('combobox', { name: 'Tri' }), 'Nom');
    expect(store).toHaveBeenCalledTimes(1);
    expect(JSON.parse(localStorage.getItem('classeur.binder.prefs') ?? '{}')).toEqual({ status: 'all', group: 'card', sort: 'name' });
  });

  it('puts the extended art and GMR texts on the tile from fr.json, not in the stylesheet', async () => {
    const extended = { code: 'EA', label: 'Extended Art', shortLabel: 'EA', prestige: false, quickHint: null };
    const gmr = { code: 'GMR', label: 'Ghost Mosaic Rare', shortLabel: 'GMR', prestige: true, quickHint: null };
    mockBinder(
      reply.json({
        ...DETAIL,
        cards: [card('001', { en: 'Plain' }, [RARITIES.C]), card('002', { en: 'Wide' }, [extended]), card('003', { en: 'Mosaic' }, [gmr])],
      }),
    );
    renderRoute(`/extensions/${DETAIL.id}`);

    await screen.findByRole('heading', { level: 1 });
    const tiles = within(grid()).getAllByTestId('card-tile');
    expect(tiles[0]).not.toHaveAttribute('data-label');
    expect(tiles[1]).toHaveAttribute('data-label', 'EXTENDED ART');
    expect(tiles[2]).toHaveAttribute('data-label', 'GMR · /100');
  });

  describe('per-printing images', () => {
    const extended = { code: 'EA', label: 'Extended Art', shortLabel: 'EA', prestige: false, quickHint: null };
    const OWN = '/api/catalog/images/yugioh/DEMO1/001-SCR.jpg';
    function twoPrintings() {
      const base = card('001', { en: 'Sentinel' }, [extended, RARITIES.C]);
      return {
        ...DETAIL,
        cards: [{ ...base, printings: base.printings.map((p) => (p.rarity.code === 'EA' ? { ...p, imageUrl: OWN } : p)) }],
      };
    }

    it('by version, a printing with its own image shows it without data-label but keeps its fx class', async () => {
      localStorage.setItem('classeur.binder.prefs', JSON.stringify({ group: 'version' }));
      mockBinder(reply.json(twoPrintings()));
      renderRoute(`/extensions/${DETAIL.id}`);

      await screen.findByRole('heading', { level: 1 });
      const tiles = within(grid()).getAllByTestId('card-tile');
      expect(tiles).toHaveLength(2);
      expect(within(tiles[0]).getByRole('img')).toHaveAttribute('src', OWN);
      expect(tiles[0]).not.toHaveAttribute('data-label');
      expect(tiles[0]).toHaveClass('fx-EA', 'tile--real');
    });

    it('by version, a printing without its own image shows the card image and its data-label', async () => {
      localStorage.setItem('classeur.binder.prefs', JSON.stringify({ group: 'version' }));
      const data = twoPrintings();
      data.cards[0].printings[0].imageUrl = null;
      mockBinder(reply.json(data));
      renderRoute(`/extensions/${DETAIL.id}`);

      await screen.findByRole('heading', { level: 1 });
      const tiles = within(grid()).getAllByTestId('card-tile');
      expect(within(tiles[0]).getByRole('img')).toHaveAttribute('src', '/api/catalog/images/yugioh/DEMO1/001.jpg');
      expect(tiles[0]).toHaveAttribute('data-label', 'EXTENDED ART');
    });

    it('by card, the shown printing with its own image gives it to the tile', async () => {
      mockBinder(reply.json(twoPrintings()));
      renderRoute(`/extensions/${DETAIL.id}`);

      await screen.findByRole('heading', { level: 1 });
      const tiles = within(grid()).getAllByTestId('card-tile');
      expect(tiles).toHaveLength(1);
      expect(within(tiles[0]).getByRole('img')).toHaveAttribute('src', OWN);
      expect(tiles[0]).not.toHaveAttribute('data-label');
      expect(tiles[0]).toHaveClass('fx-EA');
    });

    it('opening the zoom from a version tile shows that version, not the first one, and navigation resets it', async () => {
      const OWN_C = '/api/catalog/images/yugioh/DEMO1/001-C.jpg';
      const data = twoPrintings();
      data.cards[0].printings[1].imageUrl = OWN_C;
      const second = card('002', { en: 'Guardian' }, [RARITIES.C]);
      data.cards.push(second);
      localStorage.setItem('classeur.binder.prefs', JSON.stringify({ group: 'version' }));
      mockBinder(reply.json(data));
      const user = userEvent.setup();
      renderRoute(`/extensions/${DETAIL.id}`);

      await screen.findByRole('heading', { level: 1 });
      const tiles = within(grid()).getAllByTestId('card-tile');
      await user.click(tiles[1]);

      const dialog = await screen.findByRole('dialog');
      expect(within(dialog).getByRole('img', { name: 'Sentinel' })).toHaveAttribute('src', OWN_C);

      // Switching inside the zoom still works, and moving away then back returns to the tile's version
      await user.click(within(dialog).getAllByRole('button', { pressed: false })[0]);
      expect(within(dialog).getByRole('img', { name: 'Sentinel' })).toHaveAttribute('src', OWN);
      await user.click(within(dialog).getByRole('button', { name: 'Carte suivante' }));
      await user.click(within(dialog).getByRole('button', { name: 'Carte précédente' }));
      expect(within(dialog).getByRole('img', { name: 'Sentinel' })).toHaveAttribute('src', OWN_C);
    });

    it('by card, a shown printing without its own image shows the card image and its data-label', async () => {
      const data = twoPrintings();
      data.cards[0].printings[0].imageUrl = null;
      mockBinder(reply.json(data));
      renderRoute(`/extensions/${DETAIL.id}`);

      await screen.findByRole('heading', { level: 1 });
      const tiles = within(grid()).getAllByTestId('card-tile');
      expect(tiles).toHaveLength(1);
      expect(within(tiles[0]).getByRole('img')).toHaveAttribute('src', '/api/catalog/images/yugioh/DEMO1/001.jpg');
      expect(tiles[0]).toHaveAttribute('data-label', 'EXTENDED ART');
    });
  });

  it('shows the status filters as inactive in the neutral state, whatever the stored status', async () => {
    localStorage.setItem('classeur.binder.prefs', JSON.stringify({ status: 'owned' }));
    mockApi({
      'GET /api/me': reply.json(ME),
      [SET_URL]: reply.json(DETAIL),
      [HOLDINGS_URL]: reply.problem(500, 'internal_error'),
    });
    renderRoute(`/extensions/${DETAIL.id}`);

    await screen.findByRole('alert');
    for (const name of ['Toutes', 'Possédées', 'Manquantes', 'Doubles']) {
      expect(screen.getByRole('button', { name })).toHaveAttribute('aria-pressed', 'false');
      expect(screen.getByRole('button', { name })).toBeDisabled();
    }
    // Sans possessions connues, le statut mémorisé ne masque aucune carte.
    expect(tileNumbers()).toEqual(['001', '002', '010', 'A01']);
  });

  it('shows no « Prête » text in the header while the set is syncing', async () => {
    mockBinder(() => reply.json({ ...DETAIL, status: 'syncing', cards: [] }));
    renderRoute(`/extensions/${DETAIL.id}`);
    expect(await screen.findByText('Synchronisation…')).toBeInTheDocument();
    expect(screen.queryByText('Prête')).not.toBeInTheDocument();
  });

  it('polls every 5 s while queued or syncing', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const steps: SetDetail[] = [
      { ...DETAIL, status: 'queued', cards: [] },
      { ...DETAIL, status: 'syncing', cards: [] },
      { ...DETAIL, cards: [CARDS[0]] },
    ];
    let served = 0;
    const api = mockBinder(() => reply.json(steps[Math.min(served++, steps.length - 1)]));
    renderRoute(`/extensions/${DETAIL.id}`);
    const polls = () => api.called(SET_URL).length;

    expect(await screen.findByText('En préparation')).toBeInTheDocument();
    expect(polls()).toBe(1);

    await act(() => vi.advanceTimersByTimeAsync(5000));
    expect(await screen.findByText('Synchronisation…')).toBeInTheDocument();
    expect(polls()).toBe(2);

    await act(() => vi.advanceTimersByTimeAsync(5000));
    expect(await screen.findByText('Prête')).toBeInTheDocument();
    expect(polls()).toBe(3);

    // Prête avec toutes ses images : on s'arrête.
    await act(() => vi.advanceTimersByTimeAsync(15000));
    expect(polls()).toBe(3);
  });

  it('keeps polling a ready set with missing images for two minutes at most', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const api = mockBinder(reply.json(DETAIL));
    renderRoute(`/extensions/${DETAIL.id}`);
    const polls = () => api.called(SET_URL).length;

    expect(await screen.findByText('Prête')).toBeInTheDocument();
    expect(polls()).toBe(1);

    await act(() => vi.advanceTimersByTimeAsync(5000));
    expect(polls()).toBe(2);

    await act(() => vi.advanceTimersByTimeAsync(120000));
    const afterWindow = polls();
    expect(afterWindow).toBeGreaterThan(20);

    await act(() => vi.advanceTimersByTimeAsync(30000));
    expect(polls()).toBe(afterWindow);
  });

  it('image poll window starts when ready is first seen', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    let ready = false;
    const api = mockBinder(() => reply.json(ready ? DETAIL : { ...DETAIL, status: 'queued', cards: [] }));
    renderRoute(`/extensions/${DETAIL.id}`);
    const polls = () => api.called(SET_URL).length;

    expect(await screen.findByText('En préparation')).toBeInTheDocument();
    await act(() => vi.advanceTimersByTimeAsync(150000));
    ready = true;
    await act(() => vi.advanceTimersByTimeAsync(5000));
    expect(await screen.findByText('Prête')).toBeInTheDocument();

    // Plus de 2 min après le montage, mais l'extension vient d'être vue prête avec des images manquantes.
    const whenReady = polls();
    await act(() => vi.advanceTimersByTimeAsync(5000));
    expect(polls()).toBe(whenReady + 1);
    await act(() => vi.advanceTimersByTimeAsync(60000));
    expect(polls()).toBe(whenReady + 13);

    await act(() => vi.advanceTimersByTimeAsync(120000));
    const afterWindow = polls();
    await act(() => vi.advanceTimersByTimeAsync(30000));
    expect(polls()).toBe(afterWindow);
  });

  it('does not poll a ready set whose images are all there', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const api = mockBinder(reply.json({ ...DETAIL, cards: [CARDS[0]] }));
    renderRoute(`/extensions/${DETAIL.id}`);

    expect(await screen.findByText('Prête')).toBeInTheDocument();
    await act(() => vi.advanceTimersByTimeAsync(15000));
    expect(api.called(SET_URL)).toHaveLength(1);
  });

  it('prefs survive reload and broken localStorage', async () => {
    mockBinder(reply.json(DETAIL), [holding('001', 'C', 1)]);
    const first = renderRoute(`/extensions/${DETAIL.id}`);
    const user = userEvent.setup();

    await screen.findByRole('heading', { level: 1 });
    await user.click(screen.getByRole('button', { name: 'Par version' }));
    await user.click(screen.getByRole('button', { name: /^Possédées/ }));
    await user.selectOptions(screen.getByRole('combobox', { name: 'Tri' }), 'Nom');
    first.unmount();

    const second = renderRoute(`/extensions/${DETAIL.id}`);
    await screen.findByRole('heading', { level: 1 });
    expect(screen.getByRole('button', { name: 'Par version' })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByRole('button', { name: /^Possédées/ })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByRole('combobox', { name: 'Tri' })).toHaveValue('name');
    expect(await within(grid()).findByText('×1')).toBeInTheDocument();
    expect(tileNumbers()).toEqual(['001']);
    second.unmount();

    // Stockage indisponible (navigation privée, quota) : la page s'affiche avec les valeurs par défaut et reste utilisable.
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new Error('denied');
    });
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('denied');
    });
    renderRoute(`/extensions/${DETAIL.id}`);
    await screen.findByRole('heading', { level: 1 });
    expect(screen.getByRole('button', { name: 'Par carte' })).toHaveAttribute('aria-pressed', 'true');
    await user.click(screen.getByRole('button', { name: 'Par version' }));
    expect(screen.getByRole('button', { name: 'Par version' })).toHaveAttribute('aria-pressed', 'true');
    expect(tileNumbers()).toEqual(['001', '001', '002', '010', 'A01']);
  });

  it('header value sums owned quantities, all languages, times the reference price', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      [SET_URL]: reply.json(DETAIL),
      [HOLDINGS_URL]: reply.json([holding('001', 'C', 2), holding('001', 'C', 1, 'en'), holding('010', 'GR', 1), holding('002', 'C', 4)]),
      [PRICES_URL]: reply.json({
        priceDate: '2026-12-20',
        prices: {
          [printingId('001', 'C')]: priceView('2026-12-20', { trend: 150, avg30: 9999 }),
          [printingId('010', 'GR')]: priceView('2026-12-19', { avg: 1000 }),
          [printingId('001', 'SCR')]: priceView('2026-12-20', { trend: 5000 }),
        },
      }),
    });
    renderRoute(`/extensions/${DETAIL.id}`);

    const summary = await screen.findByRole('group', { name: 'Progression' });
    // (2 FR + 1 EN) × 1,50 € + 1 × 10,00 € ; 002 sans cote ne compte pas, la Secret non possédée non plus.
    await waitFor(() => expect(plain(within(summary).getByText('Valeur').previousSibling?.textContent)).toBe('14,50 €'));
    expect(screen.getByText('Cote du 20/12/2026')).toBeInTheDocument();
  });

  it('header value is a dash without any price', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      [SET_URL]: reply.json(DETAIL),
      [HOLDINGS_URL]: reply.json([holding('001', 'C', 2)]),
      [PRICES_URL]: reply.json({ priceDate: null, prices: {} }),
    });
    renderRoute(`/extensions/${DETAIL.id}`);

    const summary = await screen.findByRole('group', { name: 'Progression' });
    expect(within(summary).getByText('Valeur').previousSibling).toHaveTextContent('—');
    expect(screen.queryByText(/^Cote du/)).not.toBeInTheDocument();
  });

  it('header value is a dash when the set is priced but none of the owned versions is', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      [SET_URL]: reply.json(DETAIL),
      [HOLDINGS_URL]: reply.json([holding('002', 'C', 4)]),
      [PRICES_URL]: reply.json({
        priceDate: '2026-12-20',
        prices: { [printingId('001', 'C')]: priceView('2026-12-20', { trend: 150 }) },
      }),
    });
    const { queryClient } = renderRoute(`/extensions/${DETAIL.id}`);

    const summary = await screen.findByRole('group', { name: 'Progression' });
    // Une fois les cotes lues, l'extension est cotée (001) mais aucune version possédée (002) ne l'est : pas de « 0,00 € ».
    await waitFor(() => expect(queryClient.getQueryState(setPricesKey(DETAIL.id))?.status).toBe('success'));
    await act(() => new Promise((resolve) => setTimeout(resolve, 0)));
    expect(within(summary).getByText('Valeur').previousSibling).toHaveTextContent('—');
    expect(screen.queryByText(/^Cote du/)).not.toBeInTheDocument();
  });
});

describe('Panneau du zoom', () => {
  function mockPanel(holdings: Holding[] = []) {
    return mockApi({
      'GET /api/me': reply.json(ME),
      [SET_URL]: reply.json(DETAIL),
      [HOLDINGS_URL]: reply.json(holdings),
      [BATCHES_URL]: reply.json([]),
    });
  }

  it('on a wide screen, opens beside the grid, follows the clicked tile and gives the focus back on Escape', async () => {
    stubViewport(1280);
    mockPanel();
    const user = userEvent.setup();
    const { container } = renderRoute(`/extensions/${DETAIL.id}`);

    await user.click(await screen.findByRole('button', { name: /Sentinelle/ }));
    const panel = screen.getByRole('dialog', { name: 'Sentinelle Gardebrume' });
    expect(panel).toHaveAttribute('aria-modal', 'false');
    expect(panel).toHaveClass('side-panel--overlay');
    expect(container.querySelector('.binder-layout')).toContainElement(panel);
    expect(document.body.style.overflow).toBe('');

    const archer = screen.getByRole('button', { name: /Mistwarden Archer/ });
    await user.click(archer);
    expect(screen.getAllByRole('dialog')).toHaveLength(1);
    expect(screen.getByRole('dialog')).toHaveAccessibleName('Mistwarden Archer');

    await user.keyboard('{Escape}');
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(archer).toHaveFocus();
  });

  it('stays on its card when it leaves the filters, and « Carte suivante » starts from its place', async () => {
    stubViewport(1280);
    mockPanel([holding('001', 'C', 1), holding('A01', 'C', 1)]);
    const user = userEvent.setup();
    renderRoute(`/extensions/${DETAIL.id}`);

    await user.click(await screen.findByRole('button', { name: /Mistwarden Archer/ }));
    await user.click(screen.getByRole('button', { name: /Possédées/ }));
    await waitFor(() => expect(tileNumbers()).toEqual(['001', 'A01']));
    expect(screen.getByRole('dialog')).toHaveAccessibleName('Mistwarden Archer');

    await user.click(screen.getByRole('button', { name: 'Carte suivante' }));
    expect(screen.getByRole('dialog')).toHaveAccessibleName('Strange Relic');
  });

  it('« Ajout rapide » opened over the panel is the only dialog, then the panel comes back with its card and state', async () => {
    stubViewport(1280);
    mockPanel();
    const user = userEvent.setup();
    renderRoute(`/extensions/${DETAIL.id}`);

    await user.click(await screen.findByRole('button', { name: /Sentinelle/ }));
    await user.selectOptions(within(screen.getByRole('dialog')).getByLabelText('Langue'), 'en');
    const open = screen.getByRole('button', { name: 'Ajout rapide' });
    await user.click(open);
    expect(screen.getByRole('dialog', { name: 'Ajout rapide' })).toHaveAttribute('aria-modal', 'true');
    // The panel steps aside while the quick entry is open: one dialog only.
    expect(screen.getAllByRole('dialog')).toHaveLength(1);

    await user.keyboard('{Escape}');
    expect(screen.queryByRole('dialog', { name: 'Ajout rapide' })).not.toBeInTheDocument();
    expect(screen.getAllByRole('dialog')).toHaveLength(1);
    const panel = screen.getByRole('dialog');
    expect(panel).toHaveAccessibleName('Sentinelle Gardebrume');
    expect(within(panel).getByLabelText('Langue')).toHaveValue('en');
    // The quick entry gives the focus back to its button; the panel coming back does not take it.
    expect(open).toHaveFocus();
  });

  it('a set going back to syncing closes the quick entry and lets the panel come back', async () => {
    stubViewport(1280);
    let status = 'ready';
    mockApi({
      'GET /api/me': reply.json(ME),
      [SET_URL]: () => reply.json({ ...DETAIL, status }),
      [HOLDINGS_URL]: reply.json([]),
      [BATCHES_URL]: reply.json([]),
    });
    const user = userEvent.setup();
    const { queryClient } = renderRoute(`/extensions/${DETAIL.id}`);

    await user.click(await screen.findByRole('button', { name: /Sentinelle/ }));
    await user.click(screen.getByRole('button', { name: 'Ajout rapide' }));
    status = 'syncing';
    await act(() => queryClient.invalidateQueries({ queryKey: ['catalog-set', DETAIL.id] }));

    await waitFor(() => expect(screen.queryByRole('dialog', { name: 'Ajout rapide' })).not.toBeInTheDocument());
    expect(screen.getByRole('dialog')).toHaveAccessibleName('Sentinelle Gardebrume');

    // Ready again: the quick entry does not reopen by itself.
    status = 'ready';
    await act(() => queryClient.invalidateQueries({ queryKey: ['catalog-set', DETAIL.id] }));
    await waitFor(() => expect(screen.getByRole('button', { name: 'Ajout rapide' })).toBeEnabled());
    expect(screen.queryByRole('dialog', { name: 'Ajout rapide' })).not.toBeInTheDocument();
  });

  it('with the focus lost on the page body, arrows and Escape still drive the panel', async () => {
    stubViewport(1280);
    mockPanel();
    const user = userEvent.setup();
    renderRoute(`/extensions/${DETAIL.id}`);

    await user.click(await screen.findByRole('button', { name: /Sentinelle/ }));
    (document.activeElement as HTMLElement).blur();
    expect(document.activeElement).toBe(document.body);
    await user.keyboard('{ArrowRight}');
    expect(screen.getByRole('dialog')).toHaveAccessibleName('Mistwarden Archer');
    await user.keyboard('{Escape}');
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });

  it('Escape in the search field is left to the field: the panel stays open', async () => {
    stubViewport(1280);
    mockPanel();
    const user = userEvent.setup();
    renderRoute(`/extensions/${DETAIL.id}`);

    await user.click(await screen.findByRole('button', { name: /Sentinelle/ }));
    await user.click(screen.getByRole('searchbox', { name: 'Rechercher une carte (numéro ou nom)' }));
    await user.keyboard('{Escape}');
    expect(screen.getByRole('dialog')).toHaveAccessibleName('Sentinelle Gardebrume');
  });

  it('arrow keys move the panel from a grid tile, not from the sidebar', async () => {
    stubViewport(1280);
    mockPanel();
    const user = userEvent.setup();
    renderRoute(`/extensions/${DETAIL.id}`);

    await user.click(await screen.findByRole('button', { name: /Sentinelle/ }));
    screen.getByRole('button', { name: /Possédées/ }).focus();
    await user.keyboard('{ArrowRight}');
    expect(screen.getByRole('dialog')).toHaveAccessibleName('Sentinelle Gardebrume');

    screen.getByRole('button', { name: /Sentinelle/ }).focus();
    await user.keyboard('{ArrowRight}');
    expect(screen.getByRole('dialog')).toHaveAccessibleName('Mistwarden Archer');
  });

  it('le panneau ouvert ne resserre plus la grille', async () => {
    stubViewport(1280);
    mockPanel();
    const user = userEvent.setup();
    const { container } = renderRoute(`/extensions/${DETAIL.id}`);

    await user.click(await screen.findByRole('button', { name: /Sentinelle/ }));

    expect(container.querySelector('.binder-layout')).not.toHaveClass('binder-layout--panel');
    expect(screen.getByRole('dialog')).toHaveClass('side-panel--overlay');
  });

  it.each([
    [600, true],
    [1200, false],
  ])('la colonne de résumé (%i px) colle en haut si elle tient, sinon en bas', async (height, sticky) => {
    vi.stubGlobal('innerHeight', 800);
    vi.spyOn(HTMLElement.prototype, 'offsetHeight', 'get').mockReturnValue(height);
    mockPanel();
    renderRoute(`/extensions/${DETAIL.id}`);
    await screen.findByRole('button', { name: /Sentinelle/ });

    const aside = screen.getByRole('complementary', { name: /Résumé de l/ });
    expect(aside.classList.contains('binder-side--sticky')).toBe(sticky);
    expect(aside.classList.contains('binder-side--tall')).toBe(!sticky);
  });

  it('les flèches gardent la tuile affichée en vue sur grand écran seulement', async () => {
    const viewport = stubViewport(1280);
    const scrolled: [string | null, unknown][] = [];
    HTMLElement.prototype.scrollIntoView = function (options) {
      scrolled.push([this.getAttribute('data-item-key'), options]);
    };
    mockPanel();
    const user = userEvent.setup();
    renderRoute(`/extensions/${DETAIL.id}`);

    await user.click(await screen.findByRole('button', { name: /Sentinelle/ }));
    await user.keyboard('{ArrowRight}');
    const archer = screen.getByRole('button', { name: /Mistwarden Archer/ });
    expect(scrolled).toEqual([[archer.getAttribute('data-item-key'), { block: 'nearest' }]]);

    act(() => viewport.setWidth(375));
    await user.click(screen.getByRole('button', { name: 'Carte suivante' }));
    expect(scrolled).toHaveLength(1);
    delete (HTMLElement.prototype as Partial<HTMLElement>).scrollIntoView;
  });

  it('passer de 1280 à 375 puis 1280 panneau ouvert ne laisse pas de verrou', async () => {
    const viewport = stubViewport(1280);
    mockPanel();
    const user = userEvent.setup();
    renderRoute(`/extensions/${DETAIL.id}`);

    await user.click(await screen.findByRole('button', { name: /Mistwarden Archer/ }));
    expect(screen.getByRole('dialog')).toHaveAttribute('aria-modal', 'false');

    act(() => viewport.setWidth(375));
    const drawer = screen.getByRole('dialog', { name: 'Mistwarden Archer' });
    expect(drawer).toHaveAttribute('aria-modal', 'true');
    expect(document.body.style.overflow).toBe('hidden');
    expect(drawer).toContainElement(document.activeElement as HTMLElement);
    expect(drawer).not.toHaveClass('side-panel--overlay');

    act(() => viewport.setWidth(1280));
    expect(screen.getByRole('dialog', { name: 'Mistwarden Archer' })).toHaveAttribute('aria-modal', 'false');
    expect(screen.getByRole('dialog')).toHaveClass('side-panel--overlay');
    expect(document.body.style.overflow).toBe('');
  });
});
