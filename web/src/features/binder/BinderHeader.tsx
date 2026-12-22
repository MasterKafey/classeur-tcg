import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import type { SetDetail } from '../../api/types';
import { Loading } from '../../components/loading/Loading';
import { SetProgress } from '../../components/loading/SetProgress';
import { Skeleton } from '../../components/loading/Skeleton';
import { formatCents, formatDay } from '../../lib/money';
import { formatReleaseDate } from '../catalog/format';
import type { BinderSummary, RarityCount } from './binderFilters';
import { ProgressRing } from './ProgressRing';
import { RarityBars } from './RarityBars';

interface BinderHeaderProps {
  set: SetDetail;
  summary: BinderSummary;
  rarities: RarityCount[];
  onSelectRarity(code: string): void;
  /** Actions de l'en-tête (bouton « Ajout rapide »). */
  actions?: ReactNode;
  /** État des possessions : sans elles, ni anneau ni compteurs (qui seraient à zéro à tort). */
  holdings?: 'ready' | 'loading' | 'unavailable';
  /** Valeur des possessions de l'extension en centimes et date de la cote ; valeur null sans aucune cote. */
  value?: { cents: number | null; priceDate: string | null };
}

/** En-tête du classeur : nom, code, statut, mini tableau de bord et barres de progression par rareté. */
export function BinderHeader({
  set,
  summary,
  rarities,
  onSelectRarity,
  actions,
  holdings = 'ready',
  value = { cents: null, priceDate: null },
}: BinderHeaderProps) {
  const { t } = useTranslation();
  const released = formatReleaseDate(set.releaseDate);
  return (
    <header className="binder-head">
      <div className="binder-head__title">
        <h1>
          <span className="set-row__code">{set.code}</span> {set.name}
        </h1>
        {actions && <div className="binder-head__actions">{actions}</div>}
      </div>
      <div className="set-head__meta">
        <SetProgress status={set.status} variant={set.status === 'ready' || set.status === 'listed' ? 'compact' : 'full'} />
        {released && <span className="note">{t('catalog.released', { date: released })}</span>}
        <span className="note">{t('catalog.cardCount', { count: set.cards.length })}</span>
      </div>
      {set.cards.length > 0 && holdings === 'loading' && (
        <div className="card">
          <Loading label={t('binder.loadingHoldings')}>
            <div className="binder-dash__main">
              {/* Sized like the real dashboard (118 px ring, four stat rows) so the page does not jump. */}
              <Skeleton variant="block" width={118} height={118} style={{ borderRadius: '50%' }} />
              <div className="binder-dash__stats">
                {[120, 90, 100, 80].map((width) => (
                  <Skeleton key={width} variant="line" width={width} height={37} />
                ))}
              </div>
            </div>
          </Loading>
        </div>
      )}
      {set.cards.length > 0 && holdings === 'ready' && (
        <div className="binder-dash card">
          <div className="binder-dash__main" role="group" aria-label={t('binder.progress')}>
            <ProgressRing value={summary.ownedCards} total={summary.cardCount} />
            <div className="binder-dash__stats">
              <div>
                <b>
                  {summary.ownedCards} / {summary.cardCount}
                </b>
                <span>{t('binder.ownedCards')}</span>
              </div>
              <div>
                <b>{summary.copies}</b>
                <span>{t('binder.copies')}</span>
              </div>
              <div>
                <b>{summary.duplicates}</b>
                <span>{t('binder.duplicates')}</span>
              </div>
              <div>
                <b>{formatCents(value.cents)}</b>
                <span>{t('binder.value')}</span>
                {value.cents !== null && value.priceDate && (
                  <small className="binder-dash__note">{t('binder.priceDate', { date: formatDay(value.priceDate) })}</small>
                )}
              </div>
            </div>
          </div>
          <RarityBars rarities={rarities} onSelect={onSelectRarity} />
        </div>
      )}
    </header>
  );
}
