import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiFetch } from '../../api/client';
import type { components } from '../../api/schema';
import { adminGameUrl, gameSetsUrl } from './adminUrls';
import { SEARCH_DEBOUNCE_MS, useDebounced } from '../catalog/useSetSearch';

export type AdminSet = components['schemas']['AdminSetResponse'];

export const MIN_QUERY_LENGTH = 2;

const KEY = ['admin-sets'];

/** Liste d'administration : la recherche part après 300 ms et seulement à partir de 2 caractères. */
export function useAdminSets(game: string | undefined, search: string) {
  const trimmed = useDebounced(search.trim(), SEARCH_DEBOUNCE_MS);
  const q = trimmed.length >= MIN_QUERY_LENGTH ? trimmed : '';
  return useQuery({
    queryKey: [...KEY, game, q],
    enabled: game !== undefined,
    queryFn: () =>
      apiFetch<AdminSet[]>(`${gameSetsUrl(game)}${q ? `?q=${encodeURIComponent(q)}` : ''}`),
    placeholderData: keepPreviousData,
  });
}

/** Actions de file (202) et activation (204) ; la liste est rechargée dans tous les cas. */
export function useCatalogActions(game: string | undefined) {
  const queryClient = useQueryClient();
  const settled = { onSettled: () => queryClient.invalidateQueries({ queryKey: KEY }) };
  return {
    syncGame: useMutation({
      mutationFn: () => apiFetch<void>(`${adminGameUrl('catalog', game)}/sync`, { method: 'POST' }),
      ...settled,
    }),
    refreshPrices: useMutation({
      mutationFn: () => apiFetch<void>(`${adminGameUrl('pricing', game)}/refresh`, { method: 'POST' }),
      ...settled,
    }),
    syncSet: useMutation({
      mutationFn: (id: string) => apiFetch<void>(`/api/admin/catalog/sets/${id}/sync`, { method: 'POST' }),
      ...settled,
    }),
    setEnabled: useMutation({
      mutationFn: ({ id, enabled }: { id: string; enabled: boolean }) =>
        apiFetch<void>(`/api/admin/catalog/sets/${id}/enabled`, { method: 'POST', body: { enabled } }),
      ...settled,
    }),
  };
}
