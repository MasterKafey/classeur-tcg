import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import type { FollowedSet, SetProgress as SetProgressView } from '../../api/types';
import { BusyButton } from '../../components/BusyButton';
import { CardFan, CardFanBacks, CardFanSkeleton } from '../../components/CardFan';
import { SetProgress } from '../../components/loading/SetProgress';
import { Skeleton } from '../../components/loading/Skeleton';
import { SetCode } from './SetCode';

interface SetTileProps {
  set: Pick<FollowedSet, 'id' | 'code' | 'name' | 'status' | 'cover'> & Partial<Pick<FollowedSet, 'regionalCodes' | 'region'>>;
  gameName: string | undefined;
  progress: Pick<SetProgressView, 'ownedCards' | 'cardCount'> | undefined;
  /** Where the tile leads; the owner's binder of the set by default. */
  to?: string;
  busy?: boolean;
  /** This tile's unfollow request is in flight. */
  working?: boolean;
  /** « Ne plus suivre » waits for the progress: without it we cannot tell whether to warn. */
  unfollowBlocked?: boolean;
  /** Without it (read-only tile of a public profile), no « Ne plus suivre » button. */
  onUnfollow?(set: SetTileProps['set']): void;
}

/** Magazine tile of a followed set: three-card cover, code, name, completion, status. The whole tile is the link (stretched pseudo-element); the button stays outside it. */
export function SetTile({
  set,
  gameName,
  progress,
  to = `/extensions/${set.id}`,
  busy = false,
  working = false,
  unfollowBlocked = false,
  onUnfollow,
}: SetTileProps) {
  const { t } = useTranslation();
  const percent =
    progress && progress.cardCount > 0 ? Math.min(100, Math.round((progress.ownedCards / progress.cardCount) * 100)) : 0;
  return (
    <li className="set-tile">
      <div className="set-tile__cover">
        {set.cover.length > 0 ? (
          <CardFan images={set.cover.map((card) => ({ src: card.imageUrl, alt: '' }))} size="md" />
        ) : (
          <CardFanBacks size="md" />
        )}
      </div>
      <div className="set-tile__body">
        <Link className="set-tile__link" to={to}>
          <SetCode code={set.code} regionalCodes={set.regionalCodes} region={set.region} />
          <span className="set-row__name">{set.name}</span>
        </Link>
        {gameName && <span className="note set-tile__game">{gameName}</span>}
      </div>
      <div className="set-tile__progress">
        {progress && (
          <>
            <span className="set-tile__count">
              <span className="note">{t('catalog.completion')}</span>
              <span>{t('catalog.ownedOfTotal', { owned: progress.ownedCards, total: progress.cardCount })}</span>
            </span>
            <span className="set-tile__bar" aria-hidden="true">
              <span className="set-tile__fill" style={{ width: `${percent}%` }} />
            </span>
          </>
        )}
      </div>
      <div className="set-tile__foot">
        <SetProgress status={set.status} />
        {onUnfollow && (
          <BusyButton
            type="button"
            className="btn ghost"
            busy={working}
            disabled={busy || unfollowBlocked}
            onClick={() => onUnfollow(set)}
          >
            {t('catalog.unfollow')}
          </BusyButton>
        )}
      </div>
    </li>
  );
}

/** Placeholder tiles for the followed sets (fan, code and name, progress bar, button). */
export function SetTilesSkeleton({ tiles = 3 }: { tiles?: number }) {
  return (
    <ul className="set-tiles set-tiles-skeleton" aria-hidden="true">
      {Array.from({ length: tiles }, (_, index) => (
        <li key={index} className="set-tile">
          <CardFanSkeleton />
          <Skeleton variant="line" width="70%" height={14} />
          <Skeleton variant="line" width="45%" />
          <Skeleton variant="line" width="100%" height={6} />
          <Skeleton variant="block" width={96} height={34} />
        </li>
      ))}
    </ul>
  );
}
