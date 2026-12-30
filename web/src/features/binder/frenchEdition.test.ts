import { describe, expect, it } from 'vitest';
import { DEFAULT_PREFS, buildItems, summarize } from './binderFilters';
import { frenchNumbering } from './frenchEdition';
import { matchesSearch } from './matchesSearch';
import { DETAIL, FRENCH_DETAIL, holding } from './testData';

describe('frenchNumbering', () => {
  it('ne vaut que pour une collection en français et une extension à édition française propre', () => {
    expect(frenchNumbering(FRENCH_DETAIL, 'fr')).toEqual({ code: 'LDD', cardCount: 3 });
    expect(frenchNumbering(FRENCH_DETAIL, 'en')).toBeNull();
    expect(frenchNumbering(FRENCH_DETAIL, undefined)).toBeNull();
    expect(frenchNumbering(DETAIL, 'fr')).toBeNull();
  });
});

describe('Classeur en numérotation française', () => {
  const french = frenchNumbering(FRENCH_DETAIL, 'fr');
  const context = { setCode: 'LOB', language: 'fr', french };

  it('range les cartes par numéro français, les absentes de l’édition française à la fin', () => {
    const view = buildItems(FRENCH_DETAIL.cards, [], DEFAULT_PREFS, context);
    expect(view.items.map((item) => item.card.number)).toEqual(['001', '004', '003', '002']);
  });

  it('garde l’ordre de l’extension sans numérotation française', () => {
    const view = buildItems(FRENCH_DETAIL.cards, [], DEFAULT_PREFS, { ...context, french: null });
    expect(view.items.map((item) => item.card.number)).toEqual(['001', '002', '003', '004']);
  });

  it('une carte absente de l’édition française n’est jamais « manquante »', () => {
    const view = buildItems(FRENCH_DETAIL.cards, [holding('001', 'C', 1)], { ...DEFAULT_PREFS, status: 'missing' }, context);
    expect(view.items.map((item) => item.card.number)).toEqual(['004', '003']);
    expect(view.statusCounts).toMatchObject({ all: 4, owned: 1, missing: 2 });
  });

  it('la complétion porte sur les cartes de l’édition française, les exemplaires sur toutes', () => {
    const holdings = [holding('001', 'C', 1), holding('002', 'C', 3)];
    expect(summarize(FRENCH_DETAIL.cards, holdings, french)).toEqual({ cardCount: 3, ownedCards: 1, copies: 4, duplicates: 2 });
    expect(summarize(FRENCH_DETAIL.cards, holdings, null)).toEqual({ cardCount: 4, ownedCards: 2, copies: 4, duplicates: 2 });
  });

  it('la recherche trouve une carte par son numéro français, avec ou sans le code français', () => {
    const skull = FRENCH_DETAIL.cards[3];
    for (const query of ['LDD-F002', 'ldd-f002', 'F002', 'f2']) {
      expect(matchesSearch(skull, query, 'LOB', 'LDD'), query).toBe(true);
    }
    expect(matchesSearch(skull, 'LOB-004', 'LOB', 'LDD')).toBe(true);
    expect(matchesSearch(skull, 'LDD-F002', 'LOB')).toBe(false);
    expect(matchesSearch(FRENCH_DETAIL.cards[0], 'F002', 'LOB', 'LDD')).toBe(false);
  });

  it('un numéro français ne trouve pas la carte anglaise du même numéro', () => {
    const giant = FRENCH_DETAIL.cards[1]; // LOB-002, absente de l'édition française
    const magician = FRENCH_DETAIL.cards[2]; // LOB-003, imprimée LDD-F003
    for (const query of ['F002', 'f2', 'LDD-F002']) {
      expect(matchesSearch(giant, query, 'LOB', 'LDD'), query).toBe(false);
    }
    expect(matchesSearch(magician, 'F002', 'LOB', 'LDD')).toBe(false);
    expect(matchesSearch(magician, 'F003', 'LOB', 'LDD')).toBe(true);
    // Sans numérotation française, « F002 » reste un préfixe de langue (FR002 / F002 → 002).
    expect(matchesSearch(giant, 'F002', 'LOB')).toBe(true);
  });
});
