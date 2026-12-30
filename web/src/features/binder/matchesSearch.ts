import type { CatalogCard } from '../../api/types';

const compact = (text: string): string => text.toLowerCase().replace(/\s+/g, '');

/** Zéros de tête retirés, après une lettre éventuelle : « 034 » → « 34 », « y035 » → « y35 » (le dernier chiffre reste). */
const withoutLeadingZeros = (text: string): string => text.replace(/^([a-z]?)0+(?=\d)/, '$1');

/**
 * Une carte correspond-elle à la recherche ? Aucune règle de jeu : on retire le code de l'extension en tête, puis la
 * requête doit être contenue dans le numéro (ou lui être égale aux zéros de tête près), ou bien, privée de 1 ou 2
 * lettres en tête (un préfixe de langue, quel qu'il soit), lui être égale ; sinon on cherche la requête dans les noms
 * de la carte, toutes langues confondues.
 * « L5DD-FRY35 », « FRY35 » trouvent Y35 ; « MAMO-FR034 », « FR034 », « 034 », « 34 » trouvent 034.
 * Avec le code de l'édition française (numérotation française appliquée), le numéro français compte aussi :
 * « LDD-F002 », « F002 », « f2 » trouvent la carte imprimée LDD-F002, et seulement elle (pas LOB-002).
 */
export function matchesSearch(card: CatalogCard, query: string, setCode: string, frenchCode?: string): boolean {
  const raw = query.trim().toLowerCase();
  if (raw === '') {
    return true;
  }

  // Numérotation française appliquée : « F002 » (ou « LDD-F002 ») est un numéro français, jamais LOB-002.
  if (frenchCode !== undefined && /^f\d/.test(withoutCode(compact(query), compact(frenchCode)))) {
    return onFrenchNumber(card, query, frenchCode) || Object.values(card.names).some((name) => name.toLowerCase().includes(raw));
  }

  const code = compact(setCode);
  let q = compact(query);
  if (code !== '' && q.startsWith(code)) {
    q = q.slice(code.length).replace(/^-/, '');
  }

  const number = card.number.toLowerCase();
  // La requête entière : contenue dans le numéro, ou égale sans les zéros de tête (« 34 », « y035 »).
  let onNumber = q !== '' && (number.includes(q) || withoutLeadingZeros(number) === withoutLeadingZeros(q));
  // Privée de 1 ou 2 lettres en tête (« FR034 » → « 034 ») : égalité stricte seulement, sinon « A01 » → « 01 »
  // trouverait aussi 001 et 010.
  const leadingLetters = /^[a-z]{1,2}/.exec(q)?.[0].length ?? 0;
  for (let drop = 1; drop <= leadingLetters && !onNumber; drop++) {
    onNumber = q.slice(drop) === number;
  }

  return onNumber || onFrenchNumber(card, query, frenchCode) || Object.values(card.names).some((name) => name.toLowerCase().includes(raw));
}

/** Le numéro français de la carte (« F002 »), code français en tête facultatif, aux zéros de tête près. */
function onFrenchNumber(card: CatalogCard, query: string, frenchCode: string | undefined): boolean {
  if (frenchCode === undefined || card.frenchNumber === null) {
    return false;
  }
  const q = withoutCode(compact(query), compact(frenchCode));
  return q !== '' && withoutLeadingZeros(q) === withoutLeadingZeros(card.frenchNumber.toLowerCase());
}

/** La requête sans le code d'extension en tête (« ldd-f002 » → « f002 »). */
function withoutCode(q: string, code: string): string {
  return code !== '' && q.startsWith(code) ? q.slice(code.length).replace(/^-/, '') : q;
}
