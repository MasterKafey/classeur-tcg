import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply, stubViewport, type Handler } from '../../test-utils';
import type { Holding } from '../../api/types';
import { batch, batchId, BATCHES_URL, HOLDINGS_URL, undoUrl } from './quickEntryTestData';
import { card, DETAIL, holding, printingId, RARITIES } from './testData';
import { priceView } from '../pricing/priceTestData';

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
  localStorage.clear();
});

const SET_URL = `GET /api/catalog/sets/${DETAIL.id}`;
const ADJUST_URL = 'POST /api/collection/adjustments';
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
const PRICES_URL = `GET /api/pricing/sets/${DETAIL.id}/prices`;
const historyUrl = (id: string) => `GET /api/pricing/printings/${id}/history`;
const linksUrl = (id: string) => `GET /api/catalog/printings/${id}/links`;
const plain = (text: string | null) => (text ?? '').replace(/[\u00a0\u202f]/g, ' ');
const toast = () => screen.getByRole('status', { name: 'Notifications' });

function mockZoom(holdings: Holding[] = [], overrides: Record<string, Handler> = {}, me = ME) {
  return mockApi({
    'GET /api/me': reply.json(me),
    [SET_URL]: reply.json(DETAIL),
    [HOLDINGS_URL]: reply.json(holdings),
    [BATCHES_URL]: reply.json([]),
    ...overrides,
  });
}

// Same behaviour as a side panel on a wide screen and as a modal drawer on a narrow one.
const MODES = [
  { mode: 'panneau latéral', width: 1280, modal: false },
  { mode: 'tiroir', width: 375, modal: true },
];
let expectedModal = false;

async function openTile(name: RegExp) {
  const user = userEvent.setup();
  renderRoute(`/extensions/${DETAIL.id}`);
  const tile = await screen.findByRole('button', { name });
  await user.click(tile);
  const dialog = await screen.findByRole('dialog');
  expect(dialog).toHaveAttribute('aria-modal', String(expectedModal));
  return { user, dialog, tile };
}

describe.each(MODES)("Zoom d'une carte ($mode)", ({ width, modal }) => {
  beforeEach(() => {
    stubViewport(width);
    expectedModal = modal;
  });

  it('shows every printing with quantities per language and the type line', async () => {
    mockZoom([holding('001', 'C', 2), holding('001', 'C', 1, 'en'), holding('001', 'SCR', 1)]);
    const { dialog } = await openTile(/Sentinelle/);

    expect(within(dialog).getByRole('heading', { name: 'Sentinelle Gardebrume' })).toBeInTheDocument();
    expect(within(dialog).getByText('001')).toBeInTheDocument();
    expect(within(dialog).getByText('Monstre · Effet')).toBeInTheDocument();
    expect(within(dialog).getByRole('img', { name: 'Sentinelle Gardebrume' })).toHaveAttribute(
      'src',
      '/api/catalog/images/yugioh/DEMO1/001.jpg',
    );

    const versions = within(dialog).getAllByRole('listitem');
    expect(versions).toHaveLength(2);
    expect(within(versions[0]).getByText('Commune')).toBeInTheDocument();
    expect(await within(versions[0]).findByText('FR ×2')).toBeInTheDocument();
    expect(within(versions[0]).getByText('EN ×1')).toBeInTheDocument();
    expect(within(versions[1]).getByText('Secret')).toBeInTheDocument();
    expect(within(versions[1]).getByText('FR ×1')).toBeInTheDocument();
    expect(within(versions[1]).queryByText('EN ×1')).not.toBeInTheDocument();
  });

  it('does not render an image outside our API', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      [SET_URL]: reply.json({
        ...DETAIL,
        cards: [card('001', { en: 'Remote' }, undefined, { imageUrl: '//evil.example/1.jpg' })],
      }),
      [HOLDINGS_URL]: reply.json([]),
    });
    const { dialog } = await openTile(/Remote/);

    expect(within(dialog).queryByRole('img')).not.toBeInTheDocument();
  });

  it('shows the image of the selected printing, the card image when it has none', async () => {
    const own = '/api/catalog/images/yugioh/DEMO1/001-SCR.jpg';
    const base = card('001', { en: 'Sentinel', fr: 'Sentinelle' }, [RARITIES.C, RARITIES.SCR]);
    const data = {
      ...DETAIL,
      cards: [{ ...base, printings: base.printings.map((p) => (p.rarity.code === 'SCR' ? { ...p, imageUrl: own } : p)) }],
    };
    mockZoom([], { [SET_URL]: reply.json(data) });
    const { user, dialog } = await openTile(/Sentinelle/);

    const cardImage = '/api/catalog/images/yugioh/DEMO1/001.jpg';
    expect(within(dialog).getByRole('img', { name: 'Sentinelle' })).toHaveAttribute('src', cardImage);
    await user.click(within(dialog).getByRole('button', { name: /Secret/, pressed: false }));
    expect(within(dialog).getByRole('img', { name: 'Sentinelle' })).toHaveAttribute('src', own);
    await user.click(within(dialog).getByRole('button', { name: /Commune/, pressed: false }));
    expect(within(dialog).getByRole('img', { name: 'Sentinelle' })).toHaveAttribute('src', cardImage);
  });

  it('plus and minus adjust the selected language, minus disabled at zero', async () => {
    const api = mockZoom([holding('001', 'C', 1)], { [ADJUST_URL]: reply.json(batch(1), 201) });
    const { user, dialog } = await openTile(/Sentinelle/);

    const language = within(dialog).getByRole('combobox', { name: 'Langue' });
    expect(language).toHaveValue('fr');
    expect(within(dialog).getByRole('button', { name: 'Retirer un exemplaire (Secret)' })).toBeDisabled();
    expect(within(dialog).getByRole('status', { name: 'Quantité en français (Commune)' })).toHaveTextContent('1');
    expect(within(dialog).getByRole('status', { name: 'Quantité en français (Secret)' })).toHaveTextContent('0');

    await user.click(within(dialog).getByRole('button', { name: 'Ajouter un exemplaire (Commune)' }));
    await waitFor(() => expect(api.called(ADJUST_URL)).toHaveLength(1));
    expect(api.called(ADJUST_URL)[0].body).toEqual({
      printingId: printingId('001', 'C'),
      language: 'fr',
      delta: 1,
      clientRequestId: expect.stringMatching(UUID),
    });
    expect(await within(toast()).findByText('1 Commune ajoutée')).toBeInTheDocument();

    await user.selectOptions(language, 'Anglais');
    expect(within(dialog).getByRole('status', { name: 'Quantité en anglais (Commune)' })).toHaveTextContent('0');
    expect(within(dialog).getByRole('button', { name: 'Retirer un exemplaire (Commune)' })).toBeDisabled();
    await user.click(within(dialog).getByRole('button', { name: 'Ajouter un exemplaire (Secret)' }));
    await waitFor(() => expect(api.called(ADJUST_URL)).toHaveLength(2));
    expect(api.called(ADJUST_URL)[1].body).toMatchObject({ printingId: printingId('001', 'SCR'), language: 'en', delta: 1 });
    const ids = api.called(ADJUST_URL).map((call) => (call.body as { clientRequestId: string }).clientRequestId);
    expect(ids[1]).not.toBe(ids[0]);

    await user.selectOptions(language, 'Français');
    await user.click(within(dialog).getByRole('button', { name: 'Retirer un exemplaire (Commune)' }));
    await waitFor(() => expect(api.called(ADJUST_URL)).toHaveLength(3));
    expect(api.called(ADJUST_URL)[2].body).toMatchObject({ language: 'fr', delta: -1 });
    expect(await within(toast()).findByText('1 Commune retirée')).toBeInTheDocument();
  });

  it('language selector defaults to me.cardLanguage', async () => {
    mockZoom([], {}, { ...ME, cardLanguage: 'de' });
    const { dialog } = await openTile(/Mistwarden Sentinel/);

    expect(within(dialog).getByRole('combobox', { name: 'Langue' })).toHaveValue('de');
  });

  it('toast undo calls the undo endpoint', async () => {
    const api = mockZoom([], {
      [ADJUST_URL]: reply.json(batch(1), 201),
      [undoUrl(batchId(1))]: reply.json(batch(2, { kind: 'undo' }), 201),
    });
    const { user, dialog } = await openTile(/Sentinelle/);

    await user.click(within(dialog).getByRole('button', { name: 'Ajouter un exemplaire (Commune)' }));
    await user.click(await within(toast()).findByRole('button', { name: 'Annuler' }));

    await waitFor(() => expect(api.called(undoUrl(batchId(1)))).toHaveLength(1));
    expect(await within(toast()).findByText('Opération annulée.')).toBeInTheDocument();
  });

  it('409 nothing_to_remove shows an error toast and refetches', async () => {
    const api = mockZoom([holding('001', 'C', 1)], { [ADJUST_URL]: reply.problem(409, 'nothing_to_remove') });
    const { user, dialog } = await openTile(/Sentinelle/);
    await waitFor(() => expect(api.called(HOLDINGS_URL)).toHaveLength(1));

    await user.click(within(dialog).getByRole('button', { name: 'Retirer un exemplaire (Commune)' }));

    expect(await within(toast()).findByText("Il n'y a aucun exemplaire à retirer.")).toBeInTheDocument();
    await waitFor(() => expect(api.called(HOLDINGS_URL)).toHaveLength(2));
  });

  it('arrow keys move to previous and next filtered item, wrapping', async () => {
    mockZoom();
    const { user } = await openTile(/Sentinelle/);
    const title = (name: string) => screen.getByRole('heading', { name });

    await user.keyboard('{ArrowRight}');
    expect(title('Mistwarden Archer')).toBeInTheDocument();
    await user.keyboard('{ArrowRight}{ArrowRight}');
    expect(title('Strange Relic')).toBeInTheDocument();
    await user.keyboard('{ArrowRight}');
    expect(title('Sentinelle Gardebrume')).toBeInTheDocument();
    await user.keyboard('{ArrowLeft}');
    expect(title('Strange Relic')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Carte précédente' }));
    expect(title('Drake Embrumé')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Carte suivante' }));
    expect(title('Strange Relic')).toBeInTheDocument();
  });

  it('navigation only walks the filtered items', async () => {
    mockZoom([holding('010', 'GR', 1)]);
    const user = userEvent.setup();
    renderRoute(`/extensions/${DETAIL.id}`);
    await user.click(await screen.findByRole('button', { name: /Possédées/ }));
    await user.click(await screen.findByRole('button', { name: /Drake/ }));

    await user.keyboard('{ArrowRight}');
    expect(screen.getByRole('heading', { name: 'Drake Embrumé' })).toBeInTheDocument();
  });

  it('escape closes and returns focus to the tile', async () => {
    mockZoom();
    const { user, tile } = await openTile(/Sentinelle/);

    await user.keyboard('{Escape}');

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(tile).toHaveFocus();
  });

  it('escape after navigating returns focus to the tile of the displayed item', async () => {
    mockZoom();
    const { user } = await openTile(/Sentinelle/);

    await user.keyboard('{ArrowRight}{Escape}');

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: /Mistwarden Archer/ })).toHaveFocus();
  });

  it('enter on a focused tile opens the zoom', async () => {
    mockZoom();
    const user = userEvent.setup();
    renderRoute(`/extensions/${DETAIL.id}`);
    const tile = await screen.findByRole('button', { name: /Sentinelle/ });
    tile.focus();

    await user.keyboard('{Enter}');

    expect(await screen.findByRole('dialog')).toBeInTheDocument();
  });

  it('english subtitle only when the displayed name differs', async () => {
    mockZoom();
    const { user, dialog } = await openTile(/Sentinelle/);

    expect(within(dialog).getByText('Mistwarden Sentinel')).toBeInTheDocument();
    await user.keyboard('{ArrowRight}');
    expect(screen.getByRole('heading', { name: 'Mistwarden Archer' })).toBeInTheDocument();
    expect(within(screen.getByRole('dialog')).getAllByText('Mistwarden Archer')).toHaveLength(1);
  });

  it('a card without printing has no version row', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      [SET_URL]: reply.json({ ...DETAIL, cards: [card('001', { en: 'Bare' }, [])] }),
      [HOLDINGS_URL]: reply.json([]),
    });
    const { dialog } = await openTile(/Bare/);

    expect(within(dialog).queryAllByRole('listitem')).toHaveLength(0);
  });

  it('each version shows its reference price, a dash without price', async () => {
    mockZoom([], {
      [PRICES_URL]: reply.json({ priceDate: '2026-12-20', prices: { [printingId('001', 'C')]: priceView('2026-12-20', { trend: 1234 }) } }),
    });
    const { dialog } = await openTile(/Sentinelle/);

    const versions = within(dialog).getAllByRole('listitem');
    await waitFor(() => expect(plain(within(versions[0]).getByTestId('version-price').textContent)).toBe('12,34 €'));
    expect(within(versions[1]).getByTestId('version-price')).toHaveTextContent('—');
  });

  it('the price panel follows the selected version, the first one by default', async () => {
    const common = priceView('2026-12-20', { avg30: 150 });
    const secret = priceView('2026-12-20', { avg30: 4200 });
    mockZoom([], {
      [historyUrl(printingId('001', 'C'))]: reply.json({ latest: common, history: [common], mapping: null }),
      [historyUrl(printingId('001', 'SCR'))]: reply.json({ latest: secret, history: [secret], mapping: null }),
    });
    const { user, dialog } = await openTile(/Sentinelle/);

    const panel = within(dialog).getByRole('region', { name: 'Cote' });
    expect(plain((await within(panel).findByTestId('price-hero')).textContent)).toContain('1,50 €');
    const pick = within(dialog).getByRole('button', { name: /Secret/, pressed: false });
    await user.click(pick);

    expect(pick).toHaveAttribute('aria-pressed', 'true');
    expect(within(dialog).getByRole('button', { name: /Commune/, pressed: false })).toBeInTheDocument();
    await waitFor(() => expect(plain(within(panel).getByTestId('price-hero').textContent)).toContain('42,00 €'));

    // Carte suivante : la première version est de nouveau choisie.
    await user.click(within(dialog).getByRole('button', { name: 'Carte suivante' }));
    expect(within(screen.getByRole('dialog')).getByRole('button', { name: /Commune/, pressed: true })).toBeInTheDocument();
  });

  it('changing the language asks the links in that language', async () => {
    const id = printingId('001', 'C');
    const api = mockZoom([], {
      [linksUrl(id)]: reply.json({ cardmarketUrl: 'https://cardmarket.example/a', ebayUrl: 'https://ebay.example/b' }),
    });
    const { user, dialog } = await openTile(/Sentinelle/);
    const requested = () => api.fetchMock.mock.calls.map(([url]) => String(url));

    expect(await within(dialog).findByRole('link', { name: 'Ventes eBay ↗' })).toHaveAttribute('href', 'https://ebay.example/b');
    expect(requested()).toContain(`/api/catalog/printings/${id}/links?language=fr`);
    await user.selectOptions(within(dialog).getByRole('combobox', { name: 'Langue' }), 'Anglais');

    await waitFor(() => expect(requested()).toContain(`/api/catalog/printings/${id}/links?language=en`));
  });

  describe('proposition de nom', () => {
    const CARD_ID = card('001', {}).id;
    const SUBMIT = `POST /api/catalog/cards/${CARD_ID}/name-corrections`;
    const MINE = 'GET /api/me/name-corrections';
    const pending = (language: string, proposedName: string) => ({
      id: `0197c4e0-1111-7000-a000-${language.padStart(12, '0')}`,
      cardId: CARD_ID,
      setId: DETAIL.id,
      setCode: 'DEMO1',
      cardNumber: '001',
      language,
      currentName: null,
      englishName: 'Mistwarden Sentinel',
      proposedName,
      status: 'pending',
      proposedBy: ME.id,
      proposedByName: null,
      proposedAt: '2026-12-20T10:00:00+00:00',
      decidedAt: null,
      acceptedName: null,
    });

    async function openForm(overrides: Record<string, Handler> = {}) {
      const noPrice = reply.json({ latest: null, history: [], mapping: null });
      const api = mockZoom([], {
        [MINE]: reply.json([]),
        [historyUrl(printingId('001', 'C'))]: noPrice,
        ...overrides,
      });
      const opened = await openTile(/Sentinelle/);
      await opened.user.click(within(opened.dialog).getByRole('button', { name: 'Proposer une correction du nom' }));
      return { api, ...opened };
    }

    it('keeps the form collapsed, then prefills the language of the cards and the current name', async () => {
      mockZoom([], { [MINE]: reply.json([]) });
      const { user, dialog } = await openTile(/Sentinelle/);
      expect(within(dialog).queryByRole('textbox', { name: 'Nom proposé' })).not.toBeInTheDocument();

      await user.click(within(dialog).getByRole('button', { name: 'Proposer une correction du nom' }));

      expect(within(dialog).getByRole('combobox', { name: 'Langue du nom' })).toHaveValue('fr');
      expect(within(dialog).getByRole('textbox', { name: 'Nom proposé' })).toHaveValue('Sentinelle Gardebrume');
    });

    it('changing the language re-prefills the name, empty when the card has none', async () => {
      const { user, dialog } = await openForm();
      const select = within(dialog).getByRole('combobox', { name: 'Langue du nom' });

      await user.selectOptions(select, 'Anglais');
      expect(within(dialog).getByRole('textbox', { name: 'Nom proposé' })).toHaveValue('Mistwarden Sentinel');
      await user.selectOptions(select, 'Portugais');
      expect(within(dialog).getByRole('textbox', { name: 'Nom proposé' })).toHaveValue('');
    });

    it('marks Envoyer busy while the proposal is in flight', async () => {
      let release: () => void = () => undefined;
      const gate = new Promise<void>((resolve) => {
        release = resolve;
      });
      const { user, dialog } = await openForm({
        [SUBMIT]: async () => {
          await gate;
          return reply.json({ id: 'x' }, 201);
        },
      });
      const input = within(dialog).getByRole('textbox', { name: 'Nom proposé' });
      await user.clear(input);
      await user.type(input, 'Sentinelle de la Brume');
      const send = within(dialog).getByRole('button', { name: 'Envoyer' });
      await user.click(send);
      await waitFor(() => expect(send).toHaveAttribute('aria-busy', 'true'));
      expect(send).toBeDisabled();
      release();
      expect(await within(dialog).findByText('Merci, ta proposition sera relue')).toBeInTheDocument();
    });

    it('sends the proposal, closes the form, shows the thanks and reloads my proposals', async () => {
      const { api, user, dialog } = await openForm({ [SUBMIT]: reply.json({ id: 'x' }, 201) });
      const input = within(dialog).getByRole('textbox', { name: 'Nom proposé' });
      await user.clear(input);
      await user.type(input, 'Sentinelle de la Brume');
      await user.click(within(dialog).getByRole('button', { name: 'Envoyer' }));

      await waitFor(() => expect(api.called(SUBMIT)).toHaveLength(1));
      expect(api.called(SUBMIT)[0].body).toEqual({ language: 'fr', name: 'Sentinelle de la Brume' });
      const thanks = await within(dialog).findByText('Merci, ta proposition sera relue');
      expect(thanks.closest('[role="status"]')).not.toBeNull();
      expect(within(dialog).queryByRole('textbox', { name: 'Nom proposé' })).not.toBeInTheDocument();
      await waitFor(() => expect(api.called(MINE).length).toBeGreaterThanOrEqual(2));
    });

    it.each([
      [409, 'correction_pending', 'Tu as déjà une proposition en attente pour cette langue'],
      [422, 'same_name', "C'est déjà le nom affiché"],
      [429, 'too_many_requests', 'Trop de tentatives. Réessaie un peu plus tard.'],
    ])('%i %s shows its message and keeps the form open', async (status, code, message) => {
      const { user, dialog } = await openForm({ [SUBMIT]: reply.problem(status, code) });
      await user.type(within(dialog).getByRole('textbox', { name: 'Nom proposé' }), 'x');
      await user.click(within(dialog).getByRole('button', { name: 'Envoyer' }));

      expect(await within(dialog).findByRole('alert')).toHaveTextContent(message);
      expect(within(dialog).getByRole('textbox', { name: 'Nom proposé' })).toBeInTheDocument();
    });

    it('cancelling the form clears a stale error', async () => {
      const { user, dialog } = await openForm({ [SUBMIT]: reply.problem(429, 'too_many_requests') });
      await user.type(within(dialog).getByRole('textbox', { name: 'Nom proposé' }), 'x');
      await user.click(within(dialog).getByRole('button', { name: 'Envoyer' }));
      expect(await within(dialog).findByRole('alert')).toBeInTheDocument();

      await user.click(within(dialog).getByRole('button', { name: 'Annuler' }));
      await user.click(within(dialog).getByRole('button', { name: 'Proposer une correction du nom' }));

      expect(within(dialog).queryByRole('alert')).not.toBeInTheDocument();
    });

    it('shows my pending proposals for this card only, one line per language', async () => {
      mockZoom([], {
        [MINE]: reply.json([
          pending('fr', 'Sentinelle de la Brume'),
          pending('en', 'Mist Sentinel'),
          { ...pending('de', 'Autre carte'), cardId: '0197c4e0-0000-7000-9000-000000000099' },
          { ...pending('it', 'Déjà refusée'), status: 'rejected' },
        ]),
      });
      const { dialog } = await openTile(/Sentinelle/);

      expect(await within(dialog).findByText('Proposition en attente (Français) : Sentinelle de la Brume')).toBeInTheDocument();
      expect(within(dialog).getByText('Proposition en attente (Anglais) : Mist Sentinel')).toBeInTheDocument();
      expect(within(dialog).queryByText(/Autre carte/)).not.toBeInTheDocument();
      expect(within(dialog).queryByText(/Déjà refusée/)).not.toBeInTheDocument();
    });
  });

  it('arrow keys inside the price chart move the crosshair, not the card', async () => {
    const history = [priceView('2026-12-19', { trend: 100 }), priceView('2026-12-20', { trend: 120 })];
    mockZoom([], {
      [historyUrl(printingId('001', 'C'))]: reply.json({ latest: history[1], history, mapping: null }),
    });
    const { user, dialog } = await openTile(/Sentinelle/);

    const chart = await within(dialog).findByRole('group', { name: /Évolution de la cote/ });
    chart.focus();
    await user.keyboard('{ArrowRight}');

    expect(screen.getByRole('heading', { name: 'Sentinelle Gardebrume' })).toBeInTheDocument();
    expect(plain(screen.getByRole('tooltip').textContent)).toBe('1,20 €20/12/2026');
  });

  it('focus goes back to the grid when the opened tile has left the filters', async () => {
    localStorage.setItem('classeur.binder.prefs', JSON.stringify({ status: 'missing' }));
    let adjusted = false;
    mockZoom([], {
      [HOLDINGS_URL]: () => reply.json(adjusted ? [holding('002', 'C', 1)] : []),
      [ADJUST_URL]: () => {
        adjusted = true;
        return reply.json(batch(1), 201);
      },
    });
    const { user, dialog } = await openTile(/Mistwarden Archer/);

    await user.click(within(dialog).getByRole('button', { name: 'Ajouter un exemplaire (Commune)' }));
    await within(toast()).findByText('1 Commune ajoutée');
    await waitFor(() => expect(screen.queryByRole('button', { name: /Mistwarden Archer/ })).not.toBeInTheDocument());
    await user.keyboard('{Escape}');

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(screen.getByRole('list', { name: 'Cartes' })).toHaveFocus();
  });

  it('reads the card from the refreshed data: an image that arrives after a reload shows in the open zoom', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    let reloaded = false;
    mockZoom([], {
      [SET_URL]: () =>
        reply.json(
          reloaded
            ? { ...DETAIL, cards: DETAIL.cards.map((c) => (c.number === '002' ? { ...c, imageUrl: '/api/catalog/images/yugioh/DEMO1/002.jpg' } : c)) }
            : DETAIL,
        ),
    });
    const { dialog } = await openTile(/Mistwarden Archer/);
    expect(within(dialog).queryByRole('img')).not.toBeInTheDocument();

    reloaded = true;
    await act(() => vi.advanceTimersByTimeAsync(5000));

    expect(await within(dialog).findByRole('img', { name: 'Mistwarden Archer' })).toHaveAttribute(
      'src',
      '/api/catalog/images/yugioh/DEMO1/002.jpg',
    );
  });

  it('falls back to the raw family and tag when the game has no translation for them', async () => {
    mockZoom([], {
      [SET_URL]: reply.json({
        ...DETAIL,
        cards: [card('030', { en: 'Odd Card' }, undefined, { attributes: { family: 'relic', tags: ['effect', 'mystery'] } })],
      }),
    });
    const { dialog } = await openTile(/Odd Card/);

    expect(within(dialog).getByText('relic · Effet · mystery')).toBeInTheDocument();
  });
});
