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
    });
    renderRoute('/');

    const list = await screen.findByRole('list', { name: 'Extensions suivies' });
    const items = within(list).getAllByRole('listitem');
    expect(items).toHaveLength(2);

    const first = items[0];
    expect(await within(first).findByRole('img', { name: '66 % des cartes possédées' })).toBeInTheDocument();
    expect(within(first).getByText('2 / 3')).toBeInTheDocument();
    expect(within(first).getByText('5')).toBeInTheDocument();
    expect(within(first).getByText('Exemplaires')).toBeInTheDocument();
    expect(within(first).getByText('2')).toBeInTheDocument();
    expect(within(first).getByText('Doubles')).toBeInTheDocument();
    expect(within(first).getByRole('link', { name: /Brumes du Marais/ })).toHaveAttribute('href', `/extensions/${DEMO1.id}`);

    expect(within(items[1]).getByRole('img', { name: '0 % des cartes possédées' })).toBeInTheDocument();
    expect(within(items[1]).getByRole('link', { name: /DEMO2/ })).toHaveAttribute('href', `/extensions/${DEMO2.id}`);
    expect(screen.queryByText('Ton classeur arrive bientôt')).not.toBeInTheDocument();
  });

  it('empty dashboard links to /extensions', async () => {
    mockApi({
      'GET /api/me': reply.json(ME),
      'GET /api/collection/followed-sets': reply.json([]),
      'GET /api/collection/progress': reply.json([]),
    });
    renderRoute('/');

    expect(await screen.findByText('Ton classeur est vide.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Choisir des extensions' })).toHaveAttribute('href', '/extensions');
    expect(screen.queryByRole('list', { name: 'Extensions suivies' })).not.toBeInTheDocument();
  });
});
