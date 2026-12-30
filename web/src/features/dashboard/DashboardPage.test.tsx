import { screen, waitFor, within } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ME, mockApi, renderRoute, reply, type Handler } from '../../test-utils';
import type { FollowedSet, SetProgress, ShowcaseCard } from '../../api/types';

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
    regionalCodes: {},
    region: null,
    followedAt: '2026-12-19T10:00:00+00:00',
    cover: [],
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

function showcaseCard(number: string, names: Record<string, string>, rarity: string, priceCents: number | null): ShowcaseCard {
  return {
    printingId: `0197c4e0-0000-7000-8000-000000000${number}`,
    setId: DEMO1.id,
    setCode: 'DEMO1',
    setName: 'Brumes du Marais',
    number,
    names,
    rarity,
    imageUrl: `/api/catalog/images/yugioh/DEMO1/${number}.jpg`,
    priceCents,
  };
}

const BEST = [
  showcaseCard('007', { fr: 'Dragon des Brumes', en: 'Mist Dragon' }, 'SCR', 4250),
  showcaseCard('003', { en: 'Marsh Witch' }, 'UR', 1200),
  showcaseCard('011', {}, 'SR', null),
];

const VALUE = {
  currency: 'EUR',
  priceDate: '2026-12-20',
  totalCents: 5450,
  pricedCopies: 2,
  unpricedCopies: 1,
  sets: [{ setId: DEMO1.id, valueCents: 5450, pricedCopies: 2, unpricedCopies: 1 }],
};

/** Dashboard with the given followed sets (DEMO1 2/3 and DEMO2 1/12 cards held by default) and showcase handler. */
function mockDashboard(showcase: Handler, sets: FollowedSet[] = [DEMO1, DEMO2], held = true) {
  const all = [
    progress(DEMO1, { cardCount: 3, ownedCards: held ? 2 : 0, copies: held ? 5 : 0, duplicates: held ? 2 : 0 }),
    progress(DEMO2, { cardCount: 12, ownedCards: held ? 1 : 0, copies: held ? 1 : 0, duplicates: 0 }),
  ];
  return mockApi({
    'GET /api/me': reply.json(ME),
    'GET /api/collection/followed-sets': reply.json(sets),
    'GET /api/collection/progress': reply.json(all.filter((entry) => sets.some((set) => set.id === entry.setId))),
    'GET /api/collection/value': reply.json(VALUE),
    'GET /api/collection/value/history': reply.json([]),
    'GET /api/collection/showcase': showcase,
  });
}

const stat = (group: HTMLElement, label: string) => within(group).getByText(label).previousElementSibling;

describe('Accueil en vitrine', () => {
  it('trois cartes : bandeau en tête avec l’éventail, la meilleure et les chiffres, puis la valeur et les extensions', async () => {
    mockDashboard(reply.json({ cards: BEST }));
    renderRoute('/');

    const hero = await screen.findByRole('region', { name: 'Tes plus belles cartes' });
    const images = within(hero).getAllByRole('img');
    expect(images.map((img) => img.getAttribute('alt'))).toEqual(['Dragon des Brumes', 'Marsh Witch', '011']);
    expect(images[0].closest('.card-fan__item')).toHaveClass('card-fan__item--center');
    expect(within(hero).getByRole('heading', { name: 'Dragon des Brumes' })).toBeInTheDocument();
    expect(within(hero).getByText('DEMO1')).toBeInTheDocument();
    expect(within(hero).getByText('SCR')).toBeInTheDocument();
    expect(within(hero).getByTestId('showcase-price')).toHaveTextContent('42,50 €');

    const numbers = await within(hero).findByRole('group', { name: 'Ta collection en chiffres' });
    expect(stat(numbers, 'Cartes possédées')).toHaveTextContent(/^3$/);
    await waitFor(() => expect(stat(numbers, 'Valeur')).toHaveTextContent('54,50 €'));
    // 3 cards held out of 15: 20 %.
    expect(stat(numbers, 'Complétion')).toHaveTextContent('20 %');

    const summary = await screen.findByRole('region', { name: 'Valeur de la collection' });
    const list = screen.getByRole('list', { name: 'Extensions suivies' });
    expect(hero.compareDocumentPosition(summary) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    expect(summary.compareDocumentPosition(list) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    expect(screen.queryByText('Ton classeur est vide.')).not.toBeInTheDocument();
  });

  it('complétion arrondie au pourcent le plus proche', async () => {
    mockDashboard(reply.json({ cards: BEST }), [DEMO1]);
    renderRoute('/');
    const numbers = await screen.findByRole('group', { name: 'Ta collection en chiffres' });
    // 2 cards held out of 3: 66.7 % rounds to 67 %.
    expect(stat(numbers, 'Complétion')).toHaveTextContent('67 %');
  });

  it('une carte : une seule image', async () => {
    mockDashboard(reply.json({ cards: [BEST[1]] }));
    renderRoute('/');
    const hero = await screen.findByRole('region', { name: 'Tes plus belles cartes' });
    expect(within(hero).getAllByRole('img')).toHaveLength(1);
    expect(within(hero).getByRole('heading', { name: 'Marsh Witch' })).toBeInTheDocument();
  });

  it('cartes possédées, vitrine vide : les chiffres restent, ni bandeau ni invitation', async () => {
    mockDashboard(reply.json({ cards: [] }));
    renderRoute('/');
    const numbers = await screen.findByRole('group', { name: 'Ta collection en chiffres' });
    expect(stat(numbers, 'Cartes possédées')).toHaveTextContent(/^3$/);
    expect(screen.queryByText('Ton classeur est vide.')).not.toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Choisir des extensions' })).not.toBeInTheDocument();
    expect(screen.queryByRole('region', { name: 'Tes plus belles cartes' })).not.toBeInTheDocument();
    expect(document.querySelector('.card-fan')).toBeNull();
  });

  it('aucune carte possédée : invitation sans éventail, les extensions suivies et les chiffres restent', async () => {
    mockDashboard(reply.json({ cards: [] }), [DEMO1, DEMO2], false);
    renderRoute('/');
    expect(await screen.findByText('Ton classeur est vide.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Choisir des extensions' })).toHaveAttribute('href', '/extensions');
    expect(screen.queryByRole('region', { name: 'Tes plus belles cartes' })).not.toBeInTheDocument();
    expect(document.querySelector('.card-fan')).toBeNull();
    expect(await screen.findByRole('list', { name: 'Extensions suivies' })).toBeInTheDocument();
    expect(await screen.findByRole('group', { name: 'Ta collection en chiffres' })).toBeInTheDocument();
  });

  it('aucune extension suivie ni carte : une seule invitation, aucun chiffre', async () => {
    mockDashboard(reply.json({ cards: [] }), []);
    renderRoute('/');
    expect(await screen.findByText('Ton classeur est vide.')).toBeInTheDocument();
    expect(screen.getAllByRole('link', { name: 'Choisir des extensions' })).toHaveLength(1);
    expect(screen.queryByRole('group', { name: 'Ta collection en chiffres' })).not.toBeInTheDocument();
    expect(screen.queryByRole('list', { name: 'Extensions suivies' })).not.toBeInTheDocument();
  });

  it('cartes possédées sans extension suivie : le bandeau, puis le lien pour choisir des extensions', async () => {
    mockDashboard(reply.json({ cards: BEST }), []);
    renderRoute('/');
    expect(await screen.findByRole('region', { name: 'Tes plus belles cartes' })).toBeInTheDocument();
    expect(await screen.findByRole('link', { name: 'Choisir des extensions' })).toHaveAttribute('href', '/extensions');
    expect(screen.queryByText('Ton classeur est vide.')).not.toBeInTheDocument();
    expect(screen.queryByRole('group', { name: 'Ta collection en chiffres' })).not.toBeInTheDocument();
  });

  it('pendant le chargement de la vitrine : zone Loading avec une silhouette d’éventail', async () => {
    mockDashboard(() => new Promise<never>(() => {}));
    renderRoute('/');
    await waitFor(() => expect(document.querySelector('.loading .card-fan .skeleton--card')).not.toBeNull());
    const status = document.querySelector('.loading .card-fan')?.closest('[role="status"]');
    expect(status).toHaveTextContent('Chargement…');
    expect(screen.queryByRole('region', { name: 'Tes plus belles cartes' })).not.toBeInTheDocument();
  });

  it('erreur de la vitrine : pas de bandeau, le reste de l’Accueil s’affiche', async () => {
    mockDashboard(reply.problem(500, 'internal_error'));
    renderRoute('/');
    const summary = await screen.findByRole('region', { name: 'Valeur de la collection' });
    expect(within(summary).getByTestId('value-total')).toHaveTextContent('54,50 €');
    expect(screen.getByRole('list', { name: 'Extensions suivies' })).toBeInTheDocument();
    const numbers = await screen.findByRole('group', { name: 'Ta collection en chiffres' });
    expect(stat(numbers, 'Cartes possédées')).toHaveTextContent(/^3$/);
    expect(screen.queryByRole('region', { name: 'Tes plus belles cartes' })).not.toBeInTheDocument();
    expect(document.querySelector('.card-fan')).toBeNull();
    expect(screen.queryByText('Ton classeur est vide.')).not.toBeInTheDocument();
  });
});
