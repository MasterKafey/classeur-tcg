import { useMutation, useQueryClient } from '@tanstack/react-query';
import { apiFetch } from '../../api/client';
import type { SetSummary, YugipediaSet } from '../../api/types';

const path = (game: string) => `/api/catalog/games/${encodeURIComponent(game)}/yugipedia-sets`;

/** Cherche un code ou une page sur Yugipedia (à la demande : chaque recherche compte dans la limite horaire). */
export function useYugipediaLookUp(game: string) {
  return useMutation({
    mutationFn: (q: string) => apiFetch<YugipediaSet[]>(`${path(game)}?q=${encodeURIComponent(q)}`),
  });
}

/** Ajoute l'extension d'une liste Yugipedia ; ses cartes se chargent ensuite en tâche de fond. */
export function useAddYugipediaSet(game: string) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (reference: string) => apiFetch<SetSummary>(path(game), { method: 'POST', body: { reference } }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['catalog-sets'] }),
  });
}
