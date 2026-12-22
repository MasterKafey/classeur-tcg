import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiFetch } from '../../api/client';
import type { operations } from '../../api/schema';
import type { SetDetail } from '../../api/types';
import { adminGameUrl } from './adminUrls';

export type SetPricing = operations['get_api_admin_pricing_set']['responses'][200]['content']['application/json'];
export type PricingPrinting = SetPricing['printings'][number];
export interface ExpansionProduct {
  productId: number;
  name: string;
}

const KEY = ['admin-set-pricing'];

/** Le jeu de l'extension, nécessaire à la liste des produits. */
export function useSetGame(setId: string) {
  return useQuery({
    queryKey: ['admin-set-detail', setId],
    queryFn: () => apiFetch<SetDetail>(`/api/catalog/sets/${encodeURIComponent(setId)}`),
  });
}

export function useSetPricing(setId: string) {
  return useQuery({
    queryKey: [...KEY, setId],
    queryFn: () => apiFetch<SetPricing>(`/api/admin/pricing/sets/${encodeURIComponent(setId)}`),
  });
}

export function useExpansionProducts(game: string | undefined, expansionId: number | undefined) {
  return useQuery({
    queryKey: ['admin-expansion-products', game, expansionId],
    queryFn: () =>
      apiFetch<ExpansionProduct[]>(
        `${adminGameUrl('pricing', game)}/expansions/${expansionId}/products`,
      ),
    enabled: game !== undefined && expansionId !== undefined,
  });
}

/** Chaque action recharge la page, qu'elle réussisse ou non. */
export function usePricingActions(setId: string) {
  const queryClient = useQueryClient();
  const settled = { onSettled: () => queryClient.invalidateQueries({ queryKey: KEY }) };
  const base = `/api/admin/pricing`;
  return {
    link: useMutation({
      mutationFn: (expansionId: number) =>
        apiFetch<void>(`${base}/sets/${setId}/expansion`, { method: 'PUT', body: { expansionId } }),
      ...settled,
    }),
    unlink: useMutation({
      mutationFn: () => apiFetch<void>(`${base}/sets/${setId}/expansion`, { method: 'DELETE' }),
      ...settled,
    }),
    fix: useMutation({
      mutationFn: ({ printingId, productId }: { printingId: string; productId: number }) =>
        apiFetch<void>(`${base}/printings/${printingId}/mapping`, {
          method: 'PUT',
          body: { productId, variant: 'normal' },
        }),
      ...settled,
    }),
    remove: useMutation({
      mutationFn: (printingId: string) => apiFetch<void>(`${base}/printings/${printingId}/mapping`, { method: 'DELETE' }),
      ...settled,
    }),
  };
}
