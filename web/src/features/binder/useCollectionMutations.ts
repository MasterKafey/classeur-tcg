import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { apiFetch } from '../../api/client';
import { errorText } from '../../api/errors';
import type { BatchView, CardLanguage } from '../../api/types';
import { useToast } from '../../components/toast';
import { BATCHES_KEY } from './useBatches';
import { holdingsKey } from './useHoldings';

/** Progression des extensions suivies (tableau de bord). */
export const PROGRESS_KEY = ['progress'] as const;

/**
 * Identifiant d'une action d'écriture, pour l'idempotence : un par action de l'utilisateur, renvoyé tel quel quand
 * on relance la même action.
 */
export function newClientRequestId(): string {
  return crypto.randomUUID();
}

export interface QuickEntryInput {
  setId: string;
  language: CardLanguage;
  text: string;
  clientRequestId: string;
}

export interface AdjustmentInput {
  /** Extension de la version, pour recharger ses possessions. */
  setId: string;
  printingId: string;
  language: CardLanguage;
  delta: number;
  clientRequestId: string;
}

export interface UndoInput {
  batchId: string;
  /** Extension du lot annulé, `null` si inconnue : toutes les possessions chargées sont alors rechargées. */
  setId: string | null;
}

/**
 * Écritures de la collection. Chacune, réussie ou non (une erreur réseau peut cacher une écriture faite), recharge
 * les possessions de l'extension, l'historique des lots et la progression.
 */
export function useCollectionMutations() {
  const queryClient = useQueryClient();
  const refresh = (setId: string | null) =>
    Promise.all([
      queryClient.invalidateQueries({ queryKey: setId === null ? ['holdings'] : holdingsKey(setId) }),
      queryClient.invalidateQueries({ queryKey: BATCHES_KEY }),
      queryClient.invalidateQueries({ queryKey: PROGRESS_KEY }),
    ]);

  const recordQuickEntry = useMutation({
    mutationFn: ({ setId, language, text, clientRequestId }: QuickEntryInput) =>
      apiFetch<BatchView>('/api/collection/quick-entries', {
        method: 'POST',
        body: { setId, language, text, clientRequestId },
      }),
    onSettled: (_batch, _error, input) => refresh(input.setId),
  });

  const adjust = useMutation({
    mutationFn: ({ printingId, language, delta, clientRequestId }: AdjustmentInput) =>
      apiFetch<BatchView>('/api/collection/adjustments', {
        method: 'POST',
        body: { printingId, language, delta, clientRequestId },
      }),
    onSettled: (_batch, _error, input) => refresh(input.setId),
  });

  const undo = useMutation({
    mutationFn: ({ batchId }: UndoInput) =>
      apiFetch<BatchView>(`/api/collection/batches/${encodeURIComponent(batchId)}/undo`, { method: 'POST' }),
    onSettled: (_batch, _error, input) => refresh(input.setId),
  });

  return { recordQuickEntry, adjust, undo };
}

/** Annulation d'un lot avec sa notification (réussite ou erreur traduite), pour l'historique et les notifications. */
export function useUndoBatch() {
  const { t } = useTranslation();
  const toast = useToast();
  const { undo } = useCollectionMutations();

  async function undoBatch(batch: Pick<BatchView, 'id' | 'set'>): Promise<void> {
    try {
      await undo.mutateAsync({ batchId: batch.id, setId: batch.set?.id ?? null });
      toast({ message: t('collection.undone') });
    } catch (error) {
      toast({ message: errorText(t, error), tone: 'error' });
    }
  }

  return { undoBatch, pending: undo.isPending, pendingId: undo.isPending ? undo.variables.batchId : undefined };
}
