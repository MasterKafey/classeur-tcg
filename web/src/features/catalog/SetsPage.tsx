import { useId, useState } from 'react';
import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { errorText } from '../../api/errors';
import type { SetSummary } from '../../api/types';
import { useGuarded } from '../../hooks/useGuarded';
import { formatReleaseDate } from './format';
import { SetStatusBadge } from './SetStatusBadge';
import { useFollowedSets, useToggleFollow } from './useFollowedSets';
import { useGames, useSetSearch } from './useSetSearch';

interface SetRowProps {
  set: SetSummary;
  followed: boolean;
  busy: boolean;
  onToggle(set: SetSummary, follow: boolean): void;
}

function SetRow({ set, followed, busy, onToggle }: SetRowProps) {
  const { t } = useTranslation();
  const released = formatReleaseDate(set.releaseDate);
  return (
    <li className="set-row">
      <Link className="set-row__main" to={`/extensions/${set.id}`}>
        <span className="set-row__code">{set.code}</span>
        <span className="set-row__name">{set.name}</span>
      </Link>
      <span className="set-row__meta">
        {released && <span className="note">{t('catalog.released', { date: released })}</span>}
        <SetStatusBadge status={set.status} />
      </span>
      <button
        type="button"
        className={followed ? 'btn ghost' : 'btn primary'}
        disabled={busy}
        onClick={() => onToggle(set, !followed)}
      >
        {followed ? t('catalog.unfollow') : t('catalog.follow')}
      </button>
    </li>
  );
}

export function SetsPage() {
  const { t } = useTranslation();
  const ids = useId();
  const games = useGames();
  const followedSets = useFollowedSets();
  const toggle = useToggleFollow();
  const { busy, run } = useGuarded();
  const [error, setError] = useState<unknown>(null);
  const [chosenGame, setChosenGame] = useState<string>();
  const [search, setSearch] = useState('');

  const game = chosenGame ?? games.data?.[0]?.code;
  const results = useSetSearch(game, search);

  const followedById = new Map((followedSets.data ?? []).map((set) => [set.id, set]));

  function onToggle(set: SetSummary, follow: boolean) {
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
        {followedSets.data &&
          (followedSets.data.length === 0 ? (
            <p className="note">{t('catalog.noneFollowed')}</p>
          ) : (
            <ul className="set-list" aria-labelledby={`${ids}-followed`}>
              {followedSets.data.map((set) => (
                <SetRow key={set.id} set={set} followed busy={busy} onToggle={onToggle} />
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
                onClick={() => setChosenGame(g.code)}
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
              <input className="input" type="search" value={search} onChange={(e) => setSearch(e.target.value)} />
            </label>
          </div>
          {results.data &&
            (results.data.length === 0 ? (
              <p className="note">{t('catalog.noResults')}</p>
            ) : (
              <ul className="set-list" aria-label={t('catalog.results')}>
                {results.data.map((set) => {
                  const tracked = followedById.get(set.id);
                  return (
                    <SetRow
                      key={set.id}
                      set={tracked ?? set}
                      followed={tracked !== undefined}
                      busy={busy}
                      onToggle={onToggle}
                    />
                  );
                })}
              </ul>
            ))}
        </div>
      </section>
    </>
  );
}
