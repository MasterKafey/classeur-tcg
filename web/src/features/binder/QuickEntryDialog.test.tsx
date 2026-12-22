import { act, fireEvent, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply, type Handler } from '../../test-utils';
import type { SetDetail } from '../../api/types';
import { card, DETAIL, RARITIES } from './testData';
import { batch, BATCHES_URL, ENTRY_URL, HOLDINGS_URL, line, preview, PREVIEW_URL, undoUrl } from './quickEntryTestData';

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
  localStorage.clear();
});

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;

/** Aperçu factice : « 001 » une commune, « 001*2 » deux, « 999 » refusé (numéro inconnu). */
function fakePreview(body: unknown) {
  const text = (body as { text: string }).text;
  const lines = [];
  const rejected = [];
  for (const token of text.split('+').map((t) => t.trim()).filter(Boolean)) {
    const match = /^(\d{3})(?:\*(\d+))?$/.exec(token);
    if (match && match[1] !== '999') {
      lines.push(line(match[1], RARITIES.C, Number(match[2] ?? 1)));
    } else {
      rejected.push({ token, reason: 'unknown_number' as const });
    }
  }
  return reply.json(preview(lines, rejected));
}

function mockQuickEntry(overrides: Record<string, Handler> = {}, set: SetDetail = DETAIL, me = ME) {
  return mockApi({
    'GET /api/me': reply.json(me),
    [`GET /api/catalog/sets/${DETAIL.id}`]: reply.json(set),
    [HOLDINGS_URL]: reply.json([]),
    [BATCHES_URL]: reply.json([]),
    [PREVIEW_URL]: fakePreview,
    [ENTRY_URL]: reply.json(batch(1), 201),
    ...overrides,
  });
}

async function openDialog() {
  const user = userEvent.setup();
  renderRoute(`/extensions/${DETAIL.id}`);
  await user.click(await screen.findByRole('button', { name: 'Ajout rapide' }));
  const dialog = await screen.findByRole('dialog', { name: 'Ajout rapide' });
  const field = within(dialog).getByRole('textbox', { name: 'Cartes à ajouter' });
  return { user, dialog, field };
}

const addButton = (dialog: HTMLElement) => within(dialog).getByRole('button', { name: 'Ajouter' });
const toast = () => screen.getByRole('status', { name: 'Notifications' });

describe('Ajout rapide', () => {
  it('preview is requested 300 ms after the last keystroke', async () => {
    const api = mockQuickEntry();
    const { dialog, field } = await openDialog();
    vi.useFakeTimers();

    fireEvent.change(field, { target: { value: '0' } });
    await act(() => vi.advanceTimersByTimeAsync(200));
    fireEvent.change(field, { target: { value: '001*2' } });
    await act(() => vi.advanceTimersByTimeAsync(299));
    expect(api.called(PREVIEW_URL)).toHaveLength(0);

    await act(() => vi.advanceTimersByTimeAsync(1));
    expect(api.called(PREVIEW_URL)).toEqual([{ key: PREVIEW_URL, body: { text: '001*2' } }]);
    await act(() => vi.advanceTimersByTimeAsync(0));
    expect(within(dialog).getByText('001 Commune +2')).toHaveAttribute('title', 'Sentinelle Gardebrume');
    expect(within(dialog).getByText('2 exemplaires à ajouter')).toBeInTheDocument();
    expect(addButton(dialog)).toBeEnabled();
  });

  it('Add and ctrl+enter are disabled while the preview is stale or loading', async () => {
    let release: () => void = () => {};
    const api = mockQuickEntry({
      [PREVIEW_URL]: (body) =>
        (body as { text: string }).text === '001'
          ? fakePreview(body)
          : new Promise((resolve) => {
              release = () => resolve(fakePreview(body));
            }),
    });
    const { dialog, field } = await openDialog();
    vi.useFakeTimers();

    fireEvent.change(field, { target: { value: '001' } });
    await act(() => vi.advanceTimersByTimeAsync(300));
    await act(() => vi.advanceTimersByTimeAsync(0));
    expect(within(dialog).getByText('1 exemplaire à ajouter')).toBeInTheDocument();
    expect(addButton(dialog)).toBeEnabled();

    // Texte modifié : l'ancien aperçu reste affiché mais ne correspond plus au texte.
    fireEvent.change(field, { target: { value: '001*2' } });
    expect(within(dialog).getByText('1 exemplaire à ajouter')).toBeInTheDocument();
    expect(addButton(dialog)).toBeDisabled();
    fireEvent.keyDown(field, { key: 'Enter', ctrlKey: true });

    // Aperçu demandé mais pas encore reçu.
    await act(() => vi.advanceTimersByTimeAsync(300));
    expect(api.called(PREVIEW_URL)).toHaveLength(2);
    expect(addButton(dialog)).toBeDisabled();
    fireEvent.keyDown(field, { key: 'Enter', ctrlKey: true });
    expect(api.called(ENTRY_URL)).toHaveLength(0);

    release();
    await act(() => vi.advanceTimersByTimeAsync(0));
    expect(within(dialog).getByText('2 exemplaires à ajouter')).toBeInTheDocument();
    expect(addButton(dialog)).toBeEnabled();
  });

  it('rejected tokens are shown with translated reason and disable Add', async () => {
    mockQuickEntry({
      [PREVIEW_URL]: reply.json(
        preview([line('001', RARITIES.C)], [
          { token: '999', reason: 'unknown_number' },
          { token: '001 zz', reason: 'unknown_rarity' },
        ]),
      ),
    });
    const { user, dialog, field } = await openDialog();

    expect(addButton(dialog)).toBeDisabled();
    await user.type(field, '001+999+001 zz');

    expect(await within(dialog).findByText('? 999')).toBeInTheDocument();
    expect(within(dialog).getByText('Numéro inconnu dans cette extension')).toBeInTheDocument();
    expect(within(dialog).getByText('? 001 zz')).toBeInTheDocument();
    expect(within(dialog).getByText('Rareté inconnue')).toBeInTheDocument();
    expect(within(dialog).getByText("Corrige les éléments marqués « ? » avant d'ajouter.")).toBeInTheDocument();
    expect(addButton(dialog)).toBeDisabled();
  });

  it('ctrl+enter adds, clears the field and keeps focus', async () => {
    const api = mockQuickEntry();
    const { user, dialog, field } = await openDialog();

    await user.type(field, '001*2');
    await within(dialog).findByText('2 exemplaires à ajouter');
    await user.keyboard('{Control>}{Enter}{/Control}');

    await waitFor(() => expect(api.called(ENTRY_URL)).toHaveLength(1));
    const sent = api.called(ENTRY_URL)[0].body as Record<string, string>;
    expect(sent).toEqual({ setId: DETAIL.id, language: 'fr', text: '001*2', clientRequestId: expect.stringMatching(UUID) });
    expect(await within(toast()).findByText('2 exemplaires ajoutés')).toBeInTheDocument();
    expect(field).toHaveValue('');
    expect(field).toHaveFocus();

    // ⌘+Entrée aussi ; une nouvelle action a un nouvel identifiant de requête.
    await user.type(field, '001');
    await within(dialog).findByText('1 exemplaire à ajouter');
    await user.keyboard('{Meta>}{Enter}{/Meta}');
    await waitFor(() => expect(api.called(ENTRY_URL)).toHaveLength(2));
    const second = api.called(ENTRY_URL)[1].body as Record<string, string>;
    expect(second.text).toBe('001');
    expect(second.clientRequestId).not.toBe(sent.clientRequestId);
  });

  it('a retried add keeps the same clientRequestId', async () => {
    let attempts = 0;
    const api = mockQuickEntry({
      [ENTRY_URL]: () => {
        attempts += 1;
        if (attempts === 1) {
          throw new TypeError('Failed to fetch');
        }
        return reply.json(batch(1), attempts === 2 ? 201 : 200);
      },
    });
    const { user, dialog, field } = await openDialog();

    await user.type(field, '001');
    await within(dialog).findByText('1 exemplaire à ajouter');
    await user.click(addButton(dialog));
    expect(await within(dialog).findByText(/Impossible de joindre le serveur/)).toBeInTheDocument();
    expect(field).toHaveValue('001');

    await user.click(addButton(dialog));
    await waitFor(() => expect(api.called(ENTRY_URL)).toHaveLength(2));
    const [first, retry] = api.called(ENTRY_URL).map((c) => (c.body as { clientRequestId: string }).clientRequestId);
    expect(retry).toBe(first);
    expect(await within(toast()).findByText('2 exemplaires ajoutés')).toBeInTheDocument();
  });

  it('toast undo calls undo endpoint and refreshes holdings', async () => {
    const api = mockQuickEntry({ [undoUrl(batch(1).id)]: reply.json(batch(2, { kind: 'undo', totalApplied: -2 }), 201) });
    const { user, dialog, field } = await openDialog();

    await user.type(field, '001*2');
    await within(dialog).findByText('2 exemplaires à ajouter');
    await user.click(addButton(dialog));
    await within(toast()).findByText('2 exemplaires ajoutés');
    await waitFor(() => expect(api.called(HOLDINGS_URL)).toHaveLength(2));

    await user.click(within(toast()).getByRole('button', { name: 'Annuler' }));

    await waitFor(() => expect(api.called(undoUrl(batch(1).id))).toHaveLength(1));
    expect(await within(toast()).findByText('Opération annulée.')).toBeInTheDocument();
    await waitFor(() => expect(api.called(HOLDINGS_URL)).toHaveLength(3));
  });

  it('language defaults to me.cardLanguage', async () => {
    const api = mockQuickEntry({}, DETAIL, { ...ME, cardLanguage: 'en' });
    const { user, dialog, field } = await openDialog();

    const language = within(dialog).getByRole('combobox', { name: 'Langue des exemplaires' });
    expect(language).toHaveValue('en');

    await user.selectOptions(language, 'Allemand');
    await user.type(field, '001');
    await within(dialog).findByText('1 exemplaire à ajouter');
    await user.click(addButton(dialog));
    await waitFor(() => expect(api.called(ENTRY_URL)).toHaveLength(1));
    expect(api.called(ENTRY_URL)[0].body).toMatchObject({ language: 'de' });
  });

  it('button disabled with Extension en préparation when set not ready', async () => {
    mockQuickEntry({}, { ...DETAIL, status: 'syncing', cards: [] });
    renderRoute(`/extensions/${DETAIL.id}`);

    const button = await screen.findByRole('button', { name: 'Ajout rapide' });
    expect(button).toBeDisabled();
    expect(button).toHaveAccessibleDescription('Extension en préparation');
    expect(screen.getByText('Extension en préparation')).toBeInTheDocument();
  });

  it('422 quick_entry_invalid from server shows rejected tokens', async () => {
    mockQuickEntry({
      [ENTRY_URL]: reply.problem(422, 'quick_entry_invalid', [], {
        rejected: [{ token: '001', reason: 'rarity_not_in_card' }],
      }),
    });
    const { user, dialog, field } = await openDialog();

    await user.type(field, '001');
    await within(dialog).findByText('1 exemplaire à ajouter');
    await user.click(addButton(dialog));

    expect(await within(dialog).findByText('? 001')).toBeInTheDocument();
    expect(within(dialog).getByText("Cette carte n'existe pas dans cette rareté")).toBeInTheDocument();
    expect(within(dialog).getByText("Corrige les éléments marqués « ? » avant d'ajouter.")).toBeInTheDocument();
    expect(addButton(dialog)).toBeDisabled();
    expect(field).toHaveValue('001');
  });

  it('syntax reminder uses the first card and the rarity quick hints, never raw codes', async () => {
    const noHint = { code: 'XR', label: 'Extra Rare', shortLabel: 'Extra', prestige: false, quickHint: null };
    mockQuickEntry({}, { ...DETAIL, cards: [...DETAIL.cards, card('020', { en: 'Odd' }, [noHint])] });
    const { dialog } = await openDialog();

    const syntax = within(dialog).getByRole('list', { name: 'Syntaxe' });
    const examples = within(syntax).getAllByRole('listitem').map((item) => item.textContent);
    expect(examples).toEqual([
      '001 1 Commune',
      '001*3 3 exemplaires',
      '+1sr même carte',
      'c Commune',
      'sr Secret Rare',
      'ghost Ghost Rare',
    ]);
  });

  it('syntax reminder takes another rarity of the first card for the same-card example, else another one of the set', async () => {
    mockQuickEntry({}, { ...DETAIL, cards: [card('001', { en: 'Only' }, [RARITIES.C]), card('002', { en: 'Rare one' }, [RARITIES.SR])] });
    const { dialog } = await openDialog();

    const examples = within(within(dialog).getByRole('list', { name: 'Syntaxe' })).getAllByRole('listitem').map((item) => item.textContent);
    expect(examples).toContain('+1super même carte');
  });

  it('syntax reminder of a game without rarity hints still shows the copies and finish examples', async () => {
    const plain = { code: 'COMMON', label: 'Commune', shortLabel: 'Commune', prestige: false, quickHint: null };
    mockQuickEntry({}, { ...DETAIL, game: 'magic', cards: [card('045', { en: 'Odd' }, [plain])] });
    const { dialog } = await openDialog();

    const syntax = within(dialog).getByRole('list', { name: 'Syntaxe' });
    const examples = within(syntax).getAllByRole('listitem').map((item) => item.textContent);
    expect(examples).toEqual([
      '045 1 Commune',
      '045*3 3 exemplaires',
      '045 f en foil (f), gravée (e)',
    ]);
  });

  it('Escape closes the dialog and gives focus back to the button', async () => {
    mockQuickEntry();
    const { user, field } = await openDialog();

    expect(field).toHaveFocus();
    await user.keyboard('{Escape}');
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Ajout rapide' })).toHaveFocus();
  });
});
