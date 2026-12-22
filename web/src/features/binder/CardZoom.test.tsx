import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply, type Handler } from '../../test-utils';
import type { Holding } from '../../api/types';
import { batch, batchId, BATCHES_URL, HOLDINGS_URL, undoUrl } from './quickEntryTestData';
import { card, DETAIL, holding, printingId } from './testData';

afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
  localStorage.clear();
});

const SET_URL = `GET /api/catalog/sets/${DETAIL.id}`;
const ADJUST_URL = 'POST /api/collection/adjustments';
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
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

async function openTile(name: RegExp) {
  const user = userEvent.setup();
  renderRoute(`/extensions/${DETAIL.id}`);
  const tile = await screen.findByRole('button', { name });
  await user.click(tile);
  const dialog = await screen.findByRole('dialog');
  return { user, dialog, tile };
}

describe("Zoom d'une carte", () => {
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
});
