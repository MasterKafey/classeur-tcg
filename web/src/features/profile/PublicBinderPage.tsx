import { useParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { errorText } from '../../api/errors';
import { Breadcrumbs } from '../../components/nav/Breadcrumbs';
import { Skeleton } from '../../components/loading/Skeleton';
import { BinderSkeleton, BinderView } from '../binder/BinderPage';
import { ProfileNotFound } from './ProfileNotFound';
import { isNotFound, usePublicProfile, usePublicSet, usePublicSetPrices } from './usePublicProfile';

/**
 * Read-only binder of a set on a public profile `/u/:handle/:setId`: the price of each card in its zoom, but no value,
 * total, history, quick entry nor −/+.
 */
export function PublicBinderPage() {
  const { handle = '', setId = '' } = useParams();
  return <PublicBinder key={`${handle}/${setId}`} handle={handle} setId={setId} />;
}

function PublicBinder({ handle, setId }: { handle: string; setId: string }) {
  const { t } = useTranslation();
  const profile = usePublicProfile(handle);
  const publicSet = usePublicSet(handle, setId);
  // Prices are a bonus: a failure leaves the binder as it is, without prices.
  const prices = usePublicSetPrices(handle, setId);
  const followed = profile.data?.followedSets.find((set) => set.id === setId);

  const error = profile.error ?? publicSet.error;
  if (isNotFound(profile.error) || isNotFound(publicSet.error)) {
    return <ProfileNotFound />;
  }

  const breadcrumbs = (
    <Breadcrumbs
      items={[
        { label: profile.data?.displayName ?? <Skeleton variant="line" width={100} />, to: `/u/${encodeURIComponent(handle)}` },
        { label: publicSet.data?.set.name ?? followed?.name ?? <Skeleton variant="line" width={120} /> },
      ]}
    />
  );
  // Card names follow the owner's language: the binder waits for the profile as well as the set.
  const data = profile.data && publicSet.data;

  return (
    <div className="binder" data-game={publicSet.data?.set.game}>
      {/* A failed refetch keeps the binder already shown, with the error above it; only a 404 replaces it. */}
      {error && (
        <p className="form-err" role="alert">
          {errorText(t, error)}
        </p>
      )}
      {data ? (
        <BinderView
          set={data.set}
          holdings={data.holdings}
          followed={followed}
          language={profile.data?.cardLanguage}
          breadcrumbs={breadcrumbs}
          readOnly
          prices={prices.data?.prices}
        />
      ) : error ? (
        breadcrumbs
      ) : (
        <BinderSkeleton
          breadcrumbs={breadcrumbs}
          count={followed && followed.declaredCardCount > 0 ? Math.min(followed.declaredCardCount, 36) : 12}
          game={followed?.game ?? 'yugioh'}
        />
      )}
    </div>
  );
}
