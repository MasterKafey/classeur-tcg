import type { CatalogCard, SetDetail } from '../../api/types';

/** Édition française propre d'une extension (LDD pour LOB) : son code, sans la lettre de langue, et son nombre de cartes. */
export type FrenchNumbering = NonNullable<SetDetail['frenchEdition']>;

/**
 * Numérotation française à appliquer au classeur : seulement pour une collection en français (langue des cartes) et une
 * extension imprimée en France avec sa propre liste (premières éditions européennes de Yu-Gi-Oh!), sinon null.
 */
export function frenchNumbering(set: Pick<SetDetail, 'frenchEdition'>, language: string | undefined): FrenchNumbering | null {
  return language === 'fr' ? set.frenchEdition : null;
}

/** La carte manque-t-elle à l'édition française appliquée ? (Jamais sans numérotation française.) */
export function isAbsentFromFrenchEdition(card: Pick<CatalogCard, 'frenchNumber'>, french: FrenchNumbering | null): boolean {
  return french !== null && card.frenchNumber === null;
}

const naturally = new Intl.Collator('fr', { numeric: true }).compare;

/** Cartes par numéro français (ordre naturel), puis celles absentes de l'édition française, dans l'ordre de l'extension. */
export function inFrenchOrder(cards: CatalogCard[]): CatalogCard[] {
  const inEdition = cards.filter((card) => card.frenchNumber !== null);
  inEdition.sort((a, b) => naturally(a.frenchNumber ?? '', b.frenchNumber ?? ''));
  return [...inEdition, ...cards.filter((card) => card.frenchNumber === null)];
}
