import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply, type Handler } from '../../test-utils';
import { DETAIL } from './testData';
import { batch, BATCHES_URL, HOLDINGS_URL, undoUrl } from './quickEntryTestData';

afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
  localStorage.clear();
});

const BATCHES = [
  batch(1, { totalApplied: 3 }),
  batch(2, { undoneAt: '2026-12-20T10:05:00+00:00' }),
  batch(3, { kind: 'undo', totalApplied: -2 }),
  batch(4, { kind: 'adjustment', set: null, totalApplied: 1 }),
  batch(5),
  batch(6),
  batch(7),
  batch(8),
];

function mockHistory(overrides: Record<string, Handler> = {}) {
  return mockApi({
    'GET /api/me': reply.json(ME),
    [`GET /api/catalog/sets/${DETAIL.id}`]: reply.json(DETAIL),
    [HOLDINGS_URL]: reply.json([]),
    [BATCHES_URL]: reply.json(BATCHES),
    ...overrides,
  });
}

async function openHistory() {
  const user = userEvent.setup();
  renderRoute(`/extensions/${DETAIL.id}`);
  await user.click(await screen.findByRole('button', { name: 'Ajout rapide' }));
  const history = await screen.findByRole('list', { name: 'Historique' });
  await within(history).findAllByRole('listitem');
  return { user, history };
}

describe('Historique des lots', () => {
  it('history lists 8 latest batches and hides Undo on undone or undo batches', async () => {
    const api = mockHistory();
    const { history } = await openHistory();

    const requested = api.fetchMock.mock.calls.map(([url]) => String(url)).filter((url) => url.startsWith('/api/collection/batches'));
    expect(requested).toEqual(['/api/collection/batches?limit=8']);

    const rows = within(history).getAllByRole('listitem');
    expect(rows).toHaveLength(8);
    expect(within(rows[0]).getByText('+3')).toBeInTheDocument();
    expect(within(rows[0]).getByText('Ajout rapide · DEMO1')).toBeInTheDocument();
    expect(within(rows[0]).getByText('001 Commune +2')).toBeInTheDocument();
    expect(within(rows[0]).getByRole('button', { name: 'Annuler' })).toBeInTheDocument();

    expect(within(rows[1]).getByText('Annulé')).toBeInTheDocument();
    expect(within(rows[1]).queryByRole('button')).not.toBeInTheDocument();
    expect(within(rows[2]).getByText('−2')).toBeInTheDocument();
    expect(within(rows[2]).getByText('Annulation · DEMO1')).toBeInTheDocument();
    expect(within(rows[2]).queryByRole('button')).not.toBeInTheDocument();
    expect(within(rows[3]).getByText('Ajustement')).toBeInTheDocument();
    expect(within(history).getAllByRole('button', { name: 'Annuler' })).toHaveLength(6);
  });

  it('undo from history refreshes batches and holdings', async () => {
    const api = mockHistory({ [undoUrl(batch(1).id)]: reply.json(batch(9, { kind: 'undo', totalApplied: -3 }), 201) });
    const { user, history } = await openHistory();
    const holdingsBefore = api.called(HOLDINGS_URL).length;

    await user.click(within(within(history).getAllByRole('listitem')[0]).getByRole('button', { name: 'Annuler' }));

    await waitFor(() => expect(api.called(undoUrl(batch(1).id))).toHaveLength(1));
    expect(await within(screen.getByRole('status', { name: 'Notifications' })).findByText('Opération annulée.')).toBeInTheDocument();
    await waitFor(() => expect(api.called(BATCHES_URL)).toHaveLength(2));
    await waitFor(() => expect(api.called(HOLDINGS_URL).length).toBeGreaterThan(holdingsBefore));
  });

  it('undo of an already undone batch shows the translated error', async () => {
    mockHistory({ [undoUrl(batch(1).id)]: reply.problem(409, 'batch_already_undone') });
    const { user, history } = await openHistory();

    await user.click(within(within(history).getAllByRole('listitem')[0]).getByRole('button', { name: 'Annuler' }));

    expect(
      await within(screen.getByRole('status', { name: 'Notifications' })).findByText('Cette opération a déjà été annulée.'),
    ).toBeInTheDocument();
  });

  it('an import batch shows its label and no Undo button', async () => {
    mockHistory({ [BATCHES_URL]: reply.json([batch(1, { kind: 'import', set: null, totalApplied: 5 }), batch(2)]) });
    const { history } = await openHistory();

    const rows = within(history).getAllByRole('listitem');
    expect(within(rows[0]).getByText("Reprise de l'ancien site")).toBeInTheDocument();
    expect(within(rows[0]).getByText('+5')).toBeInTheDocument();
    expect(within(rows[0]).queryByRole('button')).not.toBeInTheDocument();
    expect(within(rows[1]).getByRole('button', { name: 'Annuler' })).toBeInTheDocument();
  });

  it('shows the finish of a movement next to its rarity, and nothing for a normal one', async () => {
    const foil = { ...batch(1).movements[0], finish: 'foil' as const, rarityCode: 'R', rarityShortLabel: 'Rare', appliedDelta: 1 };
    mockHistory({ [BATCHES_URL]: reply.json([batch(1, { movements: [batch(1).movements[0], foil] })]) });
    const { history } = await openHistory();

    const row = within(history).getAllByRole('listitem')[0];
    expect(within(row).getByText('001 Commune +2')).toBeInTheDocument();
    expect(within(row).getByText(/^001 Rare \+1/)).toBeInTheDocument();
    // Only the foil movement carries a finish label.
    expect(within(row).getAllByTitle('Foil')).toHaveLength(1);
    expect(within(row).getByTitle('Foil')).toHaveTextContent('F');
    expect(within(row).getByTitle('Foil').tagName).toBe('ABBR');
  });

  it('shows an empty history', async () => {
    mockHistory({ [BATCHES_URL]: reply.json([]) });
    const user = userEvent.setup();
    renderRoute(`/extensions/${DETAIL.id}`);
    await user.click(await screen.findByRole('button', { name: 'Ajout rapide' }));

    expect(await screen.findByText("Rien pour l'instant.")).toBeInTheDocument();
  });
});
