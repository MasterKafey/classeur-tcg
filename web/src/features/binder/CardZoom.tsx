import { useEffect, useId, useState } from 'react';
import { useTranslation } from 'react-i18next';
import type { TFunction } from 'i18next';
import { errorText } from '../../api/errors';
import { CARD_LANGUAGES, type CardLanguage, type CatalogCard, type Holding } from '../../api/types';
import { SidePanel } from '../../components/SidePanel';
import { useToast } from '../../components/toast';
import { formatCents } from '../../lib/money';
import { PricePanel } from '../pricing/PricePanel';
import type { PriceView } from '../pricing/usePrices';
import { cardName, isApiImage, type Printing } from './binderFilters';
import { cardImageSize } from './cardImage';
import { NameCorrectionForm } from './NameCorrectionForm';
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
  /** Dernière cote de chaque version cotée de l'extension (absente tant qu'elle n'est pas chargée). */
  prices?: Record<string, PriceView>;
  /** Langue des cartes de l'utilisateur : nom affiché et langue choisie au départ. */
  language: CardLanguage;
  /** Version de la tuile cliquée : sélectionnée au départ, à chaque carte (la première sans elle). */
  initialPrintingId?: string;
  /** Nombre d'éléments parcourus par précédent / suivant. */
  count: number;
  /** Modal bottom drawer (narrow screens) instead of the side panel beside the grid. */
  modal: boolean;
  /** Set aside while another dialog (quick entry) is open: hidden and inert, its state kept. */
  suspended?: boolean;
  onPrevious(): void;
  onNext(): void;
  onClose(): void;
}

/**
 * Zoom d'une carte, dans un panneau latéral à côté de la grille (ou un tiroir modal sur mobile) : grande image, versions avec leurs quantités par langue, leur cote et l'ajustement −/+ de la langue
 * choisie, puis le panneau « Cote » de la version sélectionnée (celle de la tuile cliquée, sinon la première, à chaque carte).
 */
export function CardZoom({ card, game, setId, holdings, prices = {}, language, initialPrintingId, count, modal, suspended = false, onPrevious, onNext, onClose }: CardZoomProps) {
  const { t } = useTranslation();
  const [selected, setSelected] = useState<CardLanguage>(language);
  const [picked, setPicked] = useState<string | null>(null);
  // Changing card or tile (previous / next) forgets the version picked inside the zoom
  const origin = `${card.id}:${initialPrintingId ?? ''}`;
  const [lastOrigin, setLastOrigin] = useState(origin);
  if (lastOrigin !== origin) {
    setLastOrigin(origin);
    setPicked(null);
  }
  const selectedPrinting =
    card.printings.find((printing) => printing.id === (picked ?? initialPrintingId)) ?? card.printings[0];
  const languageId = useId();
  const name = cardName(card, language);
  const english = card.names.en;
  const type = typeLine(t, game, card.attributes);
  const imageUrl = selectedPrinting?.imageUrl ?? card.imageUrl;
  const image = isApiImage(imageUrl);
  const size = cardImageSize(game);

  useEffect(() => {
    function onKeyDown(event: KeyboardEvent) {
      const target = event.target;
      const typing = target instanceof HTMLElement && ['SELECT', 'INPUT', 'TEXTAREA'].includes(target.tagName);
      if (suspended || typing || event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey) {
        return;
      }
      // The panel is not modal: only arrows typed in it, on the card grid, or with the focus lost on the page body are
      // for it (not the sidebar, not another dialog).
      const onPage = target === document.body;
      if (!onPage && (!(target instanceof Element) || target.closest('.zoom, .binder-grid') === null)) {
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
  }, [suspended, onPrevious, onNext]);

  return (
    <SidePanel
      title={name}
      subtitle={english && english !== name ? english : undefined}
      modal={modal}
      suspended={suspended}
      onClose={onClose}
      escapeScope=".binder-main"
      className="zoom"
    >
      <div className="zoom__body">
        <div className="zoom__visual">
          {image ? (
            <img className="zoom__image" src={imageUrl ?? undefined} alt={name} width={size.width} height={size.height} />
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
                  reference={prices[printing.id]?.reference ?? null}
                  selected={printing.id === selectedPrinting?.id}
                  onSelect={() => setPicked(printing.id)}
                />
              ))}
            </ul>
          )}
          {selectedPrinting && <PricePanel printingId={selectedPrinting.id} language={selected} />}
          <NameCorrectionForm key={card.id} card={card} language={language} />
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
    </SidePanel>
  );
}

interface VersionRowProps {
  printing: Printing;
  setId: string;
  language: CardLanguage;
  /** Possessions de cette version seulement. */
  holdings: Holding[];
  /** Cote de référence de la version, en centimes ; null sans cote. */
  reference: number | null;
  /** Version dont le panneau « Cote » est affiché. */
  selected: boolean;
  onSelect(): void;
}

function VersionRow({ printing, setId, language, holdings, reference, selected, onSelect }: VersionRowProps) {
  const { t } = useTranslation();
  const toast = useToast();
  const { adjust } = useCollectionMutations();
  const { undoBatch } = useUndoBatch();
  const finish = printing.finish === 'normal' ? '' : ` · ${t(`catalog.finish.${printing.finish}`, { defaultValue: printing.finish })}`;
  const rarity = `${printing.rarity.shortLabel}${finish}`;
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
      <button type="button" className="zoom__pick" aria-pressed={selected} onClick={onSelect}>
        <RarityChip rarity={printing.rarity} finish={printing.finish} />
        <span className="zoom__owned">
          {owned.length === 0
            ? t('zoom.none')
            : owned.map((entry) => (
                <span key={entry.code}>{t('zoom.owned', { language: entry.code.toUpperCase(), count: entry.quantity })}</span>
              ))}
        </span>
        <span className="zoom__price" data-testid="version-price">
          {formatCents(reference)}
        </span>
      </button>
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
