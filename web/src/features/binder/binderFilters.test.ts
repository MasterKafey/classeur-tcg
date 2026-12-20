import { afterEach, describe, expect, it, vi } from 'vitest';
import {
  buildItems,
  DEFAULT_PREFS,
  families,
  rarityOrder,
  readStoredPrefs,
  storePrefs,
  summarize,
  type BinderPrefs,
} from './binderFilters';
import { card, CARDS, holding, RARITIES } from './testData';

const CONTEXT = { setCode: 'DEMO1', language: 'fr' };
const prefs = (overrides: Partial<BinderPrefs> = {}): BinderPrefs => ({ ...DEFAULT_PREFS, ...overrides });
const numbers = (items: { card: { number: string }; printing: { rarity: { code: string } } | null }[]) =>
  items.map((item) => `${item.card.number}${item.printing ? `:${item.printing.rarity.code}` : ''}`);

// 001 : 2 C (fr) + 1 C (en) + 1 SCR ; 010 : 1 GR ; 002 et A01 manquantes.
const HOLDINGS = [holding('001', 'C', 2), holding('001', 'C', 1, 'en'), holding('001', 'SCR', 1), holding('010', 'GR', 1)];

afterEach(() => {
  vi.restoreAllMocks();
  localStorage.clear();
});

describe('buildItems', () => {
  it('owned / missing / duplicates counts', () => {
    const view = buildItems(CARDS, HOLDINGS, prefs(), CONTEXT);
    expect(view.statusCounts).toEqual({ all: 4, owned: 2, missing: 2, duplicates: 1 });

    const item001 = view.items.find((item) => item.card.number === '001');
    expect(item001).toMatchObject({ quantity: 4, duplicates: 3 });
    // En vue par carte sans filtre de rareté, la version montrée est la plus haute possédée.
    expect(item001?.printing?.rarity.code).toBe('SCR');

    expect(numbers(buildItems(CARDS, HOLDINGS, prefs({ status: 'owned' }), CONTEXT).items)).toEqual(['001:SCR', '010:GR']);
    expect(numbers(buildItems(CARDS, HOLDINGS, prefs({ status: 'missing' }), CONTEXT).items)).toEqual(['002:C', 'A01:C']);
    expect(numbers(buildItems(CARDS, HOLDINGS, prefs({ status: 'duplicates' }), CONTEXT).items)).toEqual(['001:SCR']);
  });

  it('group by version lists one item per printing', () => {
    const view = buildItems(CARDS, HOLDINGS, prefs({ group: 'version' }), CONTEXT);
    expect(numbers(view.items)).toEqual(['001:C', '001:SCR', '002:C', '010:GR', 'A01:C']);
    expect(view.items.map((item) => [item.quantity, item.duplicates])).toEqual([
      [3, 2],
      [1, 0],
      [0, 0],
      [1, 0],
      [0, 0],
    ]);
    expect(view.statusCounts).toEqual({ all: 5, owned: 3, missing: 2, duplicates: 1 });

    const scrOnly = buildItems(CARDS, HOLDINGS, prefs({ group: 'version', rarity: 'SCR' }), CONTEXT);
    expect(numbers(scrOnly.items)).toEqual(['001:SCR']);
  });

  it('rarity chip counts owned over available', () => {
    const view = buildItems(CARDS, [holding('002', 'C', 5), holding('010', 'GR', 1)], prefs({ family: 'spell' }), CONTEXT);
    // Les compteurs portent sur toute l'extension, quels que soient les autres filtres.
    expect(view.rarities.map((r) => [r.code, r.owned, r.available])).toEqual([
      ['C', 1, 3],
      ['SCR', 0, 1],
      ['GR', 1, 1],
    ]);
  });

  it('sort by quantity then number', () => {
    const holdings = [holding('A01', 'C', 2), holding('002', 'C', 2), holding('010', 'GR', 5)];
    const view = buildItems(CARDS, holdings, prefs({ sort: 'quantity' }), CONTEXT);
    expect(numbers(view.items)).toEqual(['010:GR', '002:C', 'A01:C', '001:C']);
  });

  it('sorts by name in the card language, falling back to english', () => {
    const view = buildItems(CARDS, [], prefs({ sort: 'name' }), CONTEXT);
    expect(view.items.map((item) => item.card.number)).toEqual(['010', '002', '001', 'A01']);
  });

  it('filters on rarity in card view, family and search', () => {
    expect(numbers(buildItems(CARDS, HOLDINGS, prefs({ rarity: 'C' }), CONTEXT).items)).toEqual(['001:C', '002:C', 'A01:C']);
    const rarityC = buildItems(CARDS, HOLDINGS, prefs({ rarity: 'C' }), CONTEXT).items[0];
    expect(rarityC).toMatchObject({ quantity: 3, duplicates: 2 });
    expect(numbers(buildItems(CARDS, HOLDINGS, prefs({ family: 'spell' }), CONTEXT).items)).toEqual(['010:GR']);
    expect(numbers(buildItems(CARDS, HOLDINGS, prefs({ query: 'DEMO1-002' }), CONTEXT).items)).toEqual(['002:C']);
    expect(numbers(buildItems(CARDS, HOLDINGS, prefs({ query: 'relic' }), CONTEXT).items)).toEqual(['A01:C']);
  });

  it('a card without printings still has its slot in card view', () => {
    const view = buildItems([card('099', { en: 'Bare' }, [])], [], prefs(), CONTEXT);
    expect(view.items).toEqual([expect.objectContaining({ printing: null, quantity: 0, duplicates: 0 })]);
  });
});

describe('summarize', () => {
  it('counts owned cards, copies and duplicates card by card', () => {
    expect(summarize(CARDS, HOLDINGS)).toEqual({ cardCount: 4, ownedCards: 2, copies: 5, duplicates: 3 });
    expect(summarize([], [])).toEqual({ cardCount: 0, ownedCards: 0, copies: 0, duplicates: 0 });
  });
});

describe('rarityOrder and families', () => {
  it('merges each card rarity order into one set-wide order', () => {
    const cards = [
      card('001', { en: 'a' }, [RARITIES.C, RARITIES.SCR]),
      card('002', { en: 'b' }, [RARITIES.GR]),
      card('003', { en: 'c' }, [RARITIES.C, RARITIES.SR, RARITIES.SCR]),
    ];
    expect(rarityOrder(cards).map((r) => r.code)).toEqual(['C', 'SR', 'SCR', 'GR']);
  });

  it('lists the families present, in order of appearance', () => {
    expect(families(CARDS)).toEqual(['monster', 'spell', 'relic']);
  });
});

describe('stored prefs', () => {
  it('round-trips status, grouping and sort but not filters of one set', () => {
    storePrefs(prefs({ status: 'owned', group: 'version', sort: 'name', rarity: 'SCR', family: 'spell', query: 'x' }));
    expect(readStoredPrefs()).toEqual({ status: 'owned', group: 'version', sort: 'name' });
  });

  it('ignores unknown values, bad JSON and a storage that throws', () => {
    localStorage.setItem('classeur.binder.prefs', JSON.stringify({ status: 'nope', group: 'version', sort: 42 }));
    expect(readStoredPrefs()).toEqual({ group: 'version' });

    localStorage.setItem('classeur.binder.prefs', '{broken');
    expect(readStoredPrefs()).toEqual({});

    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new Error('denied');
    });
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('denied');
    });
    expect(readStoredPrefs()).toEqual({});
    expect(() => storePrefs(prefs())).not.toThrow();
  });
});
