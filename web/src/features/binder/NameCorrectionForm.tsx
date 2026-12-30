import { useId, useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { BusyButton } from '../../components/BusyButton';
import { errorText } from '../../api/errors';
import { CARD_LANGUAGES, type CardLanguage, type CatalogCard } from '../../api/types';
import { useMyNameCorrections, useProposeName } from './useNameCorrections';

interface NameCorrectionFormProps {
  card: CatalogCard;
  /** Langue des cartes de l'utilisateur, choisie au départ. */
  language: CardLanguage;
}

/** « Proposer une correction du nom » : propositions en attente de la carte, lien, puis petit formulaire replié. */
export function NameCorrectionForm({ card, language }: NameCorrectionFormProps) {
  const { t } = useTranslation();
  const [open, setOpen] = useState(false);
  const [chosen, setChosen] = useState<CardLanguage>(language);
  const [name, setName] = useState(card.names[language] ?? '');
  const [error, setError] = useState<unknown>(null);
  const [sent, setSent] = useState(false);
  const languageId = useId();
  const nameId = useId();
  const propose = useProposeName(card.id);
  const mine = useMyNameCorrections();
  const pending = (mine.data ?? []).filter((item) => item.cardId === card.id && item.status === 'pending');

  function pick(code: CardLanguage) {
    setChosen(code);
    setName(card.names[code] ?? '');
  }

  async function submit(event: FormEvent) {
    event.preventDefault();
    setError(null);
    setSent(false);
    try {
      await propose.mutateAsync({ language: chosen, name });
      setOpen(false);
      setSent(true);
    } catch (e) {
      setError(e);
    }
  }

  return (
    <div className="zoom__correction stack">
      {pending.map((item) => (
        <p key={item.id} className="note">
          {t('correction.pending', { language: t(`languages.${item.language}`), name: item.proposedName })}
        </p>
      ))}
      {sent && (
        <p className="form-ok" role="status">
          {t('correction.sent')}
        </p>
      )}
      {!open ? (
        <div>
          <button
            type="button"
            className="btn ghost"
            onClick={() => {
              setSent(false);
              setOpen(true);
            }}
          >
            {t('correction.open')}
          </button>
        </div>
      ) : (
        <form className="stack" onSubmit={(event) => void submit(event)} noValidate>
          <div className="field">
            <label htmlFor={languageId}>{t('correction.language')}</label>
            <select id={languageId} className="input" value={chosen} onChange={(event) => pick(event.target.value as CardLanguage)}>
              {CARD_LANGUAGES.map((code) => (
                <option key={code} value={code}>
                  {t(`languages.${code}`)}
                </option>
              ))}
            </select>
          </div>
          <div className="field">
            <label htmlFor={nameId}>{t('correction.name')}</label>
            <input id={nameId} className="input" type="text" value={name} maxLength={100} onChange={(event) => setName(event.target.value)} />
          </div>
          {error != null && (
            <p className="form-err" role="alert">
              {errorText(t, error)}
            </p>
          )}
          <div className="row-actions">
            <BusyButton type="submit" className="btn primary" busy={propose.isPending}>
              {t('correction.send')}
            </BusyButton>
            <button
              type="button"
              className="btn ghost"
              onClick={() => {
                setOpen(false);
                setError(null);
              }}
            >
              {t('common.cancel')}
            </button>
          </div>
        </form>
      )}
    </div>
  );
}
