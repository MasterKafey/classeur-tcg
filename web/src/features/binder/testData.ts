import type { CatalogCard, Holding, SetDetail } from '../../api/types';

type Rarity = CatalogCard['printings'][number]['rarity'];

export const RARITIES = {
  C: { code: 'C', label: 'Commune', shortLabel: 'Commune', prestige: false, quickHint: 'c' },
  SR: { code: 'SR', label: 'Super Rare', shortLabel: 'Super', prestige: false, quickHint: 'super' },
  SCR: { code: 'SCR', label: 'Secret Rare', shortLabel: 'Secret', prestige: true, quickHint: 'sr' },
  GR: { code: 'GR', label: 'Ghost Rare', shortLabel: 'Ghost', prestige: true, quickHint: 'ghost' },
} satisfies Record<string, Rarity>;

/** Identifiant de version déterministe : numéro de carte + code de rareté. */
export const printingId = (number: string, rarity: string): string =>
  `0197c4e0-0000-7000-a000-${(number + rarity).padStart(12, '0').slice(-12)}`;

export function card(
  number: string,
  names: Record<string, string>,
  rarities: Rarity[] = [RARITIES.C],
  overrides: Partial<CatalogCard> = {},
): CatalogCard {
  return {
    id: `0197c4e0-0000-7000-9000-${number.padStart(12, '0')}`,
    number,
    names,
    attributes: { family: 'monster', tags: ['effect'] },
    imageUrl: `/api/catalog/images/yugioh/DEMO1/${number}.jpg`,
    frenchNumber: null,
    printings: rarities.map((rarity) => ({ id: printingId(number, rarity.code), rarity, finish: 'normal', imageUrl: null })),
    ...overrides,
  };
}

export function holding(number: string, rarity: string, quantity: number, language: Holding['language'] = 'fr'): Holding {
  return { printingId: printingId(number, rarity), language, quantity };
}

/**
 * 001 : C et SCR ; 002 : C, sans image ; 010 : GR (magie) ; A01 : C (famille inconnue du jeu).
 */
export const CARDS: CatalogCard[] = [
  card('001', { en: 'Mistwarden Sentinel', fr: 'Sentinelle Gardebrume' }, [RARITIES.C, RARITIES.SCR]),
  card('002', { en: 'Mistwarden Archer' }, [RARITIES.C], { imageUrl: null }),
  card('010', { en: 'Fogbound Drake', fr: 'Drake Embrumé' }, [RARITIES.GR], {
    attributes: { family: 'spell', tags: ['quick-play'] },
  }),
  card('A01', { en: 'Strange Relic' }, [RARITIES.C], { attributes: { family: 'relic' } }),
];

export const DETAIL: SetDetail = {
  id: '0197c4e0-0000-7000-8000-0000000demo1',
  game: 'yugioh',
  code: 'DEMO1',
  name: 'Brumes du Marais',
  releaseDate: '2026-01-16',
  declaredCardCount: 12,
  status: 'ready',
  regionalCodes: {},
  region: null,
  frenchEdition: null,
  cards: CARDS,
};

/**
 * Extension à édition française propre, comme LOB / LDD : LDD-F002 est la 004, la 002 est absente de l'édition française.
 * Ordre français : 001 (F001), 004 (F002), 003 (F003), puis 002 (absente).
 */
export const FRENCH_DETAIL: SetDetail = {
  ...DETAIL,
  id: '0197c4e0-0000-7000-8000-00000000lob1',
  code: 'LOB',
  name: 'La Légende du Dragon Blanc aux Yeux Bleus',
  regionalCodes: { fr: 'LDD' },
  frenchEdition: { code: 'LDD', cardCount: 3 },
  cards: [
    card('001', { en: 'Blue-Eyes White Dragon', fr: 'Dragon Blanc aux Yeux Bleus' }, [RARITIES.C], { frenchNumber: 'F001' }),
    card('002', { en: 'Hitotsu-Me Giant', fr: 'Géant Hitotsu-Me' }),
    card('003', { en: 'Dark Magician', fr: 'Magicien Sombre' }, [RARITIES.C], { frenchNumber: 'F003' }),
    card('004', { en: 'Skull Servant', fr: 'Serviteur Squelette' }, [RARITIES.C], { frenchNumber: 'F002' }),
  ],
};
