import { useQuery } from '@tanstack/react-query';
import { ApiError, apiFetch } from '../../api/client';
import type { PublicProfile, PublicSet } from '../../api/types';
import { PRICES_STALE_TIME, type SetPrices } from '../pricing/usePrices';

/**
 * A 404 (private, unknown or changed handle, set not shown) is final, and a 429 (rate limit) would only be hit again:
 * neither is retried.
 */
function retryUnlessNotFound(failureCount: number, error: Error): boolean {
  return !(error instanceof ApiError && (error.status === 404 || error.status === 429)) && failureCount < 3;
}

export function isNotFound(error: unknown): boolean {
  return error instanceof ApiError && error.status === 404;
}

/** Public profile of a handle: display name, card language and followed sets (read-only, no session needed). */
export function usePublicProfile(handle: string) {
  return useQuery({
    queryKey: ['public-profile', handle],
    queryFn: () => apiFetch<PublicProfile>(`/api/profiles/${encodeURIComponent(handle)}`),
    retry: retryUnlessNotFound,
  });
}

/** One set of a public profile: its detail and the owner's holdings. */
export function usePublicSet(handle: string, setId: string) {
  return useQuery({
    queryKey: ['public-profile', handle, 'set', setId],
    queryFn: () => apiFetch<PublicSet>(`/api/profiles/${encodeURIComponent(handle)}/sets/${encodeURIComponent(setId)}`),
    retry: retryUnlessNotFound,
  });
}

/**
 * Dernière cote Cardmarket de chaque version d'une extension d'un profil public (lecture seule) : par version seulement,
 * jamais de total ni de valeur. Même 404 que l'extension quand elle n'est pas visible.
 */
export function usePublicSetPrices(handle: string, setId: string) {
  return useQuery({
    queryKey: ['public-profile', handle, 'set', setId, 'prices'],
    queryFn: () => apiFetch<SetPrices>(`/api/profiles/${encodeURIComponent(handle)}/sets/${encodeURIComponent(setId)}/prices`),
    retry: retryUnlessNotFound,
    staleTime: PRICES_STALE_TIME,
  });
}
