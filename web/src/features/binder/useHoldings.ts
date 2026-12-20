import { useQuery } from '@tanstack/react-query';
import { apiFetch } from '../../api/client';
import type { Holding } from '../../api/types';

export const holdingsKey = (setId: string) => ['holdings', setId] as const;

/** Possessions de l'utilisateur dans une extension (quantités > 0), par version et langue. */
export function useHoldings(setId: string) {
  return useQuery({
    queryKey: holdingsKey(setId),
    queryFn: () => apiFetch<Holding[]>(`/api/collection/sets/${encodeURIComponent(setId)}/holdings`),
  });
}
