import { screen, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../../test-utils';
import type { FollowedSet, SetProgress } from '../../api/types';

afterEach(() => vi.unstubAllGlobals());

function followed(code: string, name: string): FollowedSet {
  return {
    id: `0197c4e0-0000-7000-8000-${code.padStart(12, '0')}`,
    game: 'yugioh',
    code,
    name,
    releaseDate: '2026-01-16',
    declaredCardCount: 12,
    status: 'ready',
    followedAt: '2026-12-19T10:00:00+00:00',
  };
}

const DEMO1 = followed('DEMO1', 'Brumes du Marais');
const DEMO2 = followed('DEMO2', 'Cendres du Volcan');

function progress(set: FollowedSet, values: Omit<SetProgress, 'setId'>): SetProgress {
  return { setId: set.id, ...values };
}

describe('Tableau de bord', () => {
  it('dashboard shows one card per followed set with floored percentage', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/collection/followed-sets': reply.json([DEMO1, DEMO2]),
      'GET /api/collection/progress': reply.json([
        progress(DEMO1, { cardCount: 3, ownedCards: 2, copies: 5, duplicates: 2 }),
        progress(DEMO2, { cardCount: 12, ownedCards: 0, copies: 0, duplicates: 0 }),
      ]),
      'GET /api/collection/value': reply.json({
        currency: 'EUR',
        priceDate: null,
        totalCents: 0,
        pricedCopies: 0,
        unpricedCopies: 5,
        sets: [],
      }),
      'GET /api/collection/value/history': reply.json([]),
    });
    renderRoute('/');

    const list = await screen.findByRole('list', { name: 'Extensions suivies' });
    const items = within(list).getAllByRole('listitem');
    expect(items).toHaveLength(2);

    const first = items[0];
    expect(await within(first).findByRole('img', { name: '66 % des cartes possédées' })).toBeInTheDocument();
    const stat = (label: string) => within(first).getByText(label).previousElementSibling;
    expect(stat('Cartes possédées')).toHaveTextContent('2 / 3');
    expect(stat('Exemplaires')).toHaveTextContent('5');
    expect(stat('Doubles')).toHaveTextContent('2');
    expect(within(first).getByRole('link', { name: /Brumes du Marais/ })).toHaveAttribute('href', `/extensions/${DEMO1.id}`);

    expect(within(items[1]).getByRole('img', { name: '0 % des cartes possédées' })).toBeInTheDocument();
    expect(within(items[1]).getByRole('link', { name: /DEMO2/ })).toHaveAttribute('href', `/extensions/${DEMO2.id}`);
    expect(screen.queryByRole('heading', { name: 'Ton classeur arrive bientôt' })).not.toBeInTheDocument();
  });

  it('each set card shows its value, or a dash without price, under the collection value', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/collection/followed-sets': reply.json([DEMO1, DEMO2]),
      'GET /api/collection/progress': reply.json([
        progress(DEMO1, { cardCount: 3, ownedCards: 2, copies: 5, duplicates: 2 }),
        progress(DEMO2, { cardCount: 12, ownedCards: 1, copies: 1, duplicates: 0 }),
      ]),
      'GET /api/collection/value': reply.json({
        currency: 'EUR',
        priceDate: '2026-12-20',
        totalCents: 1234,
        pricedCopies: 5,
        unpricedCopies: 1,
        sets: [
          { setId: DEMO1.id, valueCents: 1234, pricedCopies: 5, unpricedCopies: 0 },
          { setId: DEMO2.id, valueCents: 0, pricedCopies: 0, unpricedCopies: 1 },
        ],
      }),
      'GET /api/collection/value/history': reply.json([
        { date: '2026-12-19', valueCents: 1000 },
        { date: '2026-12-20', valueCents: 1234 },
      ]),
    });
    renderRoute('/');

    const summary = await screen.findByRole('region', { name: 'Valeur de la collection' });
    expect(await within(summary).findByTestId('value-total')).toHaveTextContent('12,34 €');

    const list = screen.getByRole('list', { name: 'Extensions suivies' });
    const [first, second] = within(list).getAllByRole('listitem');
    expect(within(first).getByTestId('set-value')).toHaveTextContent('12,34 €');
    expect(within(first).getByText('Valeur').previousElementSibling).toBe(within(first).getByTestId('set-value'));
    expect(within(second).getByTestId('set-value')).toHaveTextContent('—');
    expect(summary.compareDocumentPosition(list) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
  });

  it('empty dashboard links to /extensions', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/collection/followed-sets': reply.json([]),
      'GET /api/collection/progress': reply.json([]),
    });
    renderRoute('/');

    expect(await screen.findByRole('link', { name: 'Choisir des extensions' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Choisir des extensions' })).toHaveAttribute('href', '/extensions');
    expect(screen.queryByRole('list', { name: 'Extensions suivies' })).not.toBeInTheDocument();
  });

  it('reserves the room of the progress ring while the progress loads, so the cards do not jump', async () => {
    let release: () => void = () => {};
    const gate = new Promise<void>((resolve) => {
      release = resolve;
    });
    mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/collection/followed-sets': reply.json([DEMO1]),
      'GET /api/collection/progress': async () => {
        await gate;
        return reply.json([progress(DEMO1, { cardCount: 3, ownedCards: 2, copies: 5, duplicates: 2 })]);
      },
      'GET /api/collection/value': reply.json({ currency: 'EUR', priceDate: null, totalCents: 0, pricedCopies: 0, unpricedCopies: 0, sets: [] }),
      'GET /api/collection/value/history': reply.json([]),
    });
    renderRoute('/');

    const list = await screen.findByRole('list', { name: 'Extensions suivies' });
    const reserve = within(list).getByTestId('progress-reserve');
    expect(reserve).toHaveAttribute('aria-hidden', 'true');
    expect(reserve).toHaveAttribute('aria-busy', 'true');
    expect(within(list).queryByRole('img', { name: /des cartes possédées/ })).not.toBeInTheDocument();

    release();
    expect(await within(list).findByRole('img', { name: '66 % des cartes possédées' })).toBeInTheDocument();
    expect(within(list).queryByTestId('progress-reserve')).not.toBeInTheDocument();
  });

  it('says the value history could not be loaded instead of ignoring the error', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/collection/followed-sets': reply.json([DEMO1]),
      'GET /api/collection/progress': reply.json([progress(DEMO1, { cardCount: 3, ownedCards: 2, copies: 5, duplicates: 2 })]),
      'GET /api/collection/value': reply.json({
        currency: 'EUR',
        priceDate: '2026-12-20',
        totalCents: 1234,
        pricedCopies: 5,
        unpricedCopies: 0,
        sets: [],
      }),
      'GET /api/collection/value/history': reply.problem(500, 'internal_error'),
    });
    renderRoute('/');

    const summary = await screen.findByRole('region', { name: 'Valeur de la collection' });
    expect(await within(summary).findByRole('alert')).toHaveTextContent("L'évolution de la valeur n'a pas pu être chargée.");
    expect(within(summary).getByTestId('value-total')).toHaveTextContent('12,34 €');
  });
});
