import { useId, useRef, useState, type KeyboardEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { ApiError } from '../../api/client';
import { errorText } from '../../api/errors';
import { CARD_LANGUAGES, type CardLanguage, type QuickEntryRejection, type SetDetail } from '../../api/types';
import { BusyButton } from '../../components/BusyButton';
import { Dialog } from '../../components/Dialog';
import { useToast } from '../../components/toast';
import { useGuarded } from '../../hooks/useGuarded';
import { cardName, rarityClass, type Rarity } from './binderFilters';
import { BatchHistory } from './BatchHistory';
import { FinishLabel } from './RarityChip';
import { newClientRequestId, useCollectionMutations, useUndoBatch } from './useCollectionMutations';
import { useQuickEntryPreview } from './useQuickEntryPreview';

interface QuickEntryDialogProps {
  set: SetDetail;
  /** Raretés de l'extension, de la plus courante à la plus rare. */
  rarities: Rarity[];
  defaultLanguage: CardLanguage;
  onClose(): void;
}

/** Refus renvoyés par le serveur (422 quick_entry_invalid), si l'aperçu n'avait pas vu le problème. */
function rejectedOf(error: unknown): QuickEntryRejection[] {
  if (!(error instanceof ApiError) || error.code !== 'quick_entry_invalid' || !Array.isArray(error.problem.rejected)) {
    return [];
  }
  return error.problem.rejected as QuickEntryRejection[];
}

/** Ajout rapide : saisie libre analysée par le serveur, aperçu, envoi en un lot, historique des lots. */
export function QuickEntryDialog({ set, rarities, defaultLanguage, onClose }: QuickEntryDialogProps) {
  const { t } = useTranslation();
  const ids = useId();
  const toast = useToast();
  const { recordQuickEntry } = useCollectionMutations();
  const { undoBatch } = useUndoBatch();
  const { busy, run } = useGuarded();
  const field = useRef<HTMLTextAreaElement>(null);
  const attempt = useRef<{ key: string; clientRequestId: string } | null>(null);
  const [text, setText] = useState('');
  const [language, setLanguage] = useState<CardLanguage>(defaultLanguage);
  const [failure, setFailure] = useState<{ text: string; error: unknown } | null>(null);
  const preview = useQuickEntryPreview(set.id, text);

  // L'échec d'un envoi vaut pour le texte envoyé ; dès que le texte change, l'aperçu reprend la main.
  const sendError = failure !== null && failure.text === text ? failure.error : null;
  const serverRejected = rejectedOf(sendError);
  const lines = serverRejected.length > 0 ? [] : (preview.data?.lines ?? []);
  const rejected = serverRejected.length > 0 ? serverRejected : (preview.data?.rejected ?? []);
  const copies = lines.reduce((sum, line) => sum + line.quantity, 0);
  // Un aperçu périmé (texte modifié depuis, ou demande en cours) ne garantit plus ce qui sera ajouté.
  const canAdd = !busy && !preview.stale && text.trim() !== '' && lines.length > 0 && rejected.length === 0;

  let message: { text: string; warn: boolean } | null = null;
  if (rejected.length > 0) {
    message = { text: t('quickEntry.fixRejected'), warn: true };
  } else if (sendError) {
    message = { text: errorText(t, sendError), warn: true };
  } else if (preview.error) {
    message = { text: errorText(t, preview.error), warn: true };
  } else if (lines.length > 0) {
    message = { text: t('quickEntry.toAdd', { count: copies }), warn: false };
  }

  function add() {
    if (!canAdd) {
      return;
    }
    const submitted = text;
    // Relancer la même action (même texte, même langue) renvoie le même identifiant : le serveur ne l'applique qu'une fois.
    const key = `${language}\n${submitted}`;
    if (attempt.current?.key !== key) {
      attempt.current = { key, clientRequestId: newClientRequestId() };
    }
    const { clientRequestId } = attempt.current;
    void run(async () => {
      try {
        const batch = await recordQuickEntry.mutateAsync({ setId: set.id, language, text: submitted, clientRequestId });
        attempt.current = null;
        setFailure(null);
        setText('');
        toast({
          message: t('quickEntry.added', { count: batch.totalApplied }),
          action: { label: t('collection.undo'), onAction: () => void undoBatch(batch) },
        });
      } catch (error) {
        setFailure({ text: submitted, error });
      }
      field.current?.focus();
    });
  }

  function onKeyDown(event: KeyboardEvent<HTMLTextAreaElement>) {
    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
      event.preventDefault();
      add();
    }
  }

  return (
    <Dialog
      title={t('quickEntry.title')}
      subtitle={`${set.name} (${set.code})`}
      onClose={onClose}
      initialFocus={field}
      className="qe"
    >
      <div className="qe__body">
        <div className="qe__entry">
          <div className="field">
            <label htmlFor={`${ids}-text`}>{t('quickEntry.text')}</label>
            <textarea
              id={`${ids}-text`}
              ref={field}
              className="input qe__text"
              rows={4}
              spellCheck={false}
              autoComplete="off"
              value={text}
              aria-describedby={`${ids}-msg`}
              onChange={(event) => setText(event.target.value)}
              onKeyDown={onKeyDown}
            />
          </div>
          <div className="field">
            <label htmlFor={`${ids}-lang`}>{t('quickEntry.language')}</label>
            <select
              id={`${ids}-lang`}
              className="input"
              value={language}
              onChange={(event) => setLanguage(event.target.value as CardLanguage)}
            >
              {CARD_LANGUAGES.map((code) => (
                <option key={code} value={code}>
                  {t(`languages.${code}`)}
                </option>
              ))}
            </select>
          </div>

          {(lines.length > 0 || rejected.length > 0) && (
            <ul className="qe__preview" aria-label={t('quickEntry.preview')}>
              {lines.map((line, index) => (
                <li key={`${line.printingId}:${index}`}>
                  <span
                    className={`rarity r-${rarityClass(line.rarityCode)}`}
                    title={cardName({ names: line.cardNames, number: line.number }, defaultLanguage)}
                  >
                    {t('quickEntry.line', { number: line.number, rarity: line.rarityShortLabel, quantity: line.quantity })}
                    {line.finish !== 'normal' && (
                      <>
                        {' · '}
                        <FinishLabel finish={line.finish} />
                      </>
                    )}
                  </span>
                </li>
              ))}
              {rejected.map((item, index) => (
                <li key={`rejected:${index}`} className="qe__rejected">
                  <span className="qe__token">{`? ${item.token}`}</span>
                  <span className="qe__reason">{t(`quickEntry.reasons.${item.reason}`, { defaultValue: item.reason })}</span>
                </li>
              ))}
            </ul>
          )}
          <p id={`${ids}-msg`} className={message?.warn ? 'qe__msg form-err' : 'qe__msg note'} aria-live="polite">
            {message?.text}
          </p>

          <div className="qe__actions">
            <BusyButton type="button" className="btn primary" busy={busy} disabled={!canAdd} onClick={add}>
              {t('quickEntry.add')}
            </BusyButton>
            <span className="note">{t('quickEntry.shortcut')}</span>
          </div>
        </div>

        <aside className="qe__side">
          <SyntaxReminder set={set} rarities={rarities} />
          <BatchHistory />
        </aside>
      </div>
    </Dialog>
  );
}

/**
 * Rappel de syntaxe, construit à partir de la première carte et des raretés de l'extension. Les modèles de syntaxe
 * sont des textes du jeu (`games.<jeu>.quickEntrySyntax`) et chaque rareté montre son `quickHint`, jamais son code :
 * aucune règle de jeu dans l'interface. Un jeu peut aussi définir un exemple de finition (`finish` et `finishCaption`),
 * affiché même sans indication de rareté. Une rareté sans indication n'est pas listée.
 */
function SyntaxReminder({ set, rarities }: { set: SetDetail; rarities: Rarity[] }) {
  const { t, i18n } = useTranslation();
  const titleId = useId();
  const syntax = `games.${set.game}.quickEntrySyntax`;
  const first = set.cards[0];
  const hinted = rarities.filter((rarity): rarity is Rarity & { quickHint: string } => Boolean(rarity.quickHint));
  const examples: { code: string; text: string }[] = [];

  if (first && i18n.exists(`${syntax}.one`)) {
    const firstRarity = first.printings[0]?.rarity;
    examples.push({ code: t(`${syntax}.one`, { number: first.number }), text: t('quickEntry.syntax.one', { rarity: firstRarity?.shortLabel ?? '' }) });
    examples.push({ code: t(`${syntax}.copies`, { number: first.number }), text: t('quickEntry.syntax.copies') });
    // « Même carte » ajoute une autre version : une autre rareté de la première carte, sinon une autre de l'extension.
    const other = (rarity: Rarity) => rarity.code !== firstRarity?.code && Boolean(rarity.quickHint);
    const sameCard =
      first.printings.map((printing) => printing.rarity).filter(other).at(-1) ?? hinted.filter(other).at(-1) ?? hinted.at(-1);
    if (sameCard?.quickHint) {
      examples.push({ code: t(`${syntax}.sameCard`, { hint: sameCard.quickHint }), text: t('quickEntry.syntax.sameCard') });
    }
    if (i18n.exists(`${syntax}.finish`)) {
      examples.push({ code: t(`${syntax}.finish`, { number: first.number }), text: t(`${syntax}.finishCaption`) });
    }
  }
  for (const rarity of hinted) {
    examples.push({ code: rarity.quickHint, text: rarity.label });
  }
  if (examples.length === 0) {
    return null;
  }

  return (
    <section className="qe-syntax">
      <h3 id={titleId}>{t('quickEntry.syntax.title')}</h3>
      <ul aria-labelledby={titleId}>
        {examples.map((example) => (
          <li key={`${example.code}:${example.text}`}>
            <code>{example.code}</code> {example.text}
          </li>
        ))}
      </ul>
    </section>
  );
}
