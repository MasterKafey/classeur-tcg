import type { CatalogCard, Holding } from '../../api/types';
import { inFrenchOrder, isAbsentFromFrenchEdition, type FrenchNumbering } from './frenchEdition';
import { matchesSearch } from './matchesSearch';

export type Printing = CatalogCard['printings'][number];
export type Rarity = Printing['rarity'];

export const STATUS_FILTERS = ['all', 'owned', 'missing', 'duplicates'] as const;
export const GROUPINGS = ['card', 'version'] as const;
export const SORT_KEYS = ['number', 'quantity', 'name'] as const;
export type StatusFilter = (typeof STATUS_FILTERS)[number];
export type Grouping = (typeof GROUPINGS)[number];
export type SortKey = (typeof SORT_KEYS)[number];

export interface BinderPrefs {
  status: StatusFilter;
  /** Code de rareté, ou null pour toutes. */
  rarity: string | null;
  /** Valeur de `attributes.family`, ou null pour toutes. */
  family: string | null;
  group: Grouping;
  sort: SortKey;
  query: string;
}

export const DEFAULT_PREFS: BinderPrefs = { status: 'all', rarity: null, family: null, group: 'card', sort: 'number', query: '' };

/**
 * Un emplacement du classeur : une carte (vue par carte) ou une version (vue par version).
 * `printing` est la version montrée (null si la carte n'a aucune version) ; `quantity` et `duplicates` portent sur la
 * carte entière en vue par carte sans filtre de rareté, sinon sur la version (ou les versions de la rareté filtrée).
 */
export interface BinderItem {
  card: CatalogCard;
  printing: Printing | null;
  quantity: number;
  duplicates: number;
}

export interface RarityCount extends Rarity {
  /** Cartes possédées dans cette rareté. */
  owned: number;
  /** Cartes de l'extension qui existent dans cette rareté. */
  available: number;
}

export interface BinderView {
  items: BinderItem[];
  /** Compteurs des statuts, sur les éléments filtrés par rareté, famille et recherche. */
  statusCounts: Record<StatusFilter, number>;
  /** Raretés de l'extension, de la plus courante à la plus rare, comptées sur toute l'extension. */
  rarities: RarityCount[];
}

export interface BinderSummary {
  cardCount: number;
  ownedCards: number;
  copies: number;
  /** Somme, carte par carte, de max(exemplaires − 1, 0), comme le tableau de bord. */
  duplicates: number;
}

/** Seules les images servies par notre API (chemin même origine) sont affichées, jamais une URL externe. */
export function isApiImage(url: string | null): url is string {
  return url !== null && url.startsWith('/api/') && !url.startsWith('//');
}

/** Clé d'un élément du classeur (carte, et version en vue par version). */
export const itemKey = (item: Pick<BinderItem, 'card' | 'printing'>): string => `${item.card.id}:${item.printing?.id ?? ''}`;

/** Code de rareté utilisable dans un nom de classe CSS (`fx-<CODE>`, `r-<CODE>`). */
export function rarityClass(code: string): string {
  return code.replace(/[^A-Za-z0-9_-]/g, '');
}

/** Quantité par version, toutes langues confondues. */
export function quantitiesByPrinting(holdings: Holding[]): Map<string, number> {
  const quantities = new Map<string, number>();
  for (const { printingId, quantity } of holdings) {
    quantities.set(printingId, (quantities.get(printingId) ?? 0) + quantity);
  }
  return quantities;
}

/** Nom dans la langue des cartes de l'utilisateur, sinon en anglais, sinon le numéro. */
export function cardName(card: Pick<CatalogCard, 'names' | 'number'>, language: string | undefined): string {
  return (language ? card.names[language] : undefined) ?? card.names.en ?? card.number;
}

/**
 * Ordre des raretés de l'extension. L'API trie les versions de chaque carte de la plus courante à la plus rare, sans
 * donner de rang : on fusionne ces listes, chaque rareté nouvelle allant juste avant la rareté connue qui la suit sur la
 * même carte, sinon juste après la dernière rareté connue qui la précède, sinon à la fin.
 */
export function rarityOrder(cards: CatalogCard[]): Rarity[] {
  const order: Rarity[] = [];
  const indexOf = (code: string) => order.findIndex((rarity) => rarity.code === code);
  for (const card of cards) {
    const rarities = card.printings.map((printing) => printing.rarity);
    rarities.forEach((rarity, position) => {
      if (indexOf(rarity.code) !== -1) {
        return;
      }
      const next = rarities.slice(position + 1).find((other) => indexOf(other.code) !== -1);
      if (next) {
        order.splice(indexOf(next.code), 0, rarity);
        return;
      }
      const previous = rarities.slice(0, position).reverse().find((other) => indexOf(other.code) !== -1);
      order.splice(previous ? indexOf(previous.code) + 1 : order.length, 0, rarity);
    });
  }
  return order;
}

/** Valeurs de `attributes.family` présentes, dans l'ordre d'apparition. */
export function families(cards: CatalogCard[]): string[] {
  const found = new Set<string>();
  for (const card of cards) {
    const family = card.attributes.family;
    if (typeof family === 'string') {
      found.add(family);
    }
  }
  return [...found];
}

/**
 * En numérotation française, la complétion porte sur les cartes de l'édition française (comme la progression de l'API) ;
 * les exemplaires et les doubles comptent toujours toutes les cartes.
 */
export function summarize(cards: CatalogCard[], holdings: Holding[], french: FrenchNumbering | null = null): BinderSummary {
  const quantities = quantitiesByPrinting(holdings);
  const counted = (card: CatalogCard) => !isAbsentFromFrenchEdition(card, french);
  const summary: BinderSummary = { cardCount: cards.filter(counted).length, ownedCards: 0, copies: 0, duplicates: 0 };
  for (const card of cards) {
    const copies = card.printings.reduce((sum, printing) => sum + (quantities.get(printing.id) ?? 0), 0);
    summary.copies += copies;
    if (copies > 0 && counted(card)) {
      summary.ownedCards += 1;
    }
    if (copies > 0) {
      summary.duplicates += copies - 1;
    }
  }
  return summary;
}

/** Une carte absente de l'édition française appliquée n'est pas à compléter : jamais « manquante ». */
const keepsStatus = (item: BinderItem, status: StatusFilter, french: FrenchNumbering | null): boolean =>
  status === 'all' ||
  (status === 'owned' && item.quantity > 0) ||
  (status === 'missing' && item.quantity === 0 && !isAbsentFromFrenchEdition(item.card, french)) ||
  (status === 'duplicates' && item.duplicates > 0);

interface Context {
  setCode: string;
  language: string | undefined;
  /** Numérotation française appliquée (voir frenchNumbering) : ordre et recherche par numéro français. */
  french?: FrenchNumbering | null;
}

/**
 * Éléments à afficher selon les préférences, avec les compteurs des statuts et des raretés.
 * Les cartes arrivent triées par numéro (ordre naturel) et leurs versions par rareté : le tri « numéro » garde cet ordre,
 * ou, en numérotation française, l'ordre des numéros français, les cartes absentes de l'édition française à la fin.
 */
export function buildItems(cards: CatalogCard[], holdings: Holding[], prefs: BinderPrefs, context: Context): BinderView {
  const french = context.french ?? null;
  const quantities = quantitiesByPrinting(holdings);
  const qty = (printing: Printing) => quantities.get(printing.id) ?? 0;
  const position = new Map<BinderItem, number>();
  const candidates: BinderItem[] = [];
  const push = (item: BinderItem) => {
    position.set(item, candidates.length);
    candidates.push(item);
  };

  for (const card of french ? inFrenchOrder(cards) : cards) {
    if (prefs.family !== null && card.attributes.family !== prefs.family) {
      continue;
    }
    if (!matchesSearch(card, prefs.query, context.setCode, french?.code)) {
      continue;
    }
    const printings = prefs.rarity === null ? card.printings : card.printings.filter((p) => p.rarity.code === prefs.rarity);
    if (printings.length === 0) {
      if (prefs.rarity === null) {
        push({ card, printing: null, quantity: 0, duplicates: 0 });
      }
      continue;
    }
    if (prefs.group === 'version') {
      for (const printing of printings) {
        push({ card, printing, quantity: qty(printing), duplicates: Math.max(qty(printing) - 1, 0) });
      }
      continue;
    }
    const quantity = printings.reduce((sum, printing) => sum + qty(printing), 0);
    // Version montrée : la plus rare possédée, sinon la plus courante.
    const shown = printings.filter((printing) => qty(printing) > 0).at(-1) ?? printings[0];
    push({ card, printing: shown, quantity, duplicates: Math.max(quantity - 1, 0) });
  }

  const statusCounts = Object.fromEntries(
    STATUS_FILTERS.map((status) => [status, candidates.filter((item) => keepsStatus(item, status, french)).length]),
  ) as Record<StatusFilter, number>;

  const byNumber = (a: BinderItem, b: BinderItem) => (position.get(a) ?? 0) - (position.get(b) ?? 0);
  const compare: Record<SortKey, (a: BinderItem, b: BinderItem) => number> = {
    number: byNumber,
    quantity: (a, b) => b.quantity - a.quantity || byNumber(a, b),
    name: (a, b) =>
      cardName(a.card, context.language).localeCompare(cardName(b.card, context.language), 'fr') || byNumber(a, b),
  };
  const items = candidates.filter((item) => keepsStatus(item, prefs.status, french)).sort(compare[prefs.sort]);

  const rarities = rarityOrder(cards).map((rarity) => {
    const withRarity = cards
      .map((card) => card.printings.filter((printing) => printing.rarity.code === rarity.code))
      .filter((printings) => printings.length > 0);
    return {
      ...rarity,
      available: withRarity.length,
      owned: withRarity.filter((printings) => printings.some((printing) => qty(printing) > 0)).length,
    };
  });

  return { items, statusCounts, rarities };
}

const PREFS_KEY = 'classeur.binder.prefs';
type StoredPrefs = Partial<Pick<BinderPrefs, 'status' | 'group' | 'sort'>>;

const isOneOf = <T extends string>(values: readonly T[], value: unknown): value is T =>
  typeof value === 'string' && (values as readonly string[]).includes(value);

/**
 * Préférences gardées d'une visite à l'autre : statut, regroupement et tri, communs à toutes les extensions (la rareté,
 * la famille et la recherche dépendent de l'extension). Un stockage indisponible ou corrompu donne les valeurs par défaut.
 */
export function readStoredPrefs(): StoredPrefs {
  let stored: unknown;
  try {
    stored = JSON.parse(localStorage.getItem(PREFS_KEY) ?? '{}');
  } catch {
    return {};
  }
  if (typeof stored !== 'object' || stored === null) {
    return {};
  }
  const { status, group, sort } = stored as Record<string, unknown>;
  const prefs: StoredPrefs = {};
  if (isOneOf(STATUS_FILTERS, status)) {
    prefs.status = status;
  }
  if (isOneOf(GROUPINGS, group)) {
    prefs.group = group;
  }
  if (isOneOf(SORT_KEYS, sort)) {
    prefs.sort = sort;
  }
  return prefs;
}

export function storePrefs({ status, group, sort }: BinderPrefs): void {
  try {
    localStorage.setItem(PREFS_KEY, JSON.stringify({ status, group, sort }));
  } catch {
    // Stockage indisponible (navigation privée, quota) : les préférences valent pour cette visite seulement.
  }
}
