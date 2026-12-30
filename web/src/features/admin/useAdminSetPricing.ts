import { useMutation, useQueries, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiFetch } from '../../api/client';
import type { operations } from '../../api/schema';
import type { SetDetail } from '../../api/types';
import { adminGameUrl } from './adminUrls';

export type SetPricing = operations['get_api_admin_pricing_set']['responses'][200]['content']['application/json'];
export type PricingPrinting = SetPricing['printings'][number];
export type PricingEdition = SetPricing['editions'][number];
export type ExpansionCandidate = SetPricing['candidates'][number];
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

function expansionProductsQuery(game: string | undefined, expansionId: number | undefined) {
  return {
    queryKey: ['admin-expansion-products', game, expansionId],
    queryFn: () =>
      apiFetch<ExpansionProduct[]>(
        `${adminGameUrl('pricing', game)}/expansions/${expansionId}/products`,
      ),
    enabled: game !== undefined && expansionId !== undefined,
  };
}

export function useExpansionProducts(game: string | undefined, expansionId: number | undefined) {
  return useQuery(expansionProductsQuery(game, expansionId));
}

/** The products of several expansions (one per separate edition), in the order of the given identifiers. */
export function useExpansionProductLists(game: string | undefined, expansionIds: number[]) {
  return useQueries({ queries: expansionIds.map((id) => expansionProductsQuery(game, id)) });
}

/** Chaque action recharge la page, qu'elle réussisse ou non. */
export function usePricingActions(setId: string) {
  const queryClient = useQueryClient();
  const settled = { onSettled: () => queryClient.invalidateQueries({ queryKey: KEY }) };
  const base = `/api/admin/pricing`;
  return {
    /** Without edition, the link of the main group; with one, the link of that edition only. */
    link: useMutation({
      mutationFn: ({ expansionId, edition }: { expansionId: number; edition?: string }) =>
        apiFetch<void>(`${base}/sets/${setId}/expansion`, {
          method: 'PUT',
          body: edition === undefined ? { expansionId } : { expansionId, edition },
        }),
      ...settled,
    }),
    unlink: useMutation({
      mutationFn: (edition?: string) =>
        apiFetch<void>(
          `${base}/sets/${setId}/expansion${edition === undefined ? '' : `?edition=${encodeURIComponent(edition)}`}`,
          { method: 'DELETE' },
        ),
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
