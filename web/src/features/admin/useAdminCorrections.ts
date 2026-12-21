import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiFetch } from '../../api/client';
import type { components } from '../../api/schema';

export type NameCorrection = components['schemas']['NameCorrectionResponse'];
export type CorrectionFilter = 'pending' | 'all';

export interface NameCorrectionPage {
  items: NameCorrection[];
  total: number;
  page: number;
  perPage: number;
}

const KEY = ['admin-corrections'];

export function useAdminCorrections(status: CorrectionFilter, page: number) {
  return useQuery({
    queryKey: [...KEY, status, page],
    queryFn: () =>
      apiFetch<NameCorrectionPage>(`/api/admin/catalog/name-corrections?status=${status}&page=${page}`),
  });
}

/** Accepte (le nom n'est envoyé que s'il a été modifié) ou refuse ; la liste est rechargée dans tous les cas. */
export function useDecideCorrection() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, action, name }: { id: string; action: 'accept' | 'reject'; name?: string }) =>
      apiFetch<void>(`/api/admin/catalog/name-corrections/${id}/${action}`, {
        method: 'POST',
        body: action === 'accept' ? (name === undefined ? {} : { name }) : undefined,
      }),
    onSettled: () => queryClient.invalidateQueries({ queryKey: KEY }),
  });
}
