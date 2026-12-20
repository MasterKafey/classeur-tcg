import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../../test-utils';
import type { FollowedSet, SetDetail, SetSummary } from '../../api/types';

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

const GAMES = [{ code: 'yugioh', name: 'Yu-Gi-Oh!' }];

function summary(code: string, status: SetSummary['status'], overrides: Partial<SetSummary> = {}): SetSummary {
  return {
    id: `0197c4e0-0000-7000-8000-${code.padStart(12, '0')}`,
    game: 'yugioh',
    code,
    name: `Extension ${code}`,
    releaseDate: '2026-01-16',
    declaredCardCount: 12,
    status,
    ...overrides,
  };
}

function followed(set: SetSummary): FollowedSet {
  return { ...set, followedAt: '2026-12-19T10:00:00+00:00' };
}

const DEMO1 = summary('DEMO1', 'listed', { name: 'Brumes du Marais' });

describe('Mes extensions', () => {
  it('shows followed sets with status labels', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/catalog/games': reply.json(GAMES),
      'GET /api/catalog/games/yugioh/sets': reply.json([]),
      'GET /api/collection/followed-sets': reply.json([
        followed(summary('AAA1', 'listed')),
        followed(summary('AAA3', 'ready')),
        followed(summary('AAA4', 'failed')),
      ]),
    });
    renderRoute('/extensions');

    const list = await screen.findByRole('list', { name: 'Extensions suivies' });
    const rows = within(list).getAllByRole('listitem');
    expect(rows).toHaveLength(3);
    expect(within(rows[0]).getByText('Non chargée')).toBeInTheDocument();
    expect(within(rows[1]).getByText('Prête')).toBeInTheDocument();
    expect(within(rows[2]).getByText('Erreur, nouvel essai prévu')).toBeInTheDocument();
    expect(within(rows[1]).getByRole('link', { name: /AAA3/ })).toHaveAttribute('href', `/extensions/${summary('AAA3', 'ready').id}`);
    expect(screen.getByRole('link', { name: 'Mes extensions' })).toHaveAttribute('href', '/extensions');
  });

  it('search shows results and follow button toggles to unfollow', async () => {
    let follows: FollowedSet[] = [];
    const api = mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/catalog/games': reply.json(GAMES),
      'GET /api/catalog/games/yugioh/sets': reply.json([DEMO1]),
      'GET /api/collection/followed-sets': () => reply.json(follows),
      'POST /api/collection/followed-sets': () => {
        follows = [followed({ ...DEMO1, status: 'ready' })];
        return reply.empty();
      },
      [`DELETE /api/collection/followed-sets/${DEMO1.id}`]: () => {
        follows = [];
        return reply.empty();
      },
    });
    renderRoute('/extensions');
    const user = userEvent.setup();

    expect(await screen.findByRole('tab', { name: 'Yu-Gi-Oh!' })).toHaveAttribute('aria-selected', 'true');
    await user.type(screen.getByLabelText('Rechercher une extension (code ou nom)'), 'DEMO1');

    await waitFor(() =>
      expect(api.fetchMock.mock.calls.map((c) => String(c[0]))).toContain('/api/catalog/games/yugioh/sets?q=DEMO1'),
    );
    const results = await screen.findByRole('list', { name: 'Résultats de la recherche' });
    const row = within(results).getByText('Brumes du Marais').closest('li') as HTMLElement;
    expect(within(row).getByText('DEMO1')).toBeInTheDocument();
    expect(within(row).getByText('Non chargée')).toBeInTheDocument();

    await user.click(within(row).getByRole('button', { name: 'Suivre' }));
    expect(api.called('POST /api/collection/followed-sets')[0].body).toEqual({ setId: DEMO1.id });
    expect(await within(row).findByRole('button', { name: 'Ne plus suivre' })).toBeInTheDocument();
    expect(within(row).getByText('Prête')).toBeInTheDocument();

    await user.click(within(row).getByRole('button', { name: 'Ne plus suivre' }));
    expect(await within(row).findByRole('button', { name: 'Suivre' })).toBeInTheDocument();
    expect(api.called(`DELETE /api/collection/followed-sets/${DEMO1.id}`)).toHaveLength(1);
  });

  it('polls every 5s while a followed set is queued or syncing and stops when ready', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const statuses: SetSummary['status'][] = ['queued', 'syncing', 'ready'];
    let served = 0;
    const api = mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/catalog/games': reply.json(GAMES),
      'GET /api/catalog/games/yugioh/sets': reply.json([]),
      'GET /api/collection/followed-sets': () => {
        const status = statuses[Math.min(served, statuses.length - 1)];
        served += 1;
        return reply.json([followed({ ...DEMO1, status })]);
      },
    });
    renderRoute('/extensions');
    const polls = () => api.called('GET /api/collection/followed-sets').length;

    expect(await screen.findByText('En préparation')).toBeInTheDocument();
    expect(polls()).toBe(1);

    await act(() => vi.advanceTimersByTimeAsync(5000));
    expect(await screen.findByText('Synchronisation…')).toBeInTheDocument();
    expect(polls()).toBe(2);

    await act(() => vi.advanceTimersByTimeAsync(5000));
    expect(await screen.findByText('Prête')).toBeInTheDocument();
    expect(polls()).toBe(3);

    await act(() => vi.advanceTimersByTimeAsync(15000));
    expect(polls()).toBe(3);
  });

  it('follow limit error shows translated message', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/catalog/games': reply.json(GAMES),
      'GET /api/catalog/games/yugioh/sets': reply.json([DEMO1]),
      'GET /api/collection/followed-sets': reply.json([]),
      'POST /api/collection/followed-sets': reply.problem(409, 'follow_limit_reached'),
    });
    renderRoute('/extensions');
    const user = userEvent.setup();

    const results = await screen.findByRole('list', { name: 'Résultats de la recherche' });
    await user.click(within(results).getByRole('button', { name: 'Suivre' }));

    expect(await screen.findByRole('alert')).toHaveTextContent('Tu suis déjà le nombre maximal d\'extensions (300).');
    expect(within(results).getByRole('button', { name: 'Suivre' })).toBeInTheDocument();
  });
});

describe("Page d'une extension", () => {
  const card = (number: string, names: Record<string, string>, overrides: Partial<SetDetail['cards'][number]> = {}) => ({
    id: `0197c4e0-0000-7000-9000-${number.padStart(12, '0')}`,
    number,
    names,
    attributes: { family: 'monster', tags: ['effect'] },
    imageUrl: `/api/catalog/images/yugioh/DEMO1/${number}.jpg`,
    printings: [
      {
        id: `0197c4e0-0000-7000-a000-${number.padStart(12, '0')}`,
        rarity: { code: 'C', label: 'Commune', shortLabel: 'Commune', prestige: false, quickHint: 'c' },
        finish: 'normal',
      },
    ],
    ...overrides,
  });

  const DETAIL: SetDetail = {
    ...summary('DEMO1', 'ready', { name: 'Brumes du Marais' }),
    cards: [
      card('001', { en: 'Mistwarden Sentinel', fr: 'Sentinelle Gardebrume' }),
      card('002', { en: 'Mistwarden Archer' }, { imageUrl: null }),
      card('010', { en: 'Fogbound Drake', fr: 'Drake Embrumé' }, {
        attributes: { family: 'spell', tags: ['quick-play'] },
        printings: [
          {
            id: '0197c4e0-0000-7000-a000-000000000099',
            rarity: { code: 'GR', label: 'Ghost Rare', shortLabel: 'Ghost', prestige: true, quickHint: 'ghost' },
            finish: 'normal',
          },
        ],
      }),
      card('A01', { en: 'Strange Relic' }, { attributes: { family: 'relic', tags: ['ancient'] } }),
    ],
  };

  it('set page shows cards in natural order with name in user card language falling back to english and placeholder when no image', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      [`GET /api/catalog/sets/${DETAIL.id}`]: reply.json(DETAIL),
    });
    renderRoute(`/extensions/${DETAIL.id}`);

    expect(await screen.findByRole('heading', { level: 1, name: /Brumes du Marais/ })).toBeInTheDocument();
    expect(screen.getByText('Prête')).toBeInTheDocument();
    expect(screen.getByText('4 cartes')).toBeInTheDocument();

    const grid = screen.getByRole('list', { name: 'Cartes' });
    const tiles = within(grid).getAllByRole('listitem');
    expect(tiles.map((tile) => within(tile).getByTestId('card-number').textContent)).toEqual(['001', '002', '010', 'A01']);

    // Nom dans la langue des cartes (fr), sinon en anglais
    expect(within(tiles[0]).getByText('Sentinelle Gardebrume')).toBeInTheDocument();
    expect(within(tiles[1]).getByText('Mistwarden Archer')).toBeInTheDocument();

    // Image servie par notre API, emplacement vide sinon
    expect(within(tiles[0]).getByRole('img', { name: 'Sentinelle Gardebrume' })).toHaveAttribute(
      'src',
      '/api/catalog/images/yugioh/DEMO1/001.jpg',
    );
    expect(within(tiles[1]).queryByRole('img')).not.toBeInTheDocument();
    expect(within(tiles[1]).getByTestId('card-placeholder')).toBeInTheDocument();

    // Famille et tags traduits, repli sur la valeur brute
    expect(within(tiles[0]).getByText('Monstre · Effet')).toBeInTheDocument();
    expect(within(tiles[2]).getByText('Magie · Jeu-rapide')).toBeInTheDocument();
    expect(within(tiles[3]).getByText('relic · ancient')).toBeInTheDocument();

    // Raretés : libellé court, prestige distinct
    expect(within(tiles[0]).getByText('Commune')).not.toHaveClass('rarity--prestige');
    expect(within(tiles[2]).getByText('Ghost')).toHaveClass('rarity--prestige');
  });

  it('set page shows the placeholder for an image url outside our API', async () => {
    const external: SetDetail = {
      ...DETAIL,
      cards: [
        card('001', { en: 'Remote' }, { imageUrl: 'https://images.ygoprodeck.com/images/cards/1.jpg' }),
        card('002', { en: 'Protocol relative' }, { imageUrl: '//evil.example/2.jpg' }),
      ],
    };
    mockApi({
      'GET /api/me': reply.json(ME),
      [`GET /api/catalog/sets/${DETAIL.id}`]: reply.json(external),
    });
    renderRoute(`/extensions/${DETAIL.id}`);

    const grid = await screen.findByRole('list', { name: 'Cartes' });
    expect(within(grid).queryByRole('img')).not.toBeInTheDocument();
    expect(within(grid).getAllByTestId('card-placeholder')).toHaveLength(2);
  });

  it('card count uses the singular for one card', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      [`GET /api/catalog/sets/${DETAIL.id}`]: reply.json({ ...DETAIL, cards: [DETAIL.cards[0]] }),
    });
    renderRoute(`/extensions/${DETAIL.id}`);

    expect(await screen.findByText('1 carte')).toBeInTheDocument();
  });

  it('set page polls every 5s while the set is queued or syncing and stops once ready with every image', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const steps: SetDetail[] = [
      { ...DETAIL, status: 'queued', cards: [] },
      { ...DETAIL, status: 'syncing', cards: [] },
      { ...DETAIL, cards: [DETAIL.cards[0]] },
    ];
    let served = 0;
    const api = mockApi({
      'GET /api/me': reply.json(ME),
      [`GET /api/catalog/sets/${DETAIL.id}`]: () => {
        const step = steps[Math.min(served, steps.length - 1)];
        served += 1;
        return reply.json(step);
      },
    });
    renderRoute(`/extensions/${DETAIL.id}`);
    const polls = () => api.called(`GET /api/catalog/sets/${DETAIL.id}`).length;

    expect(await screen.findByText('En préparation')).toBeInTheDocument();
    expect(polls()).toBe(1);

    await act(() => vi.advanceTimersByTimeAsync(5000));
    expect(await screen.findByText('Synchronisation…')).toBeInTheDocument();
    expect(polls()).toBe(2);

    await act(() => vi.advanceTimersByTimeAsync(5000));
    expect(await screen.findByText('Prête')).toBeInTheDocument();
    expect(polls()).toBe(3);

    await act(() => vi.advanceTimersByTimeAsync(15000));
    expect(polls()).toBe(3);
  });

  it('set page keeps polling a ready set with missing images for two minutes at most', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const api = mockApi({
      'GET /api/me': reply.json(ME),
      [`GET /api/catalog/sets/${DETAIL.id}`]: reply.json(DETAIL),
    });
    renderRoute(`/extensions/${DETAIL.id}`);
    const polls = () => api.called(`GET /api/catalog/sets/${DETAIL.id}`).length;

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

  it('set page does not poll a ready set whose images are all there', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const api = mockApi({
      'GET /api/me': reply.json(ME),
      [`GET /api/catalog/sets/${DETAIL.id}`]: reply.json({ ...DETAIL, cards: [DETAIL.cards[0]] }),
    });
    renderRoute(`/extensions/${DETAIL.id}`);

    expect(await screen.findByText('Prête')).toBeInTheDocument();
    await act(() => vi.advanceTimersByTimeAsync(15000));
    expect(api.called(`GET /api/catalog/sets/${DETAIL.id}`)).toHaveLength(1);
  });
});
