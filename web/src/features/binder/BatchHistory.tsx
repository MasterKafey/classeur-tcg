import { useId } from 'react';
import { useTranslation } from 'react-i18next';
import { BusyButton } from '../../components/BusyButton';
import { errorText } from '../../api/errors';
import type { BatchView } from '../../api/types';
import { rarityClass } from './binderFilters';
import { FinishLabel } from './RarityChip';
import { useBatches } from './useBatches';
import { useUndoBatch } from './useCollectionMutations';

/** Mouvements résumés dans une ligne de l'historique. */
const SHOWN_MOVEMENTS = 4;

const signed = (n: number) => (n > 0 ? `+${n}` : n < 0 ? `−${-n}` : '0');

function formatTime(iso: string): string {
  const date = new Date(iso);
  return Number.isNaN(date.getTime())
    ? ''
    : date.toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
}

/** Historique des derniers lots (titre masqué si un résumé le porte déjà), avec « Annuler » sur ceux qui peuvent l'être (ni annulés, ni des annulations, ni des reprises). */
export function BatchHistory({ hideTitle = false }: { hideTitle?: boolean }) {
  const { t } = useTranslation();
  const batches = useBatches();
  const { undoBatch, pending, pendingId } = useUndoBatch();
  const titleId = useId();

  return (
    <section className="qe-history" aria-labelledby={titleId}>
      <h3 id={titleId} className={hideTitle ? 'sr-only' : undefined}>
        {t('history.title')}
      </h3>
      {batches.error && (
        <p className="form-err" role="alert">
          {errorText(t, batches.error)}
        </p>
      )}
      {batches.data && batches.data.length === 0 && <p className="note">{t('history.empty')}</p>}
      {batches.data && batches.data.length > 0 && (
        <ul className="qe-history__list" aria-labelledby={titleId}>
          {batches.data.map((batch) => (
            <BatchRow
              key={batch.id}
              batch={batch}
              disabled={pending}
              busy={pendingId === batch.id}
              onUndo={() => void undoBatch(batch)}
            />
          ))}
        </ul>
      )}
    </section>
  );
}

function BatchRow({
  batch,
  disabled,
  busy,
  onUndo,
}: {
  batch: BatchView;
  disabled: boolean;
  busy: boolean;
  onUndo(): void;
}) {
  const { t } = useTranslation();
  const undone = batch.undoneAt !== null;
  // Ni une annulation ni une reprise de l'ancien site ne s'annulent (le serveur répond 409 batch_not_undoable).
  const undoable = !undone && batch.kind !== 'undo' && batch.kind !== 'import';
  const kind = t(`history.kind.${batch.kind}`);
  const shown = batch.movements.slice(0, SHOWN_MOVEMENTS);
  const hidden = batch.movements.length - shown.length;

  return (
    <li className={undone ? 'qe-batch qe-batch--undone' : 'qe-batch'}>
      <b className="qe-batch__total">{signed(batch.totalApplied)}</b>
      <div className="qe-batch__main">
        <span className="qe-batch__title">{batch.set ? `${kind} · ${batch.set.code}` : kind}</span>
        <span className="qe-batch__moves">
          {shown.map((movement, index) => (
            <span key={`${movement.printingId}:${movement.language}:${index}`} className={`r-${rarityClass(movement.rarityCode)}`}>
              {t('history.movement', {
                number: movement.number,
                rarity: movement.rarityShortLabel,
                delta: signed(movement.appliedDelta),
              })}
              {movement.finish !== 'normal' && (
                <>
                  {' · '}
                  <FinishLabel finish={movement.finish} />
                </>
              )}
            </span>
          ))}
          {hidden > 0 && <span>{t('history.more', { count: hidden })}</span>}
        </span>
        <time className="note" dateTime={batch.createdAt}>
          {formatTime(batch.createdAt)}
        </time>
      </div>
      {undone && <span className="badge qe-batch__state">{t('history.undone')}</span>}
      {undoable && (
        <BusyButton type="button" className="btn ghost qe-batch__undo" busy={busy} disabled={disabled} onClick={onUndo}>
          {t('collection.undo')}
        </BusyButton>
      )}
    </li>
  );
}
