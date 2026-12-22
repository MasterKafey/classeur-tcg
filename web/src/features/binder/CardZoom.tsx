import { useEffect, useId, useState } from 'react';
import { useTranslation } from 'react-i18next';
import type { TFunction } from 'i18next';
import { errorText } from '../../api/errors';
import { CARD_LANGUAGES, type CardLanguage, type CatalogCard, type Holding } from '../../api/types';
import { Dialog } from '../../components/Dialog';
import { useToast } from '../../components/toast';
import { cardName, isApiImage, type Printing } from './binderFilters';
import { RarityChip } from './RarityChip';
import { newClientRequestId, useCollectionMutations, useUndoBatch } from './useCollectionMutations';

/** « Monstre · Effet » : famille puis étiquettes de la carte, traduites par jeu (les clés viennent des données). */
export function typeLine(t: TFunction, game: string, attributes: CatalogCard['attributes']): string {
  const parts: string[] = [];
  const { family, tags } = attributes;
  if (typeof family === 'string') {
    parts.push(t(`games.${game}.family.${family}`, { defaultValue: family }));
  }
  if (Array.isArray(tags)) {
    for (const tag of tags) {
      if (typeof tag === 'string') {
        parts.push(t(`games.${game}.tags.${tag}`, { defaultValue: tag }));
      }
    }
  }
  return parts.join(' · ');
}

interface CardZoomProps {
  card: CatalogCard;
  game: string;
  setId: string;
  /** Possessions de l'extension (toutes langues). */
  holdings: Holding[];
  /** Langue des cartes de l'utilisateur : nom affiché et langue choisie au départ. */
  language: CardLanguage;
  /** Nombre d'éléments parcourus par précédent / suivant. */
  count: number;
  onPrevious(): void;
  onNext(): void;
  onClose(): void;
}

/** Zoom d'une carte : grande image, versions avec leurs quantités par langue et ajustement −/+ de la langue choisie. */
export function CardZoom({ card, game, setId, holdings, language, count, onPrevious, onNext, onClose }: CardZoomProps) {
  const { t } = useTranslation();
  const [selected, setSelected] = useState<CardLanguage>(language);
  const languageId = useId();
  const name = cardName(card, language);
  const english = card.names.en;
  const type = typeLine(t, game, card.attributes);
  const image = isApiImage(card.imageUrl);

  useEffect(() => {
    function onKeyDown(event: KeyboardEvent) {
      const target = event.target;
      const typing = target instanceof HTMLElement && ['SELECT', 'INPUT', 'TEXTAREA'].includes(target.tagName);
      if (typing || event.altKey || event.ctrlKey || event.metaKey) {
        return;
      }
      if (event.key === 'ArrowLeft') {
        event.preventDefault();
        onPrevious();
      } else if (event.key === 'ArrowRight') {
        event.preventDefault();
        onNext();
      }
    }
    document.addEventListener('keydown', onKeyDown);
    return () => document.removeEventListener('keydown', onKeyDown);
  }, [onPrevious, onNext]);

  return (
    <Dialog title={name} subtitle={english && english !== name ? english : undefined} onClose={onClose} className="zoom">
      <div className="zoom__body">
        <div className="zoom__visual">
          {image ? (
            <img className="zoom__image" src={card.imageUrl ?? undefined} alt={name} width={421} height={614} />
          ) : (
            <div className="zoom__image" aria-hidden="true" />
          )}
        </div>
        <div className="zoom__info">
          <p className="zoom__number">
            <span className="binder-item__number">{card.number}</span>
          </p>
          {type && <p className="zoom__type">{type}</p>}
          <div className="field">
            <label htmlFor={languageId}>{t('zoom.language')}</label>
            <select id={languageId} value={selected} onChange={(event) => setSelected(event.target.value as CardLanguage)}>
              {CARD_LANGUAGES.map((code) => (
                <option key={code} value={code}>
                  {t(`languages.${code}`)}
                </option>
              ))}
            </select>
          </div>
          {card.printings.length > 0 && (
            <ul className="zoom__versions" aria-label={t('zoom.versions')}>
              {card.printings.map((printing) => (
                <VersionRow
                  key={printing.id}
                  printing={printing}
                  setId={setId}
                  language={selected}
                  holdings={holdings.filter((holding) => holding.printingId === printing.id)}
                />
              ))}
            </ul>
          )}
          <div className="zoom__nav">
            <button type="button" className="btn ghost" disabled={count < 2} onClick={onPrevious}>
              {t('zoom.previous')}
            </button>
            <button type="button" className="btn ghost" disabled={count < 2} onClick={onNext}>
              {t('zoom.next')}
            </button>
          </div>
        </div>
      </div>
    </Dialog>
  );
}

interface VersionRowProps {
  printing: Printing;
  setId: string;
  language: CardLanguage;
  /** Possessions de cette version seulement. */
  holdings: Holding[];
}

function VersionRow({ printing, setId, language, holdings }: VersionRowProps) {
  const { t } = useTranslation();
  const toast = useToast();
  const { adjust } = useCollectionMutations();
  const { undoBatch } = useUndoBatch();
  const rarity = printing.rarity.shortLabel;
  const quantityIn = (code: CardLanguage) => holdings.find((holding) => holding.language === code)?.quantity ?? 0;
  const current = quantityIn(language);
  const owned = CARD_LANGUAGES.map((code) => ({ code, quantity: quantityIn(code) })).filter((entry) => entry.quantity > 0);

  async function change(delta: 1 | -1) {
    try {
      const batch = await adjust.mutateAsync({
        setId,
        printingId: printing.id,
        language,
        delta,
        clientRequestId: newClientRequestId(),
      });
      toast({
        message: t(delta > 0 ? 'zoom.added' : 'zoom.removed', { rarity }),
        action: { label: t('collection.undo'), onAction: () => void undoBatch(batch) },
      });
    } catch (error) {
      toast({ message: errorText(t, error), tone: 'error' });
    }
  }

  return (
    <li className="zoom__version">
      <RarityChip rarity={printing.rarity} />
      <span className="zoom__owned">
        {owned.length === 0
          ? t('zoom.none')
          : owned.map((entry) => (
              <span key={entry.code}>{t('zoom.owned', { language: entry.code.toUpperCase(), count: entry.quantity })}</span>
            ))}
      </span>
      <span className="zoom__stepper">
        <button
          type="button"
          className="btn ghost"
          aria-label={t('zoom.remove', { rarity })}
          disabled={current === 0}
          onClick={() => void change(-1)}
        >
          −
        </button>
        <output aria-label={t('zoom.quantity', { language: t(`languages.${language}`).toLocaleLowerCase('fr'), rarity })}>{current}</output>
        <button type="button" className="btn ghost" aria-label={t('zoom.add', { rarity })} onClick={() => void change(1)}>
          +
        </button>
      </span>
    </li>
  );
}
