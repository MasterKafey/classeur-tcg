import { useEffect, useState } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { apiFetch } from '../../api/client';
import type { QuickEntryResult } from '../../api/types';

/** Délai entre la dernière frappe et la demande d'aperçu. */
export const PREVIEW_DELAY_MS = 300;

function useDebounced<T>(value: T, delay: number): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const timer = setTimeout(() => setDebounced(value), delay);
    return () => clearTimeout(timer);
  }, [value, delay]);
  return debounced;
}

/**
 * Aperçu d'une saisie rapide : le serveur l'analyse (aucune règle de jeu côté interface), 300 ms après la dernière
 * frappe. Le dernier aperçu reste affiché pendant l'attente du suivant ; un texte vide n'a pas d'aperçu. `stale` signale
 * un aperçu qui ne correspond pas encore au texte (frappe pas encore analysée ou demande en cours).
 */
export function useQuickEntryPreview(setId: string, text: string) {
  const debounced = useDebounced(text, PREVIEW_DELAY_MS);
  const query = useQuery({
    queryKey: ['quick-entry-preview', setId, debounced],
    queryFn: () =>
      apiFetch<QuickEntryResult>(`/api/catalog/sets/${encodeURIComponent(setId)}/quick-entry`, {
        method: 'POST',
        body: { text: debounced },
      }),
    enabled: debounced.trim() !== '',
    placeholderData: keepPreviousData,
    retry: false,
    staleTime: Infinity,
  });
  const empty = text.trim() === '';
  const stale = !empty && (debounced !== text || query.isFetching);
  return { data: empty ? undefined : query.data, error: empty ? null : query.error, stale };
}
