import { useId } from 'react';
import { useParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { errorText } from '../../api/errors';
import { Loading } from '../../components/loading/Loading';
import { Skeleton } from '../../components/loading/Skeleton';
import { useSession } from '../auth/useSession';
import { SetTile, SetTilesSkeleton } from '../catalog/SetTile';
import { ProfileNotFound } from './ProfileNotFound';
import { isNotFound, usePublicProfile } from './usePublicProfile';
import './profile.css';

/** Public profile `/u/:handle`: display name, counts and the followed sets as tiles leading to their read-only binders. */
export function ProfilePage() {
  const { handle = '' } = useParams();
  const { t } = useTranslation();
  const { me } = useSession();
  const profile = usePublicProfile(handle);
  const listId = useId();

  if (isNotFound(profile.error)) {
    return <ProfileNotFound />;
  }
  // A failed refetch keeps the page already shown, with the error above it; only a 404 replaces it (profile gone private).
  const errorAlert = profile.error && (
    <p className="form-err" role="alert">
      {errorText(t, profile.error)}
    </p>
  );
  if (!profile.data && errorAlert) {
    return errorAlert;
  }
  if (!profile.data) {
    return (
      <Loading label={t('app.loading')}>
        <div className="profile-head">
          <Skeleton variant="line" width={220} height={32} />
          <Skeleton variant="line" width={160} />
        </div>
        <SetTilesSkeleton tiles={3} />
      </Loading>
    );
  }

  const { displayName, followedSets } = profile.data;
  const cards = followedSets.reduce((sum, set) => sum + set.ownedCardCount, 0);
  // The API shows a private profile to its owner only: say so, as the page looks like what others would see.
  const ownPrivate = me !== null && me.handle === profile.data.handle && !me.profilePublic;

  return (
    <>
      {errorAlert}
      {ownPrivate && (
        <p className="profile-banner" role="note">
          {t('profile.privateBanner')}
        </p>
      )}
      <div className="profile-head">
        <h1>{displayName}</h1>
        <p className="note">
          {t('profile.counts', {
            sets: t('profile.setCount', { count: followedSets.length }),
            cards: t('profile.cardCount', { count: cards }),
          })}
        </p>
      </div>
      <section className="stack" aria-labelledby={listId}>
        <h2 id={listId}>{t('profile.followedSets')}</h2>
        {followedSets.length === 0 ? (
          <p className="note">{t('profile.empty')}</p>
        ) : (
          <ul className="set-tiles" aria-labelledby={listId}>
            {followedSets.map((set) => (
              <SetTile
                key={set.id}
                set={set}
                gameName={undefined}
                progress={set.cardCount > 0 ? { ownedCards: set.ownedCardCount, cardCount: set.cardCount } : undefined}
                to={`/u/${encodeURIComponent(handle)}/${set.id}`}
              />
            ))}
          </ul>
        )}
      </section>
    </>
  );
}
