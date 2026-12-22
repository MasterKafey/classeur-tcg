import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { errorText } from '../../api/errors';
import type { FollowedSet, SetProgress, SetValue } from '../../api/types';
import { Loading } from '../../components/loading/Loading';
import { SetProgress as SetProgressSteps } from '../../components/loading/SetProgress';
import { Skeleton } from '../../components/loading/Skeleton';
import { useDelayedFlag } from '../../components/loading/useDelayedFlag';
import { formatCents } from '../../lib/money';
import { ProgressRing } from '../binder/ProgressRing';
import { useFollowedSets } from '../catalog/useFollowedSets';
import { progressBySet, useProgress } from './useProgress';
import { useCollectionValue, useValueHistory, valueBySet } from './useCollectionValue';
import { ValueSummary } from './ValueSummary';
import './dashboard.css';

interface SetCardProps {
  set: FollowedSet;
  progress: SetProgress | undefined;
  /** `undefined` while the collection value is not loaded; `null` when the set has no copy held. */
  value: SetValue | null | undefined;
  /** Progression en cours de chargement : la place de l'anneau est réservée pour que la carte ne saute pas. */
  progressLoading: boolean;
}

function SetCard({ set, progress, value, progressLoading }: SetCardProps) {
  const { t } = useTranslation();
  // The room is reserved at once; the silhouette only appears after the anti-flash delay.
  const showSkeleton = useDelayedFlag(!progress && progressLoading);
  return (
    <li className="dash-set card">
      <Link className="dash-set__link" to={`/extensions/${set.id}`}>
        <span className="dash-set__title">
          <span className="set-row__code">{set.code}</span>
          <span className="set-row__name">{set.name}</span>
        </span>
        <SetProgressSteps status={set.status} />
        {!progress && progressLoading && (
          <div className="dash-set__body dash-set__reserve" data-testid="progress-reserve" aria-hidden="true" aria-busy="true">
            {showSkeleton && <Skeleton variant="block" width="100%" height={92} />}
          </div>
        )}
        {progress && (
          <div className="dash-set__body">
            <ProgressRing value={progress.ownedCards} total={progress.cardCount} />
            <div className="binder-dash__stats">
              <div>
                <b>
                  {progress.ownedCards} / {progress.cardCount}
                </b>
                <span>{t('binder.ownedCards')}</span>
              </div>
              <div>
                <b>{progress.copies}</b>
                <span>{t('binder.copies')}</span>
              </div>
              <div>
                <b>{progress.duplicates}</b>
                <span>{t('binder.duplicates')}</span>
              </div>
              {value !== undefined && (
                <div>
                  <b data-testid="set-value">{formatCents(value && value.pricedCopies > 0 ? value.valueCents : null)}</b>
                  <span>{t('binder.value')}</span>
                </div>
              )}
            </div>
          </div>
        )}
      </Link>
    </li>
  );
}

/** Accueil : une carte par extension suivie avec sa progression ; un clic ouvre le classeur. */
export function DashboardPage() {
  const { t } = useTranslation();
  const followedSets = useFollowedSets();
  const progress = useProgress();
  const bySet = progressBySet(progress.data);
  const value = useCollectionValue();
  const history = useValueHistory();
  const setValues = value.data ? valueBySet(value.data) : null;
  const loadError = followedSets.error ?? progress.error;

  return (
    <>
      <h1>{t('home.title')}</h1>
      {loadError && (
        <p className="form-err" role="alert">
          {errorText(t, loadError)}
        </p>
      )}
      {followedSets.isPending && (
        <Loading label={t('app.loading')}>
          <ul className="dash-grid">
            {Array.from({ length: 3 }, (_, index) => (
              <li key={index} className="dash-set card">
                <div className="dash-set__link">
                  <Skeleton variant="line" width="70%" height={16} />
                  <Skeleton variant="block" width="100%" height={92} />
                </div>
              </li>
            ))}
          </ul>
        </Loading>
      )}
      {followedSets.data &&
        (followedSets.data.length === 0 ? (
          <section className="card stack dash-empty">
            <p>{t('home.empty')}</p>
            <p>
              <Link className="btn primary" to="/extensions">
                {t('home.chooseSets')}
              </Link>
            </p>
          </section>
        ) : (
          <>
            {value.error && (
              <p className="form-err" role="alert">
                {errorText(t, value.error)}
              </p>
            )}
            {value.data && <ValueSummary value={value.data} history={history.data ?? []} historyFailed={history.isError} />}
            <ul className="dash-grid" aria-label={t('catalog.followed')}>
              {followedSets.data.map((set) => (
                <SetCard
                  key={set.id}
                  set={set}
                  progress={bySet.get(set.id)}
                  progressLoading={progress.isPending}
                  value={setValues ? (setValues.get(set.id) ?? null) : undefined}
                />
              ))}
            </ul>
          </>
        ))}
    </>
  );
}
