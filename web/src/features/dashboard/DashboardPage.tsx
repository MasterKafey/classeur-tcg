import { useId } from 'react';
import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { errorText } from '../../api/errors';
import type { FollowedSet, SetProgress } from '../../api/types';
import { ProgressRing } from '../binder/ProgressRing';
import { SetStatusBadge } from '../catalog/SetStatusBadge';
import { useFollowedSets } from '../catalog/useFollowedSets';
import { progressBySet, useProgress } from './useProgress';
import './dashboard.css';

function SetCard({ set, progress }: { set: FollowedSet; progress: SetProgress | undefined }) {
  const { t } = useTranslation();
  return (
    <li className="dash-set card">
      <Link className="dash-set__link" to={`/extensions/${set.id}`}>
        <span className="dash-set__title">
          <span className="set-row__code">{set.code}</span>
          <span className="set-row__name">{set.name}</span>
        </span>
        <SetStatusBadge status={set.status} />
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
  const titleId = useId();
  const followedSets = useFollowedSets();
  const progress = useProgress();
  const bySet = progressBySet(progress.data);
  const loadError = followedSets.error ?? progress.error;

  return (
    <>
      <h1 id={titleId}>{t('home.title')}</h1>
      {loadError && (
        <p className="form-err" role="alert">
          {errorText(t, loadError)}
        </p>
      )}
      {followedSets.isPending && (
        <p className="note" role="status">
          {t('app.loading')}
        </p>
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
          <ul className="dash-grid" aria-label={t('catalog.followed')}>
            {followedSets.data.map((set) => (
              <SetCard key={set.id} set={set} progress={bySet.get(set.id)} />
            ))}
          </ul>
        ))}
    </>
  );
}
