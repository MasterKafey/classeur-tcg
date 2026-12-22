import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ApiError } from '../../api/client';
import { BusyButton } from '../../components/BusyButton';
import { Loading } from '../../components/loading/Loading';
import { TableSkeleton } from '../../components/loading/Skeleton';
import { errorText } from '../../api/errors';
import {
  useAdminCorrections,
  useDecideCorrection,
  type CorrectionFilter,
  type NameCorrection,
} from './useAdminCorrections';

const dateFormat = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'short' });

function CorrectionRow({
  correction,
  busy,
  deciding,
  onDecide,
}: {
  correction: NameCorrection;
  busy: boolean;
  /** The action being applied to this correction, if any. */
  deciding: 'accept' | 'reject' | null;
  onDecide: (action: 'accept' | 'reject', name?: string) => void;
}) {
  const { t } = useTranslation();
  const [name, setName] = useState(correction.proposedName);
  const pending = correction.status === 'pending';

  return (
    <tr>
      <td>
        <b>
          {correction.setCode} {correction.cardNumber}
        </b>
      </td>
      <td>{correction.englishName}</td>
      <td>
        <span>{correction.currentName ?? t('admin.corrections.noCurrent')}</span> <span aria-hidden="true">→</span> <b>{correction.proposedName}</b>
        {correction.acceptedName && correction.acceptedName !== correction.proposedName && (
          <span className="note"> ({correction.acceptedName})</span>
        )}
      </td>
      <td>{t(`languages.${correction.language}`, { defaultValue: correction.language })}</td>
      <td>{correction.proposedByName ?? t('admin.corrections.deletedAccount')}</td>
      <td>{dateFormat.format(new Date(correction.proposedAt))}</td>
      <td>
        <span className="badge">{t(`correction.status.${correction.status}`, { defaultValue: correction.status })}</span>
      </td>
      <td>
        {pending && (
          <>
            <input
              className="input"
              aria-label={t('admin.corrections.nameLabel')}
              value={name}
              maxLength={100}
              onChange={(e) => setName(e.target.value)}
            />
            <div className="row-actions">
              <BusyButton
                className="btn"
                type="button"
                busy={deciding === 'accept'}
                disabled={busy}
                onClick={() => onDecide('accept', name === correction.proposedName ? undefined : name)}
              >
                {t('admin.corrections.accept')}
              </BusyButton>
              <BusyButton
                className="btn ghost"
                type="button"
                busy={deciding === 'reject'}
                disabled={busy}
                onClick={() => onDecide('reject')}
              >
                {t('admin.corrections.reject')}
              </BusyButton>
            </div>
          </>
        )}
      </td>
    </tr>
  );
}

export function AdminCorrectionsPage() {
  const { t } = useTranslation();
  const [status, setStatus] = useState<CorrectionFilter>('pending');
  const [page, setPage] = useState(1);
  const corrections = useAdminCorrections(status, page);
  const decide = useDecideCorrection();

  const data = corrections.data;
  const lastPage = data ? Math.max(1, Math.ceil(data.total / data.perPage)) : 1;
  const decideError = decide.error;
  const alreadyDecided = decideError instanceof ApiError && decideError.code === 'correction_decided';

  // Une erreur de décision ne vaut que pour la liste affichée : on l'efface au changement de filtre ou de page.
  function goTo(nextStatus: CorrectionFilter, nextPage: number) {
    decide.reset();
    setStatus(nextStatus);
    setPage(nextPage);
  }

  return (
    <>
      <h1>{t('admin.corrections.title')}</h1>
      <div className="row-actions" role="group" aria-label={t('admin.corrections.filter')}>
        {(['pending', 'all'] as const).map((value) => (
          <button
            key={value}
            type="button"
            className={status === value ? 'btn' : 'btn ghost'}
            aria-pressed={status === value}
            onClick={() => goTo(value, 1)}
          >
            {t(`admin.corrections.filters.${value}`)}
          </button>
        ))}
      </div>

      {decideError && (
        <p className="form-err" role="alert">
          {alreadyDecided ? t('admin.corrections.alreadyDecided') : errorText(t, decideError)}
        </p>
      )}
      {corrections.error && (
        <p className="form-err" role="alert">
          {errorText(t, corrections.error)}
        </p>
      )}

      {corrections.isPending && !corrections.error && (
        <section className="card">
          <Loading label={t('app.loading')}>
            <TableSkeleton columns={8} />
          </Loading>
        </section>
      )}
      {data && (
        <section className="card">
          <p className="note">{t('admin.corrections.total', { count: data.total })}</p>
          {data.items.length === 0 ? (
            <p>{t('admin.corrections.empty')}</p>
          ) : (
            <div className="table-wrap">
              <table className="users">
                <thead>
                  <tr>
                    <th>{t('admin.corrections.col.card')}</th>
                    <th>{t('admin.corrections.col.english')}</th>
                    <th>{t('admin.corrections.col.change')}</th>
                    <th>{t('admin.corrections.col.language')}</th>
                    <th>{t('admin.corrections.col.author')}</th>
                    <th>{t('admin.corrections.col.date')}</th>
                    <th>{t('admin.col.status')}</th>
                    <th>{t('admin.col.actions')}</th>
                  </tr>
                </thead>
                <tbody>
                  {data.items.map((item) => (
                    <CorrectionRow
                      key={item.id}
                      correction={item}
                      busy={decide.isPending}
                      deciding={decide.isPending && decide.variables.id === item.id ? decide.variables.action : null}
                      onDecide={(action, name) => decide.mutate({ id: item.id, action, name })}
                    />
                  ))}
                </tbody>
              </table>
            </div>
          )}
          <div className="row-actions">
            <button className="btn ghost" type="button" disabled={page <= 1} onClick={() => goTo(status, page - 1)}>
              {t('common.previous')}
            </button>
            <span className="note">{t('admin.page', { page })}</span>
            <button className="btn ghost" type="button" disabled={page >= lastPage} onClick={() => goTo(status, page + 1)}>
              {t('common.next')}
            </button>
          </div>
        </section>
      )}
    </>
  );
}
