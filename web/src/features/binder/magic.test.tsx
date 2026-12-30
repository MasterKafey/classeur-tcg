import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply } from '../../test-utils';
import type { CatalogCard, SetDetail } from '../../api/types';
import { cardImageSize } from './cardImage';
import { BATCHES_URL, line, preview } from './quickEntryTestData';
import { RARITIES } from './testData';

afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
  localStorage.clear();
});

const RARE = { code: 'R', label: 'Rare', shortLabel: 'R', prestige: false, quickHint: null };
const id = (n: number) => `0197c4e0-0000-7000-a000-${String(n).padStart(12, '0')}`;

const ETCHED_CARD: CatalogCard = {
  id: '0197c4e0-0000-7000-9000-000000000123',
  number: '123',
  names: { en: 'Goblin Guide', fr: 'Guide gobelin' },
  attributes: { family: 'creature', tags: ['r'] },
  imageUrl: '/api/catalog/images/magic/TST/123.jpg',
  frenchNumber: null,
  printings: [
    { id: id(1), rarity: RARE, finish: 'normal', imageUrl: null },
    { id: id(2), rarity: RARE, finish: 'foil', imageUrl: null },
    { id: id(3), rarity: RARE, finish: 'etched', imageUrl: null },
  ],
};

const MAGIC: SetDetail = {
  id: '0197c4e0-0000-7000-8000-0000000magic',
  game: 'magic',
  code: 'TST',
  name: 'Test Magic',
  releaseDate: '2026-01-16',
  declaredCardCount: 1,
  status: 'ready',
  regionalCodes: {},
  region: null,
  frenchEdition: null,
  cards: [ETCHED_CARD],
};

function mockMagic() {
  return mockApi({
    'GET /api/me': reply.json(ME),
    [`GET /api/catalog/sets/${MAGIC.id}`]: reply.json(MAGIC),
    [`GET /api/collection/sets/${MAGIC.id}/holdings`]: reply.json([]),
    [BATCHES_URL]: reply.json([]),
    [`POST /api/catalog/sets/${MAGIC.id}/quick-entry`]: reply.json(
      preview([{ ...line('001', RARITIES.C), printingId: id(2), finish: 'foil' }]),
    ),
  });
}

describe('Interface Magic', () => {
  it('gives the binder its game and shows the foil finish next to the rarity', async () => {
    mockMagic();
    const { container } = renderRoute(`/extensions/${MAGIC.id}`);
    await screen.findByRole('heading', { level: 1, name: /Test Magic/ });

    expect(container.querySelector('.binder')).toHaveAttribute('data-game', 'magic');
    const foil = within(screen.getByRole('list', { name: 'Cartes' })).getByTitle('Foil');
    expect(foil).toHaveTextContent('F');
    expect(within(screen.getByRole('list', { name: 'Cartes' })).getByTitle('Gravée')).toHaveTextContent('G');
  });

  it('renders a Magic card image at 488x680', async () => {
    mockMagic();
    renderRoute(`/extensions/${MAGIC.id}`);
    const image = await screen.findByRole('img', { name: 'Guide gobelin' });
    expect(image).toHaveAttribute('width', '488');
    expect(image).toHaveAttribute('height', '680');
    expect(cardImageSize('magic')).toEqual({ width: 488, height: 680 });
    expect(cardImageSize('yugioh')).toEqual({ width: 421, height: 614 });
  });

  it('lists the three versions of an etched card in the zoom with their finishes', async () => {
    mockMagic();
    const user = userEvent.setup();
    renderRoute(`/extensions/${MAGIC.id}`);
    await user.click(await screen.findByRole('button', { name: /Guide gobelin/ }));
    const dialog = await screen.findByRole('dialog');

    const versions = within(dialog).getAllByRole('listitem');
    expect(versions).toHaveLength(3);
    expect(within(versions[0]).queryByTitle(/Foil|Gravée/)).not.toBeInTheDocument();
    expect(within(versions[1]).getByTitle('Foil')).toHaveTextContent('F');
    expect(within(versions[2]).getByTitle('Gravée')).toHaveTextContent('G');
    expect(within(dialog).getByRole('img', { name: 'Guide gobelin' })).toHaveAttribute('width', '488');
    expect(within(dialog).getByText('Créature · Rouge')).toBeInTheDocument();
  });

  it('shows the finish on a quick entry preview line', async () => {
    mockMagic();
    const user = userEvent.setup();
    renderRoute(`/extensions/${MAGIC.id}`);
    await user.click(await screen.findByRole('button', { name: 'Ajout rapide' }));
    const dialog = await screen.findByRole('dialog', { name: 'Ajout rapide' });
    await user.type(within(dialog).getByRole('textbox', { name: 'Cartes à ajouter' }), '001 f');

    const list = await within(dialog).findByRole('list', { name: 'Aperçu' });
    await waitFor(() => expect(within(list).getByTitle('Foil')).toHaveTextContent('F'));
    expect(within(dialog).getByText('123')).toBeInTheDocument();
  });
});
