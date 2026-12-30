import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../../test-utils';
import type { CatalogCard, SetDetail } from '../../api/types';
import { cardImageSize } from './cardImage';
import { BATCHES_URL } from './quickEntryTestData';

afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
  localStorage.clear();
});

const COMMON = { code: 'C', label: 'Common', shortLabel: 'C', prestige: false, quickHint: null };
const id = (n: number) => `0197c4e0-0000-7000-a000-${String(n).padStart(12, '0')}`;

const CARD: CatalogCard = {
  id: '0197c4e0-0000-7000-9000-000000000777',
  number: '001',
  names: { en: 'Neon Runner' },
  attributes: { family: 'legend', tags: ['red'] },
  imageUrl: '/api/catalog/images/cyberpunk/CPD/001.jpg',
  frenchNumber: null,
  printings: [
    { id: id(1), rarity: COMMON, finish: 'normal', imageUrl: null },
    { id: id(2), rarity: COMMON, finish: 'beta', imageUrl: null },
  ],
};

const CYBERPUNK: SetDetail = {
  id: '0197c4e0-0000-7000-8000-0000cyberpun',
  game: 'cyberpunk',
  code: 'CPD',
  name: 'Démo Cyberpunk',
  releaseDate: '2026-01-16',
  declaredCardCount: 1,
  status: 'ready',
  regionalCodes: {},
  region: null,
  frenchEdition: null,
  cards: [CARD],
};

function mockCyberpunk() {
  return mockApi({
    'GET /api/me': reply.json(ME),
    [`GET /api/catalog/sets/${CYBERPUNK.id}`]: reply.json(CYBERPUNK),
    [`GET /api/collection/sets/${CYBERPUNK.id}/holdings`]: reply.json([]),
    [BATCHES_URL]: reply.json([]),
  });
}

describe('Interface Cyberpunk TCG', () => {
  it('uses the 600x838 card image size', async () => {
    expect(cardImageSize('cyberpunk')).toEqual({ width: 600, height: 838 });
    mockCyberpunk();
    const { container } = renderRoute(`/extensions/${CYBERPUNK.id}`);
    const image = await screen.findByRole('img', { name: 'Neon Runner' });
    expect(image).toHaveAttribute('width', '600');
    expect(image).toHaveAttribute('height', '838');
    expect(container.querySelector('.binder')).toHaveAttribute('data-game', 'cyberpunk');
  });

  it('shows the Beta finish legend in the quick entry dialog', async () => {
    mockCyberpunk();
    const user = userEvent.setup();
    renderRoute(`/extensions/${CYBERPUNK.id}`);
    await user.click(await screen.findByRole('button', { name: 'Ajout rapide' }));
    const dialog = await screen.findByRole('dialog', { name: 'Ajout rapide' });
    expect(within(dialog).getByText('Beta (b)')).toBeInTheDocument();
  });

  it('shows β on a Beta finish chip', async () => {
    mockCyberpunk();
    renderRoute(`/extensions/${CYBERPUNK.id}`);
    await screen.findByRole('heading', { level: 1, name: /Démo Cyberpunk/ });
    expect(within(screen.getByRole('list', { name: 'Cartes' })).getByTitle('Beta')).toHaveTextContent('β');
  });

  it('names the family and colour of a card in the zoom', async () => {
    mockCyberpunk();
    const user = userEvent.setup();
    renderRoute(`/extensions/${CYBERPUNK.id}`);
    await user.click(await screen.findByRole('button', { name: /Neon Runner/ }));
    const dialog = await screen.findByRole('dialog');
    expect(within(dialog).getByText('Légende · Rouge')).toBeInTheDocument();
  });
});
