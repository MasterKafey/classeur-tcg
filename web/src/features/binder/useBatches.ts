import { useQuery } from '@tanstack/react-query';
import { apiFetch } from '../../api/client';
import type { BatchView } from '../../api/types';

export const BATCHES_KEY = ['batches'] as const;

/** Nombre de lots montrés dans l'historique de l'ajout rapide. */
export const HISTORY_SIZE = 8;

/** Derniers lots de l'utilisateur, du plus récent au plus ancien. */
export function useBatches() {
  return useQuery({
    queryKey: BATCHES_KEY,
    queryFn: () => apiFetch<BatchView[]>(`/api/collection/batches?limit=${HISTORY_SIZE}`),
  });
}
