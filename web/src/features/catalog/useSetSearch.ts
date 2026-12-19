import { useEffect, useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { apiFetch } from '../../api/client';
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

/** Recherche d'extensions d'un jeu ; sans texte (ou moins de 2 caractères), l'API renvoie les plus récentes. */
export function useSetSearch(game: string | undefined, search: string) {
  const q = useDebounced(search.trim(), SEARCH_DEBOUNCE_MS);
  return useQuery({
    queryKey: ['catalog-sets', game, q],
    queryFn: () =>
      apiFetch<SetSummary[]>(`/api/catalog/games/${encodeURIComponent(game ?? '')}/sets?q=${encodeURIComponent(q)}`),
    enabled: game !== undefined,
    placeholderData: keepPreviousData,
  });
}
