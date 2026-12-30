import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../../test-utils';
import type { FollowedSet, SetSummary } from '../../api/types';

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
    regionalCodes: {},
    region: null,
    ...overrides,
  };
}

function followed(set: SetSummary): FollowedSet {
  return { ...set, followedAt: '2026-12-19T10:00:00+00:00', cover: [] };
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
    expect(list).toHaveClass('set-tiles');
    rows.forEach((row) => expect(row).toHaveClass('set-tile'));
    expect(within(rows[0]).getByText('Non chargée')).toBeInTheDocument();
    expect(within(rows[1]).getByText('Prête')).toBeInTheDocument();
    expect(within(rows[2]).getByText('Erreur, nouvel essai prévu')).toBeInTheDocument();
    expect(within(rows[1]).getByRole('link', { name: /AAA3/ })).toHaveAttribute('href', `/extensions/${summary('AAA3', 'ready').id}`);
    expect(screen.getByRole('link', { name: 'Extensions' })).toHaveAttribute('href', '/extensions');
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

  it('finds a set by the code of its French cards and shows it next to the code', async () => {
    const lob = summary('LOB', 'listed', { name: 'Legend of Blue Eyes White Dragon', regionalCodes: { fr: 'LDD', pt: 'LDB' } });
    const api = mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/catalog/games': reply.json(GAMES),
      'GET /api/catalog/games/yugioh/sets': reply.json([lob]),
      'GET /api/collection/followed-sets': reply.json([]),
    });
    renderRoute('/extensions');
    const user = userEvent.setup();

    await screen.findByRole('tab', { name: 'Yu-Gi-Oh!' });
    await user.type(screen.getByLabelText('Rechercher une extension (code ou nom)'), 'LDD');

    await waitFor(() => expect(api.fetchMock.mock.calls.map((c) => String(c[0]))).toContain('/api/catalog/games/yugioh/sets?q=LDD'));
    const results = await screen.findByRole('list', { name: 'Résultats de la recherche' });
    const row = within(results).getByText('Legend of Blue Eyes White Dragon').closest('li') as HTMLElement;
    expect(row.querySelector('.set-row__code')).toHaveTextContent('LOB · LDD');
  });

  it('marks the Suivre button busy while the follow mutation runs', async () => {
    let release: () => void = () => undefined;
    const gate = new Promise<void>((resolve) => {
      release = resolve;
    });
    mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/catalog/games': reply.json(GAMES),
      'GET /api/catalog/games/yugioh/sets': reply.json([DEMO1]),
      'GET /api/collection/followed-sets': reply.json([]),
      'POST /api/collection/followed-sets': async () => {
        await gate;
        return reply.empty();
      },
    });
    renderRoute('/extensions');
    const user = userEvent.setup();
    const results = await screen.findByRole('list', { name: 'Résultats de la recherche' });
    const button = within(results).getByRole('button', { name: 'Suivre' });
    await user.click(button);
    await waitFor(() => expect(button).toHaveAttribute('aria-busy', 'true'));
    expect(button).toBeDisabled();
    release();
    await waitFor(() => expect(button).not.toHaveAttribute('aria-busy'));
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
  it('cannot unfollow before the progress is loaded, so the warning is never skipped', async () => {
    let release: () => void = () => {};
    const gate = new Promise<void>((resolve) => {
      release = resolve;
    });
    mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/catalog/games': reply.json(GAMES),
      'GET /api/catalog/games/yugioh/sets': reply.json([]),
      'GET /api/collection/followed-sets': reply.json([followed({ ...DEMO1, status: 'ready' })]),
      'GET /api/collection/progress': async () => {
        await gate;
        return reply.json([{ setId: DEMO1.id, cardCount: 12, ownedCards: 2, copies: 3, duplicates: 1 }]);
      },
    });
    renderRoute('/extensions');

    const unfollow = await screen.findByRole('button', { name: 'Ne plus suivre' });
    expect(unfollow).toBeDisabled();

    release();
    await waitFor(() => expect(unfollow).toBeEnabled());
  });

  it('unfollow with holdings asks for confirmation with the fixed text', async () => {
    const DEMO2 = summary('DEMO2', 'ready', { name: 'Cendres du Volcan' });
    let follows: FollowedSet[] = [followed({ ...DEMO1, status: 'ready' }), followed(DEMO2)];
    const api = mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/catalog/games': reply.json(GAMES),
      'GET /api/catalog/games/yugioh/sets': reply.json([]),
      'GET /api/collection/followed-sets': () => reply.json(follows),
      'GET /api/collection/progress': reply.json([
        { setId: DEMO1.id, cardCount: 12, ownedCards: 2, copies: 3, duplicates: 1 },
        { setId: DEMO2.id, cardCount: 12, ownedCards: 0, copies: 0, duplicates: 0 },
      ]),
      [`DELETE /api/collection/followed-sets/${DEMO1.id}`]: () => {
        follows = follows.filter((set) => set.id !== DEMO1.id);
        return reply.empty();
      },
      [`DELETE /api/collection/followed-sets/${DEMO2.id}`]: () => {
        follows = follows.filter((set) => set.id !== DEMO2.id);
        return reply.empty();
      },
    });
    renderRoute('/extensions');
    const user = userEvent.setup();
    const list = await screen.findByRole('list', { name: 'Extensions suivies' });
    const row = (code: string) => within(list).getByText(code).closest('li') as HTMLElement;
    await waitFor(() => expect(within(row('DEMO1')).getByRole('button', { name: 'Ne plus suivre' })).toBeEnabled());

    // Avec des cartes : la confirmation s'affiche, « Annuler » ne change rien
    await user.click(within(row('DEMO1')).getByRole('button', { name: 'Ne plus suivre' }));
    let dialog = await screen.findByRole('dialog', { name: 'Ne plus suivre DEMO1 ?' });
    expect(within(dialog).getByText('Tes cartes de cette extension restent dans ta collection.')).toBeInTheDocument();
    await user.click(within(dialog).getByRole('button', { name: 'Annuler' }));
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    expect(api.called(`DELETE /api/collection/followed-sets/${DEMO1.id}`)).toHaveLength(0);

    // Confirmer : l'extension n'est plus suivie
    await user.click(within(row('DEMO1')).getByRole('button', { name: 'Ne plus suivre' }));
    dialog = await screen.findByRole('dialog', { name: 'Ne plus suivre DEMO1 ?' });
    await user.click(within(dialog).getByRole('button', { name: 'Ne plus suivre' }));
    await waitFor(() => expect(api.called(`DELETE /api/collection/followed-sets/${DEMO1.id}`)).toHaveLength(1));
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    await waitFor(() => expect(within(list).queryByText('DEMO1')).not.toBeInTheDocument());

    // Sans carte : pas de confirmation
    await user.click(within(row('DEMO2')).getByRole('button', { name: 'Ne plus suivre' }));
    await waitFor(() => expect(api.called(`DELETE /api/collection/followed-sets/${DEMO2.id}`)).toHaveLength(1));
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
  });

  it('follow error cleared on tab or search change', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/catalog/games': reply.json([...GAMES, { code: 'pokemon', name: 'Pokémon' }]),
      'GET /api/catalog/games/yugioh/sets': reply.json([DEMO1]),
      'GET /api/catalog/games/pokemon/sets': reply.json([]),
      'GET /api/collection/followed-sets': reply.json([]),
      'POST /api/collection/followed-sets': reply.problem(409, 'follow_limit_reached'),
    });
    renderRoute('/extensions');
    const user = userEvent.setup();
    const followDemo1 = async () => {
      const results = await screen.findByRole('list', { name: 'Résultats de la recherche' });
      await user.click(within(results).getByRole('button', { name: 'Suivre' }));
      expect(await screen.findByRole('alert')).toHaveTextContent("Tu suis déjà le nombre maximal d'extensions (300).");
    };

    await followDemo1();
    await user.type(screen.getByLabelText('Rechercher une extension (code ou nom)'), 'D');
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();

    await followDemo1();
    await user.click(screen.getByRole('tab', { name: 'Pokémon' }));
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
  });

  describe('liste paginée', () => {
    const NOTE = /les plus récentes|plus récentes\. Cherche/;
    const page = (from: number, count: number, more: boolean) => ({
      ...reply.json(Array.from({ length: count }, (_, i) => summary(`S${from + i}`, 'listed'))),
      headers: { 'X-Has-More': String(more) },
    });

    function paged(pages: Record<string, ReturnType<typeof page>>) {
      const api = mockApi({
        'GET /api/me': reply.json(ME),
        'GET /api/catalog/games': reply.json(GAMES),
        'GET /api/collection/followed-sets': reply.json([]),
      });
      const fallback = api.fetchMock.getMockImplementation()!;
      api.fetchMock.mockImplementation(async (input, init) => {
        const served = pages[String(input).replace('/api/catalog/games/yugioh/sets', '')];
        return served
          ? new Response(JSON.stringify(served.body), { headers: served.headers })
          : fallback(input, init);
      });
      return api;
    }

    it('says only the most recent are listed, and « Voir plus » appends the next page', async () => {
      paged({ '?q=': page(1, 25, true), '?q=&offset=25': page(26, 2, false) });
      renderRoute('/extensions');
      const user = userEvent.setup();

      const results = await screen.findByRole('list', { name: 'Résultats de la recherche' });
      expect(within(results).getAllByRole('listitem')).toHaveLength(25);
      expect(screen.getByText('Les 25 plus récentes. Cherche un code ou un nom pour retrouver les autres.')).toBeInTheDocument();

      await user.click(screen.getByRole('button', { name: 'Voir plus' }));

      await waitFor(() => expect(within(results).getAllByRole('listitem')).toHaveLength(27));
      expect(screen.queryByRole('button', { name: 'Voir plus' })).not.toBeInTheDocument();
      expect(screen.queryByText(NOTE)).not.toBeInTheDocument();
    });

    it('pages search results too, without the note', async () => {
      paged({ '?q=': page(1, 25, true), '?q=deck': page(101, 25, true), '?q=deck&offset=25': page(201, 1, false) });
      renderRoute('/extensions');
      const user = userEvent.setup();
      await screen.findByText(NOTE);

      await user.type(screen.getByLabelText('Rechercher une extension (code ou nom)'), 'deck');
      expect(await screen.findByText('S101')).toBeInTheDocument();
      expect(screen.queryByText(NOTE)).not.toBeInTheDocument();

      await user.click(screen.getByRole('button', { name: 'Voir plus' }));
      expect(await screen.findByText('S201')).toBeInTheDocument();
      expect(screen.getByText('S101')).toBeInTheDocument();
    });

    it('shows neither the note nor the button when everything is listed', async () => {
      paged({ '?q=': page(1, 3, false) });
      renderRoute('/extensions');

      await screen.findByRole('list', { name: 'Résultats de la recherche' });
      expect(screen.queryByText(NOTE)).not.toBeInTheDocument();
      expect(screen.queryByRole('button', { name: 'Voir plus' })).not.toBeInTheDocument();
    });
  });
});
