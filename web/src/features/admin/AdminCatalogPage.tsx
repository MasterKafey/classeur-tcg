import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useSearchParams } from 'react-router-dom';
import { BusyButton } from '../../components/BusyButton';
import { Loading } from '../../components/loading/Loading';
import { TableSkeleton } from '../../components/loading/Skeleton';
import { errorText } from '../../api/errors';
import { SetStatusBadge } from '../catalog/SetStatusBadge';
import { formatReleaseDate } from '../catalog/format';
import { useGames } from '../catalog/useSetSearch';
import { useAdminSets, useCatalogActions, type AdminSet } from './useAdminCatalog';

const dateFormat = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'short' });

function SetRow({
  set,
  busy,
  syncing,
  toggling,
  onSync,
  onToggle,
}: {
  set: AdminSet;
  busy: boolean;
  syncing: boolean;
  toggling: boolean;
  onSync: () => void;
  onToggle: () => void;
}) {
  const { t } = useTranslation();
  return (
    <tr>
      <td>
        <b>{set.code}</b>
      </td>
      <td>{set.name}</td>
      <td>{formatReleaseDate(set.releaseDate) ?? '—'}</td>
      <td>
        <SetStatusBadge status={set.status} />
        {set.enabledByAdmin && <span className="badge"> {t('admin.catalog.enabled')}</span>}
      </td>
      <td>{set.followers}</td>
      <td>{set.contentSyncedAt ? dateFormat.format(new Date(set.contentSyncedAt)) : t('admin.never')}</td>
      <td>{set.syncError && <span className="form-err">{set.syncError}</span>}</td>
      <td>
        <div className="row-actions">
          <BusyButton className="btn ghost" type="button" busy={syncing} disabled={busy} onClick={onSync}>
            {t('admin.catalog.resync')}
          </BusyButton>
          <BusyButton className="btn ghost" type="button" busy={toggling} disabled={busy} onClick={onToggle}>
            {set.enabledByAdmin ? t('admin.catalog.disable') : t('admin.catalog.enable')}
          </BusyButton>
          <Link className="btn ghost" to={`/admin/catalogue/${set.id}`}>
            {t('admin.catalog.pricing')}
          </Link>
        </div>
      </td>
    </tr>
  );
}

export function AdminCatalogPage() {
  const { t } = useTranslation();
  const [search, setSearch] = useState('');
  const [queued, setQueued] = useState(false);
  const games = useGames();
  const [params, setParams] = useSearchParams();
  // Jeu choisi (gardé dans l'adresse), sinon le premier jeu proposé.
  // Un jeu inconnu de l'adresse ramène au premier jeu.
  const requested = params.get('game');
  const game = games.data?.some((g) => g.code === requested) ? (requested ?? undefined) : games.data?.[0]?.code;
  const sets = useAdminSets(game, search);
  const actions = useCatalogActions(game);

  const error = [actions.syncGame, actions.refreshPrices, actions.syncSet, actions.setEnabled, sets, games]
    .map((q) => q.error)
    .find(Boolean);
  const busy = Object.values(actions).some((m) => m.isPending);
  const queue = { onSuccess: () => setQueued(true) };
  // Le message de mise en file ne vaut que pour l'action qui vient de réussir.
  const start = () => setQueued(false);

  return (
    <>
      <h1>{t('admin.catalog.title')}</h1>
      {games.data && (
        <label className="field">
          <span>{t('admin.catalog.game')}</span>
          <select
            className="input"
            value={game ?? ''}
            onChange={(e) => {
              setQueued(false);
              setParams({ game: e.target.value });
            }}
          >
            {games.data.map((g) => (
              <option key={g.code} value={g.code}>
                {g.name}
              </option>
            ))}
          </select>
        </label>
      )}
      <div className="row-actions">
        <BusyButton
          className="btn"
          type="button"
          busy={actions.syncGame.isPending}
          disabled={busy || game === undefined}
          onClick={() => {
            start();
            actions.syncGame.mutate(undefined, queue);
          }}
        >
          {t('admin.catalog.syncGame')}
        </BusyButton>
        <BusyButton
          className="btn ghost"
          type="button"
          busy={actions.refreshPrices.isPending}
          disabled={busy || game === undefined}
          onClick={() => {
            start();
            actions.refreshPrices.mutate(undefined, queue);
          }}
        >
          {t('admin.catalog.refreshPrices')}
        </BusyButton>
      </div>
      {queued && (
        <p className="note" role="status">
          {t('admin.catalog.queued')}
        </p>
      )}
      {error && (
        <p className="form-err" role="alert">
          {errorText(t, error)}
        </p>
      )}

      <section className="card">
        <label className="field">
          <span>{t('admin.catalog.search')}</span>
          <input className="input" type="search" value={search} onChange={(e) => setSearch(e.target.value)} />
        </label>
        {(games.isPending || (game !== undefined && sets.isPending)) && !error && (
          <Loading label={t('app.loading')}>
            <TableSkeleton columns={8} />
          </Loading>
        )}
        {sets.data &&
          (sets.data.length === 0 ? (
            <p>{t('admin.catalog.empty')}</p>
          ) : (
            <div className="table-wrap">
              <table className="users">
                <thead>
                  <tr>
                    <th>{t('admin.catalog.col.code')}</th>
                    <th>{t('admin.catalog.col.name')}</th>
                    <th>{t('admin.catalog.col.release')}</th>
                    <th>{t('admin.col.status')}</th>
                    <th>{t('admin.catalog.col.followers')}</th>
                    <th>{t('admin.catalog.col.synced')}</th>
                    <th>{t('admin.catalog.col.error')}</th>
                    <th>{t('admin.col.actions')}</th>
                  </tr>
                </thead>
                <tbody>
                  {sets.data.map((set) => (
                    <SetRow
                      key={set.id}
                      set={set}
                      busy={busy}
                      syncing={actions.syncSet.isPending && actions.syncSet.variables === set.id}
                      toggling={actions.setEnabled.isPending && actions.setEnabled.variables.id === set.id}
                      onSync={() => {
                        start();
                        actions.syncSet.mutate(set.id, queue);
                      }}
                      onToggle={() => {
                        start();
                        actions.setEnabled.mutate({ id: set.id, enabled: !set.enabledByAdmin });
                      }}
                    />
                  ))}
                </tbody>
              </table>
            </div>
          ))}
      </section>
    </>
  );
}
