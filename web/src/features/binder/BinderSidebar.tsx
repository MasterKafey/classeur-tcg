import { useRef, useState, type CSSProperties, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import type { FollowedSet, SetDetail } from '../../api/types';
import { CardFan, CardFanBacks } from '../../components/CardFan';
import { Loading } from '../../components/loading/Loading';
import { SetProgress } from '../../components/loading/SetProgress';
import { Skeleton } from '../../components/loading/Skeleton';
import { useFitsViewport } from '../../hooks/useFitsViewport';
import { useMediaQuery } from '../../hooks/useMediaQuery';
import { formatCents, formatDay } from '../../lib/money';
import { SetCode } from '../catalog/SetCode';
import { formatReleaseDate } from '../catalog/format';
import { BatchHistory } from './BatchHistory';
import {
  GROUPINGS,
  rarityClass,
  STATUS_FILTERS,
  type BinderPrefs,
  type BinderSummary,
  type RarityCount,
  type StatusFilter,
} from './binderFilters';
import { ProgressRing } from './ProgressRing';
import { RarityChip } from './RarityChip';

/** Distance from the top of the window of the sticky column, as in binder.css. */
const STICKY_TOP_PX = 16;

interface BinderSidebarProps {
  /** Breadcrumb trail, first item of the column. */
  breadcrumbs: ReactNode;
  set: SetDetail;
  /** Three-card cover of the followed set; absent (set not followed) or empty, the card backs are shown. */
  cover: FollowedSet['cover'] | undefined;
  summary: BinderSummary;
  rarities: RarityCount[];
  /** Counters of the statuses; `null` while holdings are unknown (status filters inactive, no rarity counters). */
  statusCounts: Record<StatusFilter, number> | null;
  prefs: BinderPrefs;
  /** Holdings state: without them, neither ring nor counters (they would be zero by mistake). */
  holdings: 'ready' | 'loading' | 'unavailable';
  /** Public profile: no value, no quick entry, no history. */
  readOnly?: boolean;
  /** Value of the holdings in cents and date of the price list; null value when nothing is priced. */
  value?: { cents: number | null; priceDate: string | null };
  /** The « Ajout rapide » button and its note. */
  quickEntry?: ReactNode;
  onChange(patch: Partial<BinderPrefs>): void;
  onSelectRarity(code: string): void;
}

/**
 * Summary column of a set page: cover, title, progress, status and rarity filters, grouping, quick entry and history.
 * On the left from 900 px, with no scrollbar of its own: sticky to the top when it fits in the window height, else
 * scrolling with the page until its bottom shows, then sticky to the bottom; a compact block above the grid below (the filters then scroll horizontally as chips).
 */
export function BinderSidebar({
  breadcrumbs,
  set,
  cover,
  summary,
  rarities,
  statusCounts,
  prefs,
  holdings,
  readOnly = false,
  value,
  quickEntry,
  onChange,
  onSelectRarity,
}: BinderSidebarProps) {
  const { t } = useTranslation();
  const wide = useMediaQuery('(min-width: 900px)');
  const [historyOpen, setHistoryOpen] = useState(false);
  const column = useRef<HTMLElement>(null);
  const fits = useFitsViewport(column, STICKY_TOP_PX);
  const released = formatReleaseDate(set.releaseDate);
  const hasCards = set.cards.length > 0;

  return (
    <aside ref={column} className={fits ? 'binder-side binder-side--sticky' : 'binder-side binder-side--tall'} aria-label={t('binder.summary')}>
      {breadcrumbs}
      <div className="binder-side__top">
        <div className="binder-side__cover">
          {cover && cover.length > 0 ? (
            <CardFan images={cover.map((card) => ({ src: card.imageUrl, alt: '' }))} size={wide ? 'md' : 'sm'} />
          ) : (
            <CardFanBacks size={wide ? 'md' : 'sm'} />
          )}
        </div>
        <div className="binder-side__title">
          <h1>
            <SetCode code={set.code} regionalCodes={set.regionalCodes} region={set.region} /> {set.name}
          </h1>
          <div className="set-head__meta">
            <SetProgress status={set.status} variant={set.status === 'ready' || set.status === 'listed' ? 'compact' : 'full'} />
            {released && <span className="note">{t('catalog.released', { date: released })}</span>}
            {/* French numbering applied: the cards of the French edition, as in the progress. */}
            <span className="note">{t('catalog.cardCount', { count: summary.cardCount })}</span>
          </div>
        </div>
      </div>

      {hasCards && holdings === 'loading' && (
        <Loading label={t('binder.loadingHoldings')}>
          <div className="binder-side__dash">
            {/* Sized like the real dashboard so the column does not jump. */}
            <Skeleton variant="block" width={118} height={118} style={{ borderRadius: '50%' }} />
            <div className="binder-dash__stats">
              {[120, 90, 100, 80].map((width) => (
                <Skeleton key={width} variant="line" width={width} height={37} />
              ))}
            </div>
          </div>
        </Loading>
      )}
      {hasCards && holdings === 'ready' && (
        <div className="binder-side__dash" role="group" aria-label={t('binder.progress')}>
          <ProgressRing value={summary.ownedCards} total={summary.cardCount} />
          <div className="binder-dash__stats">
            <div>
              <b>
                {summary.ownedCards} / {summary.cardCount}
              </b>
              <span>{t('binder.ownedCards')}</span>
            </div>
            <div className="binder-side__stat--minor">
              <b>{summary.copies}</b>
              <span>{t('binder.copies')}</span>
            </div>
            <div className="binder-side__stat--minor">
              <b>{summary.duplicates}</b>
              <span>{t('binder.duplicates')}</span>
            </div>
            {!readOnly && value && (
              <div>
                <b>{formatCents(value.cents)}</b>
                <span>{t('binder.value')}</span>
                {value.cents !== null && value.priceDate && (
                  <small className="binder-dash__note">{t('binder.priceDate', { date: formatDay(value.priceDate) })}</small>
                )}
              </div>
            )}
          </div>
        </div>
      )}

      {hasCards && (
        <>
          <div className="binder-side__chips">
            <div className="binder-side__list" role="group" aria-label={t('binder.status.label')}>
              {STATUS_FILTERS.map((status) => (
                <button
                  key={status}
                  type="button"
                  className="binder-side__item binder-side__item--row"
                  aria-pressed={statusCounts !== null && prefs.status === status}
                  disabled={statusCounts === null}
                  onClick={() => onChange({ status })}
                >
                  <span>{t(`binder.status.${status}`)}</span>
                  {statusCounts && (
                    <>
                      {' '}
                      <span className="binder-side__n">{statusCounts[status]}</span>
                    </>
                  )}
                </button>
              ))}
            </div>

            {rarities.length > 0 && (
              <div className="binder-side__list binder-side__list--rarities" role="group" aria-label={t('binder.rarities')}>
                <button
                  type="button"
                  className="binder-side__item binder-side__item--row"
                  aria-pressed={prefs.rarity === null}
                  onClick={() => onChange({ rarity: null })}
                >
                  {t('binder.allRarities')}
                </button>
                {rarities.map((rarity) => (
                  <button
                    key={rarity.code}
                    type="button"
                    className={`binder-side__item side-rarity side-rarity--${rarityClass(rarity.code)}`}
                    aria-pressed={prefs.rarity === rarity.code}
                    onClick={() => (prefs.rarity === rarity.code ? onChange({ rarity: null }) : onSelectRarity(rarity.code))}
                  >
                    <RarityChip rarity={rarity}>{rarity.label}</RarityChip>
                    {statusCounts && (
                      <>
                        <span className="side-rarity__track" aria-hidden="true">
                          <i style={{ width: `${rarity.available ? (rarity.owned / rarity.available) * 100 : 0}%` } as CSSProperties} />
                        </span>
                        {' '}
                        <span className="side-rarity__n">
                          {rarity.owned}/{rarity.available}
                        </span>
                      </>
                    )}
                  </button>
                ))}
              </div>
            )}
          </div>
        </>
      )}

      {/* Grouping and quick entry share one row on narrow screens. */}
      <div className="binder-side__controls">
        {hasCards && (
          <div className="binder-seg binder-side__group" role="group" aria-label={t('binder.group.label')}>
            {GROUPINGS.map((group) => (
              <button key={group} type="button" aria-pressed={prefs.group === group} onClick={() => onChange({ group })}>
                {t(`binder.group.${group}`)}
              </button>
            ))}
          </div>
        )}
        {!readOnly && quickEntry && <div className="binder-side__actions">{quickEntry}</div>}
      </div>

      {!readOnly && (
        <details className="binder-side__history" onToggle={(event) => setHistoryOpen(event.currentTarget.open)}>
          <summary>{t('history.title')}</summary>
          {/* Mounted only once opened: the batches are not fetched for a closed history. */}
          {historyOpen && <BatchHistory hideTitle />}
        </details>
      )}
    </aside>
  );
}
