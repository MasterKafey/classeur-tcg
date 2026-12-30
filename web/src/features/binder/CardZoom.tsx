import { useEffect, useId, useState } from 'react';
import { useTranslation } from 'react-i18next';
import type { TFunction } from 'i18next';
import { errorText } from '../../api/errors';
import { CARD_LANGUAGES, type CardLanguage, type CatalogCard, type Holding } from '../../api/types';
import { SidePanel } from '../../components/SidePanel';
import { useToast } from '../../components/toast';
import { formatCents } from '../../lib/money';
import { PricePanel, StaticPricePanel } from '../pricing/PricePanel';
import type { PriceView } from '../pricing/usePrices';
import { cardName, isApiImage, type Printing } from './binderFilters';
import { cardImageSize } from './cardImage';
import { isAbsentFromFrenchEdition, type FrenchNumbering } from './frenchEdition';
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
  /**
   * Dernière cote de chaque version cotée de l'extension (absente tant qu'elle n'est pas chargée). En lecture seule
   * (profil public), donnée seulement quand la route publique des cotes a répondu : cote de chaque version, sans plus.
   */
  prices?: Record<string, PriceView>;
  /** Langue des cartes de l'utilisateur : nom affiché et langue choisie au départ. */
  language: CardLanguage;
  /** Version de la tuile cliquée : sélectionnée au départ, à chaque carte (la première sans elle). */
  initialPrintingId?: string;
  /** Nombre d'éléments parcourus par précédent / suivant. */
  count: number;
  /** Modal bottom drawer (narrow screens) instead of the side panel over the page. */
  modal: boolean;
  /** Set aside while another dialog (quick entry) is open: hidden and inert, its state kept. */
  suspended?: boolean;
  /** Public profile: versions, quantities and prices only (no language choice, −/+, price history, market links or name correction). */
  readOnly?: boolean;
  /** Code de l'extension : numéros complets en numérotation française (« LOB-004 »). */
  setCode?: string;
  /** Numérotation française appliquée : code imprimé français en tête (« LDD-F002 »), numéro anglais en petit. */
  french?: FrenchNumbering | null;
  onPrevious(): void;
  onNext(): void;
  onClose(): void;
}

/**
 * Zoom d'une carte, dans un panneau latéral par-dessus la page (ou un tiroir modal sur mobile) : grande image, versions avec leurs quantités par langue, leur cote et l'ajustement −/+ de la langue
 * choisie, puis le panneau « Cote » de la version sélectionnée (celle de la tuile cliquée, sinon la première, à chaque carte).
 */
export function CardZoom({
  card,
  game,
  setId,
  holdings,
  prices,
  language,
  initialPrintingId,
  count,
  modal,
  suspended = false,
  readOnly = false,
  setCode = '',
  french = null,
  onPrevious,
  onNext,
  onClose,
}: CardZoomProps) {
  const { t } = useTranslation();
  // Read-only, prices show only once the public route gave them; the owner always sees the column (— while loading).
  const showPrices = !readOnly || prices !== undefined;
  const priceMap = prices ?? {};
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
            {french === null ? (
              <span className="binder-item__number" data-testid="zoom-number">
                {card.number}
              </span>
            ) : card.frenchNumber !== null ? (
              <>
                <span className="binder-item__number" data-testid="zoom-number">
                  {french.code}-{card.frenchNumber}
                </span>{' '}
                <span className="binder-item__number binder-item__number--en" data-testid="card-english-number" title={t('binder.englishNumber')}>
                  {setCode}-{card.number}
                </span>
              </>
            ) : (
              <span className="binder-item__number" data-testid="zoom-number">
                {setCode}-{card.number}
              </span>
            )}
          </p>
          {isAbsentFromFrenchEdition(card, french) && <p className="binder-item__absent">{t('binder.absentFromFrench')}</p>}
          {type && <p className="zoom__type">{type}</p>}
          {!readOnly && (
            <div className="field">
              <label htmlFor={languageId}>{t('zoom.language')}</label>
              <select id={languageId} className="input" value={selected} onChange={(event) => setSelected(event.target.value as CardLanguage)}>
                {CARD_LANGUAGES.map((code) => (
                  <option key={code} value={code}>
                    {t(`languages.${code}`)}
                  </option>
                ))}
              </select>
            </div>
          )}
          {card.printings.length > 0 && (
            <ul className="zoom__versions" aria-label={t('zoom.versions')}>
              {card.printings.map((printing) => (
                <VersionRow
                  key={printing.id}
                  printing={printing}
                  setId={setId}
                  language={selected}
                  holdings={holdings.filter((holding) => holding.printingId === printing.id)}
                  reference={priceMap[printing.id]?.reference ?? null}
                  selected={printing.id === selectedPrinting?.id}
                  readOnly={readOnly}
                  showPrice={showPrices}
                  onSelect={() => setPicked(printing.id)}
                />
              ))}
            </ul>
          )}
          {!readOnly && selectedPrinting && <PricePanel printingId={selectedPrinting.id} language={selected} />}
          {readOnly && prices !== undefined && selectedPrinting && <StaticPricePanel latest={prices[selectedPrinting.id] ?? null} />}
          {!readOnly && <NameCorrectionForm key={card.id} card={card} language={language} />}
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
  /** No −/+ (the stepper and its mutations are not even mounted). */
  readOnly: boolean;
  /** Price column (the owner always; a visitor once the public prices are loaded). */
  showPrice: boolean;
  onSelect(): void;
}

/** Short label of a printing: rarity, then its finish when not normal. */
function rarityLabel(t: TFunction, printing: Printing): string {
  const finish = printing.finish === 'normal' ? '' : ` · ${t(`catalog.finish.${printing.finish}`, { defaultValue: printing.finish })}`;
  return `${printing.rarity.shortLabel}${finish}`;
}

function VersionRow({ printing, setId, language, holdings, reference, selected, readOnly, showPrice, onSelect }: VersionRowProps) {
  const { t } = useTranslation();
  const quantityIn = (code: CardLanguage) => holdings.find((holding) => holding.language === code)?.quantity ?? 0;
  const owned = CARD_LANGUAGES.map((code) => ({ code, quantity: quantityIn(code) })).filter((entry) => entry.quantity > 0);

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
        {showPrice && (
          <span className="zoom__price" data-testid="version-price">
            {formatCents(reference)}
          </span>
        )}
      </button>
      {!readOnly && <VersionStepper printing={printing} setId={setId} language={language} current={quantityIn(language)} />}
    </li>
  );
}

interface VersionStepperProps {
  printing: Printing;
  setId: string;
  language: CardLanguage;
  /** Copies of the version held in that language. */
  current: number;
}

/** −/+ of one version in the chosen language, with an undo toast. */
function VersionStepper({ printing, setId, language, current }: VersionStepperProps) {
  const { t } = useTranslation();
  const toast = useToast();
  const { adjust } = useCollectionMutations();
  const { undoBatch } = useUndoBatch();
  const rarity = rarityLabel(t, printing);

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
  );
}
