import { type FormEvent, useId, useState } from 'react';
import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { ApiError } from '../../api/client';
import { errorText } from '../../api/errors';
import type { SetSummary, YugipediaSet } from '../../api/types';
import { BusyButton } from '../../components/BusyButton';
import { SetCode } from './SetCode';
import { formatReleaseDate } from './format';
import { useAddYugipediaSet, useYugipediaLookUp } from './useYugipediaSets';

interface YugipediaAddProps {
  game: string;
  /** L'extension vient d'être ajoutée : la page la montre dans les résultats, avec « Suivre ». */
  onAdded(set: SetSummary): void;
}

/** Id de l'extension du catalogue qu'est déjà la liste choisie (409 set_exists). */
function existingSetId(error: unknown): string | undefined {
  return error instanceof ApiError && error.code === 'set_exists' && typeof error.problem.setId === 'string' ? error.problem.setId : undefined;
}

/**
 * Ajout d'une extension Yu-Gi-Oh! absente du catalogue (extension japonaise, pack de jetons...) depuis Yugipedia :
 * un code ou un nom de page, puis le choix parmi les listes trouvées (un code peut en désigner plusieurs).
 */
export function YugipediaAdd({ game, onAdded }: YugipediaAddProps) {
  const { t } = useTranslation();
  const ids = useId();
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState('');
  const [searched, setSearched] = useState('');
  const [added, setAdded] = useState<SetSummary | null>(null);
  const lookUp = useYugipediaLookUp(game);
  const add = useAddYugipediaSet(game);
  const busy = lookUp.isPending || add.isPending;

  function onSearch(event: FormEvent) {
    event.preventDefault();
    const q = query.trim();
    if (q === '' || busy) {
      return;
    }
    setAdded(null);
    add.reset();
    setSearched(q);
    lookUp.mutate(q);
  }

  function onAdd(candidate: YugipediaSet) {
    setAdded(null);
    add.mutate(candidate.reference, {
      onSuccess: (set) => {
        setAdded(set);
        onAdded(set);
      },
    });
  }

  if (!open) {
    return (
      <p>
        <button type="button" className="btn ghost" aria-expanded={false} onClick={() => setOpen(true)}>
          {t('catalog.yugipedia.open')}
        </button>
      </p>
    );
  }

  const error = lookUp.error ?? add.error;
  const existing = existingSetId(add.error);

  return (
    <div className="stack yugipedia-add">
      <form role="search" aria-label={t('catalog.yugipedia.open')} className="toolbar" onSubmit={onSearch}>
        <div className="field">
          <label htmlFor={`${ids}-query`}>{t('catalog.yugipedia.query')}</label>
          <input
            id={`${ids}-query`}
            aria-describedby={`${ids}-hint`}
            className="input"
            type="search"
            maxLength={150}
            value={query}
            placeholder="SK2, TKN3…"
            onChange={(event) => setQuery(event.target.value)}
          />
          <small id={`${ids}-hint`}>{t('catalog.yugipedia.hint')}</small>
        </div>
        <BusyButton type="submit" className="btn" busy={lookUp.isPending} disabled={busy || query.trim() === ''}>
          {t('catalog.yugipedia.search')}
        </BusyButton>
      </form>

      {error && (
        <p className="form-err" role="alert">
          {existing ? t('errors.set_exists') : errorText(t, error)}
          {existing && (
            <>
              {' '}
              <Link to={`/extensions/${existing}`}>{t('catalog.yugipedia.view')}</Link>
            </>
          )}
        </p>
      )}
      {added && (
        <p className="form-ok" role="status">
          {t('catalog.yugipedia.added', { code: added.code })} <Link to={`/extensions/${added.id}`}>{t('catalog.yugipedia.view')}</Link>
        </p>
      )}

      {lookUp.data &&
        (lookUp.data.length === 0 ? (
          <p className="note">{t('catalog.yugipedia.none', { query: searched })}</p>
        ) : (
          <ul className="set-list" aria-label={t('catalog.yugipedia.found')}>
            {lookUp.data.map((candidate) => {
              const released = formatReleaseDate(candidate.releaseDate);
              return (
                <li key={candidate.reference} className="set-row">
                  <span className="set-row__main">
                    <SetCode code={candidate.code} region={candidate.region} />
                    <span className="set-row__name">{candidate.name}</span>
                  </span>
                  <span className="set-row__meta">
                    <span className="note">{t('catalog.cardCount', { count: candidate.cardCount })}</span>
                    {released && <span className="note">{t('catalog.released', { date: released })}</span>}
                  </span>
                  {candidate.addable ? (
                    <BusyButton
                      type="button"
                      className="btn primary"
                      busy={add.isPending && add.variables === candidate.reference}
                      disabled={busy}
                      onClick={() => onAdd(candidate)}
                    >
                      {t('catalog.yugipedia.add')}
                    </BusyButton>
                  ) : candidate.refusal === 'exists' && candidate.existingSetId ? (
                    <Link className="btn ghost" to={`/extensions/${candidate.existingSetId}`}>
                      {t('catalog.yugipedia.existing', { code: candidate.existingSetCode ?? candidate.code })}
                    </Link>
                  ) : (
                    <span className="note">{t(`catalog.yugipedia.refusal.${candidate.refusal ?? 'unfit_code'}`)}</span>
                  )}
                </li>
              );
            })}
          </ul>
        ))}
    </div>
  );
}
