import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { apiFetch } from '../../api/client';
import type { FollowedSet, SetStatus } from '../../api/types';
import { PROGRESS_KEY } from '../binder/useCollectionMutations';

export const FOLLOWED_SETS_KEY = ['followed-sets'] as const;
export const POLL_INTERVAL_MS = 5000;

const PENDING: SetStatus[] = ['queued', 'syncing'];

/** Statuts dont le chargement est en cours : la liste est réinterrogée tant qu'il en reste. */
export function isPending(status: SetStatus): boolean {
  return PENDING.includes(status);
}

/** Extensions suivies, réinterrogées toutes les 5 s tant qu'une d'elles est en file ou en synchronisation. */
export function useFollowedSets() {
  return useQuery({
    queryKey: FOLLOWED_SETS_KEY,
    queryFn: () => apiFetch<FollowedSet[]>('/api/collection/followed-sets'),
    refetchInterval: (query) => (query.state.data?.some((set) => isPending(set.status)) ? POLL_INTERVAL_MS : false),
  });
}

/** Suivre / ne plus suivre : la liste des extensions suivies, les résultats de recherche et la progression sont rechargés. */
export function useToggleFollow() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ setId, follow }: { setId: string; follow: boolean }) =>
      follow
        ? apiFetch('/api/collection/followed-sets', { method: 'POST', body: { setId } })
        : apiFetch(`/api/collection/followed-sets/${encodeURIComponent(setId)}`, { method: 'DELETE' }),
    onSettled: () =>
      Promise.all([
        queryClient.invalidateQueries({ queryKey: FOLLOWED_SETS_KEY }),
        queryClient.invalidateQueries({ queryKey: ['catalog-sets'] }),
        queryClient.invalidateQueries({ queryKey: PROGRESS_KEY }),
      ]),
  });
}
