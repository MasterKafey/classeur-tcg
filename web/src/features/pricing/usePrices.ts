import { useQuery } from '@tanstack/react-query';
import { apiFetch } from '../../api/client';
import type { components, paths } from '../../api/schema';
import type { CardLanguage } from '../../api/types';

export type PriceView = components['schemas']['PriceView'];
export type SetPrices = paths['/api/pricing/sets/{setId}/prices']['get']['responses'][200]['content']['application/json'];
export type PriceHistory = paths['/api/pricing/printings/{id}/history']['get']['responses'][200]['content']['application/json'];
export type PrintingLinks = paths['/api/catalog/printings/{id}/links']['get']['responses'][200]['content']['application/json'];

/** Les cotes changent une fois par jour : inutile de les redemander à chaque ouverture du zoom. */
export const PRICES_STALE_TIME = 10 * 60 * 1000;

export const setPricesKey = (setId: string) => ['pricing', 'set-prices', setId] as const;
export const priceHistoryKey = (printingId: string) => ['pricing', 'history', printingId] as const;
export const printingLinksKey = (printingId: string, language: CardLanguage) => ['catalog', 'printing-links', printingId, language] as const;

/** Dernière cote de chaque version cotée de l'extension. */
export function useSetPrices(setId: string) {
  return useQuery({
    queryKey: setPricesKey(setId),
    queryFn: () => apiFetch<SetPrices>(`/api/pricing/sets/${encodeURIComponent(setId)}/prices`),
    staleTime: PRICES_STALE_TIME,
  });
}

/** Dernière cote et historique (365 jours, croissant) d'une version. */
export function usePriceHistory(printingId: string) {
  return useQuery({
    queryKey: priceHistoryKey(printingId),
    queryFn: () => apiFetch<PriceHistory>(`/api/pricing/printings/${encodeURIComponent(printingId)}/history`),
    staleTime: PRICES_STALE_TIME,
  });
}

/** Liens Cardmarket et eBay d'une version, construits par l'API selon la langue des exemplaires. */
export function usePrintingLinks(printingId: string, language: CardLanguage) {
  return useQuery({
    queryKey: printingLinksKey(printingId, language),
    queryFn: () =>
      apiFetch<PrintingLinks>(
        `/api/catalog/printings/${encodeURIComponent(printingId)}/links?language=${encodeURIComponent(language)}`,
      ),
    staleTime: PRICES_STALE_TIME,
  });
}
