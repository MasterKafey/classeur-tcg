import { useQuery } from '@tanstack/react-query';
import { apiFetch } from '../../api/client';
import type { Showcase } from '../../api/types';
import { PROGRESS_KEY } from '../binder/useCollectionMutations';

// Nested under PROGRESS_KEY: every collection write, which invalidates the progress, reloads it too.
export const SHOWCASE_KEY = [...PROGRESS_KEY, 'showcase'] as const;

/** Les trois plus belles cartes de l'utilisateur, la meilleure d'abord. */
export function useShowcase() {
  return useQuery({
    queryKey: SHOWCASE_KEY,
    queryFn: () => apiFetch<Showcase>('/api/collection/showcase'),
  });
}
