import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { errorText } from '../../api/errors';
import type { FollowedSet, SetProgress, SetValue } from '../../api/types';
import { Loading } from '../../components/loading/Loading';
import { SetProgress as SetProgressSteps } from '../../components/loading/SetProgress';
import { Skeleton } from '../../components/loading/Skeleton';
import { useDelayedFlag } from '../../components/loading/useDelayedFlag';
import { formatCents } from '../../lib/money';
import { useSession } from '../auth/useSession';
import { ProgressRing } from '../binder/ProgressRing';
import { SetCode } from '../catalog/SetCode';
import { useFollowedSets } from '../catalog/useFollowedSets';
import { progressBySet, useProgress } from './useProgress';
import { useCollectionValue, useValueHistory, valueBySet } from './useCollectionValue';
import { ShowcaseHero } from './ShowcaseHero';
import { useShowcase } from './useShowcase';
import { ValueSummary } from './ValueSummary';
import './dashboard.css';

/** Chiffres de la collection : cartes possédées, valeur et complétion des extensions suivies. */
function CollectionFigures({ progress, totalCents }: { progress: SetProgress[]; totalCents: number | null }) {
  const { t } = useTranslation();
  const owned = progress.reduce((sum, entry) => sum + entry.ownedCards, 0);
  const total = progress.reduce((sum, entry) => sum + entry.cardCount, 0);
  const completion = total > 0 ? Math.round((owned / total) * 100) : 0;
  return (
    <div className="dash-stats" role="group" aria-label={t('dashboard.showcase.stats')}>
      <div>
        <b>{owned}</b>
        <span>{t('dashboard.showcase.cards')}</span>
      </div>
      <div>
        <b>{formatCents(totalCents)}</b>
        <span>{t('dashboard.showcase.value')}</span>
      </div>
      <div>
        <b>{t('dashboard.showcase.percent', { value: completion })}</b>
        <span>{t('dashboard.showcase.completion')}</span>
      </div>
    </div>
  );
}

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
          <SetCode code={set.code} regionalCodes={set.regionalCodes} region={set.region} />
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

/** Accueil : la vitrine des plus belles cartes, les chiffres, puis une carte par extension suivie ; un clic ouvre le classeur. */
export function DashboardPage() {
  const { t } = useTranslation();
  const { me } = useSession();
  const showcase = useShowcase();
  const followedSets = useFollowedSets();
  const progress = useProgress();
  const bySet = progressBySet(progress.data);
  const value = useCollectionValue();
  const history = useValueHistory();
  const setValues = value.data ? valueBySet(value.data) : null;
  const loadError = followedSets.error ?? progress.error;
  const noSets = followedSets.data?.length === 0;
  const figures =
    followedSets.data && followedSets.data.length > 0 && progress.data ? (
      <CollectionFigures progress={progress.data} totalCents={value.data ? value.data.totalCents : null} />
    ) : null;
  const ownedTotal = progress.data?.reduce((sum, entry) => sum + entry.ownedCards, 0);
  // An empty showcase only means "nothing to show" when cards are held (images may be missing): the invitation is for a new account.
  const showcaseEmpty = showcase.data?.cards.length === 0;
  const hideHero = !noSets && (showcase.isError || (showcaseEmpty && ownedTotal !== undefined && ownedTotal > 0));
  // Without the showcase, the invitation still shows when no set is followed.
  const showcaseCards = showcaseEmpty
    ? noSets || ownedTotal === 0
      ? []
      : undefined
    : (showcase.data?.cards ?? (showcase.isError && noSets ? [] : undefined));

  return (
    <>
      <h1>{t('home.title')}</h1>
      {loadError && (
        <p className="form-err" role="alert">
          {errorText(t, loadError)}
        </p>
      )}
      {hideHero ? (
        figures && <div className="card dash-stats-card">{figures}</div>
      ) : (
        <ShowcaseHero cards={showcaseCards} language={me?.cardLanguage}>
          {figures}
        </ShowcaseHero>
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
          // Cards held but no set followed: the banner stays, followed by the way to choose sets.
          showcase.data &&
          showcase.data.cards.length > 0 && (
            <section className="card stack dash-empty">
              <p>
                <Link className="btn primary" to="/extensions">
                  {t('home.chooseSets')}
                </Link>
              </p>
            </section>
          )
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
