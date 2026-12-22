import { describe, expect, it } from 'vitest';
import { gameSetsUrl } from './adminUrls';

describe('gameSetsUrl', () => {
  it('construit l’adresse des extensions d’un jeu', () => {
    expect(gameSetsUrl('yugioh')).toBe('/api/admin/catalog/games/yugioh/sets');
  });

  it('encode le code du jeu', () => {
    expect(gameSetsUrl('a b/c')).toBe('/api/admin/catalog/games/a%20b%2Fc/sets');
  });
});
