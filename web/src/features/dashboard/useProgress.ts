import { useQuery } from '@tanstack/react-query';
import { apiFetch } from '../../api/client';
import type { SetProgress } from '../../api/types';
import { PROGRESS_KEY } from '../binder/useCollectionMutations';

/** Progression des extensions suivies ; rechargée après chaque écriture de la collection et chaque suivi. */
export function useProgress() {
  return useQuery({
    queryKey: PROGRESS_KEY,
    queryFn: () => apiFetch<SetProgress[]>('/api/collection/progress'),
  });
}

/** Progression indexée par extension. */
export function progressBySet(progress: SetProgress[] | undefined): Map<string, SetProgress> {
  return new Map((progress ?? []).map((entry) => [entry.setId, entry]));
}
