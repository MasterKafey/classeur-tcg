import type { CatalogCard } from '../../api/types';

const compact = (text: string): string => text.toLowerCase().replace(/\s+/g, '');

/** Zéros de tête retirés, après une lettre éventuelle : « 034 » → « 34 », « y035 » → « y35 » (le dernier chiffre reste). */
const withoutLeadingZeros = (text: string): string => text.replace(/^([a-z]?)0+(?=\d)/, '$1');

/**
 * Une carte correspond-elle à la recherche ? Aucune règle de jeu : on retire le code de l'extension en tête, puis on
 * essaie la requête telle quelle et privée de 1 ou 2 lettres en tête (un préfixe de langue, quel qu'il soit) contre le
 * numéro ; sinon on cherche la requête dans les noms de la carte, toutes langues confondues.
 * « L5DD-FRY35 », « FRY35 » trouvent Y35 ; « MAMO-FR034 », « FR034 », « 034 », « 34 » trouvent 034.
 */
export function matchesSearch(card: CatalogCard, query: string, setCode: string): boolean {
  const raw = query.trim().toLowerCase();
  if (raw === '') {
    return true;
  }

  const code = compact(setCode);
  let q = compact(query);
  if (code !== '' && q.startsWith(code)) {
    q = q.slice(code.length).replace(/^-/, '');
  }

  const candidates = [q];
  const leadingLetters = /^[a-z]{1,2}/.exec(q)?.[0].length ?? 0;
  for (let drop = 1; drop <= leadingLetters; drop++) {
    candidates.push(q.slice(drop));
  }

  const number = card.number.toLowerCase();
  const bareNumber = withoutLeadingZeros(number);
  const onNumber = candidates.some(
    (candidate) => candidate !== '' && (number.includes(candidate) || bareNumber === withoutLeadingZeros(candidate)),
  );

  return onNumber || Object.values(card.names).some((name) => name.toLowerCase().includes(raw));
}
