import { describe, expect, it } from 'vitest';
import { matchesSearch } from './matchesSearch';
import { card } from './testData';

const Y35 = card('Y35', { en: 'Yubel - Terror Incarnate', fr: 'Yubel - Terreur Incarnée' });
const C034 = card('034', { en: 'Maliss in Underground', fr: 'Maliss au Pays Souterrain' });
const C134 = card('134', { en: 'Other Card' });

describe('matchesSearch', () => {
  it('FRY35 finds Y35 in L5DD', () => {
    expect(matchesSearch(Y35, 'FRY35', 'L5DD')).toBe(true);
  });

  it('L5DD-FRY35 finds Y35', () => {
    expect(matchesSearch(Y35, 'L5DD-FRY35', 'L5DD')).toBe(true);
    expect(matchesSearch(Y35, 'l5dd fry35', 'L5DD')).toBe(true);
  });

  it.each(['MAMO-FR034', 'FR034', '034', '34', 'mamo fr 034', 'MAMOFR034'])('%s finds 034 in MAMO', (query) => {
    expect(matchesSearch(C034, query, 'MAMO')).toBe(true);
  });

  it('a partial name finds the card, in any language', () => {
    expect(matchesSearch(C034, 'pays sout', 'MAMO')).toBe(true);
    expect(matchesSearch(C034, 'UNDERGROUND', 'MAMO')).toBe(true);
  });

  it('an empty query matches every card', () => {
    expect(matchesSearch(C034, '   ', 'MAMO')).toBe(true);
  });

  it('a query that matches neither number nor name does not match', () => {
    expect(matchesSearch(C034, 'FR035', 'MAMO')).toBe(false);
    expect(matchesSearch(C034, 'dragon', 'MAMO')).toBe(false);
    expect(matchesSearch(Y35, 'FRY36', 'L5DD')).toBe(false);
  });

  it('leading zeros are ignored on both sides', () => {
    expect(matchesSearch(Y35, 'y035', 'L5DD')).toBe(true);
    expect(matchesSearch(card('A01', { en: 'Relic' }), 'a1', 'L5DD')).toBe(true);
    expect(matchesSearch(C134, '034', 'MAMO')).toBe(false);
  });

  it('A01 matches A01 only, not 001 nor 010', () => {
    const a01 = card('A01', { en: 'Relic' });
    const c001 = card('001', { en: 'First' });
    const c010 = card('010', { en: 'Tenth' });
    for (const query of ['A01', 'DEMO1-A01']) {
      expect(matchesSearch(a01, query, 'DEMO1')).toBe(true);
      expect(matchesSearch(c001, query, 'DEMO1')).toBe(false);
      expect(matchesSearch(c010, query, 'DEMO1')).toBe(false);
    }
  });

  it('a query stripped of its leading letters matches by equality only', () => {
    expect(matchesSearch(C134, 'FR34', 'MAMO')).toBe(false);
    expect(matchesSearch(C034, 'FR03', 'MAMO')).toBe(false);
  });

  it('the set code alone matches no number', () => {
    expect(matchesSearch(C034, 'MAMO', 'MAMO')).toBe(false);
  });
});
