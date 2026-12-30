import { useEffect, useState } from 'react';
import { keepPreviousData, useInfiniteQuery, useQuery } from '@tanstack/react-query';
import { apiFetch, apiFetchWithHeaders } from '../../api/client';
import type { Game, SetSummary } from '../../api/types';

export const SEARCH_DEBOUNCE_MS = 300;

/** Valeur recopiée après `delay` ms sans changement. */
export function useDebounced<T>(value: T, delay: number): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const timer = setTimeout(() => setDebounced(value), delay);
    return () => clearTimeout(timer);
  }, [value, delay]);
  return debounced;
}

export function useGames() {
  return useQuery({
    queryKey: ['catalog-games'],
    queryFn: () => apiFetch<Game[]>('/api/catalog/games'),
    staleTime: Infinity,
  });
}

interface SetPage {
  sets: SetSummary[];
  hasMore: boolean;
}

/**
 * Recherche d'extensions d'un jeu, page par page ; sans texte (ou moins de 2 caractères, `searching` faux),
 * l'API liste toutes les extensions, les plus récentes d'abord.
 */
export function useSetSearch(game: string | undefined, search: string) {
  const q = useDebounced(search.trim(), SEARCH_DEBOUNCE_MS);
  const query = useInfiniteQuery({
    queryKey: ['catalog-sets', game, q],
    queryFn: async ({ pageParam }): Promise<SetPage> => {
      const offset = pageParam > 0 ? `&offset=${pageParam}` : '';
      const { data, headers } = await apiFetchWithHeaders<SetSummary[]>(
        `/api/catalog/games/${encodeURIComponent(game ?? '')}/sets?q=${encodeURIComponent(q)}${offset}`,
      );
      return { sets: data, hasMore: headers.get('X-Has-More') === 'true' };
    },
    initialPageParam: 0,
    getNextPageParam: (last, pages) => (last.hasMore ? pages.reduce((count, page) => count + page.sets.length, 0) : undefined),
    enabled: game !== undefined,
    placeholderData: keepPreviousData,
  });
  // Une extension ajoutée entre deux pages décale la suivante : sans doublon.
  const sets = query.data && [...new Map(query.data.pages.flatMap((page) => page.sets).map((set) => [set.id, set])).values()];
  return { ...query, sets, searching: q.length >= 2 };
}
