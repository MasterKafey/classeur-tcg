import { useQuery } from '@tanstack/react-query';
import { apiFetch } from '../../api/client';
import type { CollectionValue, SetValue, ValuePoint } from '../../api/types';
import { PROGRESS_KEY } from '../binder/useCollectionMutations';

/** Days of value history drawn on the dashboard. */
export const VALUE_HISTORY_DAYS = 90;

// Nested under PROGRESS_KEY: every collection write and follow change, which invalidates the progress, reloads them too.
export const COLLECTION_VALUE_KEY = [...PROGRESS_KEY, 'value'] as const;
export const VALUE_HISTORY_KEY = [...PROGRESS_KEY, 'value-history', VALUE_HISTORY_DAYS] as const;

/** Valeur de la collection (quantités × prix tendance), totale et par extension. */
export function useCollectionValue() {
  return useQuery({
    queryKey: COLLECTION_VALUE_KEY,
    queryFn: () => apiFetch<CollectionValue>('/api/collection/value'),
  });
}

/** Valeur jour par jour des possessions actuelles, croissante. */
export function useValueHistory() {
  return useQuery({
    queryKey: VALUE_HISTORY_KEY,
    queryFn: () => apiFetch<ValuePoint[]>(`/api/collection/value/history?days=${VALUE_HISTORY_DAYS}`),
  });
}

/** Valeur indexée par extension. */
export function valueBySet(value: CollectionValue | undefined): Map<string, SetValue> {
  return new Map((value?.sets ?? []).map((entry) => [entry.setId, entry]));
}
