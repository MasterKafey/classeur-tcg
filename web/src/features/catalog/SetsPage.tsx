import { type ChangeEvent, useId, useState } from 'react';
import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { errorText } from '../../api/errors';
import type { SetSummary } from '../../api/types';
import { BusyButton } from '../../components/BusyButton';
import { Dialog } from '../../components/Dialog';
import { Loading } from '../../components/loading/Loading';
import { SetProgress } from '../../components/loading/SetProgress';
import { SetRowsSkeleton } from '../../components/loading/Skeleton';
import { useGuarded } from '../../hooks/useGuarded';
import { SetCode } from './SetCode';
import { SetTile, SetTilesSkeleton } from './SetTile';
import { YugipediaAdd } from './YugipediaAdd';
import { formatReleaseDate } from './format';
import { useFollowedSets, useToggleFollow } from './useFollowedSets';
import { useGames, useSetSearch } from './useSetSearch';
import { progressBySet, useProgress } from '../dashboard/useProgress';

interface SetRowProps {
  set: SetSummary;
  followed: boolean;
  busy: boolean;
  /** This row's follow/unfollow request is in flight. */
  working: boolean;
  /** « Ne plus suivre » attend la progression : sans elle, on ne sait pas s'il faut avertir. */
  unfollowBlocked: boolean;
  onToggle(set: SetSummary, follow: boolean): void;
}

function SetRow({ set, followed, busy, working, unfollowBlocked, onToggle }: SetRowProps) {
  const { t } = useTranslation();
  const released = formatReleaseDate(set.releaseDate);
  return (
    <li className="set-row">
      <Link className="set-row__main" to={`/extensions/${set.id}`}>
        <SetCode code={set.code} regionalCodes={set.regionalCodes} region={set.region} />
        <span className="set-row__name">{set.name}</span>
      </Link>
      <span className="set-row__meta">
        {released && <span className="note">{t('catalog.released', { date: released })}</span>}
        <SetProgress status={set.status} />
      </span>
      <BusyButton
        type="button"
        className={followed ? 'btn ghost' : 'btn primary'}
        busy={working}
        disabled={busy || (followed && unfollowBlocked)}
        onClick={() => onToggle(set, !followed)}
      >
        {followed ? t('catalog.unfollow') : t('catalog.follow')}
      </BusyButton>
    </li>
  );
}

export function SetsPage() {
  const { t } = useTranslation();
  const ids = useId();
  const games = useGames();
  const followedSets = useFollowedSets();
  const toggle = useToggleFollow();
  const progress = useProgress();
  const { busy, run } = useGuarded();
  const workingId = toggle.isPending ? toggle.variables.setId : undefined;
  const [error, setError] = useState<unknown>(null);
  const [chosenGame, setChosenGame] = useState<string>();
  const [search, setSearch] = useState('');
  const [confirming, setConfirming] = useState<SetSummary | null>(null);

  const game = chosenGame ?? games.data?.[0]?.code;
  const results = useSetSearch(game, search);

  const followedById = new Map((followedSets.data ?? []).map((set) => [set.id, set]));
  const gameNames = new Map((games.data ?? []).map((g) => [g.code, g.name]));
  const progressById = progressBySet(progress.data);

  function onSearchChange(event: ChangeEvent<HTMLInputElement>) {
    setError(null);
    setSearch(event.target.value);
  }

  /** Ne plus suivre une extension dont on possède des exemplaires demande une confirmation. */
  function onToggle(set: SetSummary, follow: boolean) {
    if (!follow && (progressById.get(set.id)?.copies ?? 0) > 0) {
      setConfirming(set);
      return;
    }
    applyToggle(set, follow);
  }

  function applyToggle(set: SetSummary, follow: boolean) {
    void run(async () => {
      setError(null);
      try {
        await toggle.mutateAsync({ setId: set.id, follow });
      } catch (e) {
        setError(e);
      }
    });
  }

  const loadError = games.error ?? followedSets.error ?? results.error;

  return (
    <>
      <h1>{t('catalog.title')}</h1>

      {error && (
        <p className="form-err" role="alert">
          {errorText(t, error)}
        </p>
      )}
      {loadError && (
        <p className="form-err" role="alert">
          {errorText(t, loadError)}
        </p>
      )}

      <section className="card stack" aria-labelledby={`${ids}-followed`}>
        <h2 id={`${ids}-followed`}>{t('catalog.followed')}</h2>
        {followedSets.isPending && !followedSets.error && (
          <Loading label={t('app.loading')}>
            <SetTilesSkeleton tiles={3} />
          </Loading>
        )}
        {followedSets.data &&
          (followedSets.data.length === 0 ? (
            <p className="note">{t('catalog.noneFollowed')}</p>
          ) : (
            <ul className="set-tiles" aria-labelledby={`${ids}-followed`}>
              {followedSets.data.map((set) => (
                <SetTile
                  key={set.id}
                  set={set}
                  gameName={gameNames.get(set.game)}
                  progress={progressById.get(set.id)}
                  busy={busy}
                  working={workingId === set.id}
                  unfollowBlocked={progress.isPending}
                  onUnfollow={() => onToggle(set, false)}
                />
              ))}
            </ul>
          ))}
      </section>

      <section className="card stack" aria-labelledby={`${ids}-add`}>
        <h2 id={`${ids}-add`}>{t('catalog.add')}</h2>
        {games.data && (
          <div className="tabs" role="tablist" aria-label={t('catalog.games')}>
            {games.data.map((g) => (
              <button
                key={g.code}
                type="button"
                role="tab"
                id={`${ids}-tab-${g.code}`}
                aria-selected={g.code === game}
                aria-controls={`${ids}-panel`}
                className="tab"
                onClick={() => {
                  setError(null);
                  setChosenGame(g.code);
                }}
              >
                {g.name}
              </button>
            ))}
          </div>
        )}
        <div className="stack" role="tabpanel" id={`${ids}-panel`} aria-labelledby={game ? `${ids}-tab-${game}` : undefined}>
          <div role="search">
            <label className="field">
              <span>{t('catalog.search')}</span>
              <input className="input" type="search" value={search} onChange={onSearchChange} />
            </label>
          </div>
          {game === 'yugioh' && (
            <YugipediaAdd
              key={game}
              game={game}
              onAdded={(set) => {
                setError(null);
                setSearch(set.code);
              }}
            />
          )}
          {(games.isPending || (game !== undefined && results.isPending)) && !games.error && !results.error && (
            <Loading label={t('app.loading')}>
              <SetRowsSkeleton />
            </Loading>
          )}
          {!results.searching && results.hasNextPage && !results.isPlaceholderData && results.sets && (
            <p className="note">{t('catalog.mostRecent', { count: results.sets.length })}</p>
          )}
          {results.sets &&
            (results.sets.length === 0 ? (
              <p className="note">{t('catalog.noResults')}</p>
            ) : (
              <ul className="set-list" aria-label={t('catalog.results')}>
                {results.sets.map((set) => {
                  const tracked = followedById.get(set.id);
                  return (
                    <SetRow
                      key={set.id}
                      set={tracked ?? set}
                      followed={tracked !== undefined}
                      busy={busy}
                      working={workingId === set.id}
                      unfollowBlocked={progress.isPending}
                      onToggle={onToggle}
                    />
                  );
                })}
              </ul>
            ))}
          {results.hasNextPage && !results.isPlaceholderData && (
            <BusyButton
              type="button"
              className="btn ghost wide"
              busy={results.isFetchingNextPage}
              disabled={results.isFetchingNextPage}
              onClick={() => void results.fetchNextPage()}
            >
              {t('catalog.showMore')}
            </BusyButton>
          )}
        </div>
      </section>

      {confirming && (
        <Dialog
          className="dialog--confirm"
          title={t('catalog.unfollowTitle', { code: confirming.code })}
          onClose={() => setConfirming(null)}
        >
          <p>{t('catalog.unfollowKeepsCards')}</p>
          <div className="dialog__actions">
            <button type="button" className="btn ghost" onClick={() => setConfirming(null)}>
              {t('common.cancel')}
            </button>
            <button
              type="button"
              className="btn danger"
              disabled={busy}
              onClick={() => {
                applyToggle(confirming, false);
                setConfirming(null);
              }}
            >
              {t('catalog.unfollow')}
            </button>
          </div>
        </Dialog>
      )}
    </>
  );
}
