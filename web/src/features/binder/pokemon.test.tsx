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

const COMMON = { code: 'C', label: 'Commune', shortLabel: 'C', prestige: false, quickHint: null };
const id = (n: number) => `0197c4e0-0000-7000-a000-${String(n).padStart(12, '0')}`;

const CARD: CatalogCard = {
  id: '0197c4e0-0000-7000-9000-000000000321',
  number: '001',
  names: { en: 'Bulbasaur', fr: 'Bulbizarre' },
  attributes: {},
  imageUrl: '/api/catalog/images/pokemon/PKD/001.png',
  frenchNumber: null,
  printings: [
    { id: id(1), rarity: COMMON, finish: 'normal', imageUrl: null },
    { id: id(2), rarity: COMMON, finish: 'pokeball', imageUrl: null },
  ],
};

const POKEMON: SetDetail = {
  id: '0197c4e0-0000-7000-8000-000000pokemon',
  game: 'pokemon',
  code: 'PKD',
  name: 'Démo Pokémon',
  releaseDate: '2026-01-16',
  declaredCardCount: 1,
  status: 'ready',
  regionalCodes: {},
  region: null,
  frenchEdition: null,
  cards: [CARD],
};

function mockPokemon() {
  return mockApi({
    'GET /api/me': reply.json(ME),
    [`GET /api/catalog/sets/${POKEMON.id}`]: reply.json(POKEMON),
    [`GET /api/collection/sets/${POKEMON.id}/holdings`]: reply.json([]),
    [BATCHES_URL]: reply.json([]),
  });
}

describe('Interface Pokémon', () => {
  it('uses the 600x825 card image size', async () => {
    expect(cardImageSize('pokemon')).toEqual({ width: 600, height: 825 });
    mockPokemon();
    const { container } = renderRoute(`/extensions/${POKEMON.id}`);
    const image = await screen.findByRole('img', { name: 'Bulbizarre' });
    expect(image).toHaveAttribute('width', '600');
    expect(image).toHaveAttribute('height', '825');
    expect(container.querySelector('.binder')).toHaveAttribute('data-game', 'pokemon');
  });

  it('shows PB on a Poké Ball finish chip', async () => {
    mockPokemon();
    renderRoute(`/extensions/${POKEMON.id}`);
    await screen.findByRole('heading', { level: 1, name: /Démo Pokémon/ });
    expect(within(screen.getByRole('list', { name: 'Cartes' })).getByTitle('Reverse Poké Ball')).toHaveTextContent('PB');
  });

  it('shows the Pokémon finish legend in the quick entry dialog', async () => {
    mockPokemon();
    const user = userEvent.setup();
    renderRoute(`/extensions/${POKEMON.id}`);
    await user.click(await screen.findByRole('button', { name: 'Ajout rapide' }));
    const dialog = await screen.findByRole('dialog', { name: 'Ajout rapide' });
    expect(within(dialog).getByText('reverse (r), holo (h), Poké Ball (pb), Master Ball (mb), Cosmos (c)')).toBeInTheDocument();
  });
});
