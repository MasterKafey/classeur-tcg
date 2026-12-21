import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiFetch } from '../../api/client';
import type { components } from '../../api/schema';
import type { CardLanguage } from '../../api/types';

export type MyNameCorrection = components['schemas']['NameCorrectionResponse'];

export const MY_CORRECTIONS_KEY = ['me', 'name-corrections'];

/** Mes propositions de noms, toutes cartes confondues (mises en cache : l'envoi d'une proposition les recharge). */
export function useMyNameCorrections() {
  return useQuery({
    queryKey: MY_CORRECTIONS_KEY,
    queryFn: () => apiFetch<MyNameCorrection[]>('/api/me/name-corrections'),
    // Pas de rechargement à chaque ouverture du zoom.
    staleTime: 60_000,
  });
}

/** Propose un nom pour une carte dans une langue ; recharge mes propositions une fois envoyée. */
export function useProposeName(cardId: string) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (input: { language: CardLanguage; name: string }) =>
      apiFetch<{ id: string }>(`/api/catalog/cards/${cardId}/name-corrections`, { method: 'POST', body: input }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: MY_CORRECTIONS_KEY }),
  });
}
