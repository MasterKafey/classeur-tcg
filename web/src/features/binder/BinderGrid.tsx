import { useState, type ReactNode, type Ref } from 'react';
import { useTranslation } from 'react-i18next';
import { cardName, isApiImage, itemKey, rarityClass, type BinderItem, type Grouping, type Printing } from './binderFilters';
import { cardImageSize } from './cardImage';
import { RarityChip } from './RarityChip';

interface BinderGridProps {
  items: BinderItem[];
  group: Grouping;
  quantities: Map<string, number>;
  language: string | undefined;
  /** Ouverture d'un élément (zoom de la carte) ; sans elle, les tuiles ne sont pas cliquables. */
  onOpen?: (item: BinderItem, index: number) => void;
  /** Possessions connues ; sinon tuiles neutres, sans « Manquante » ni quantité. */
  holdingsKnown?: boolean;
  /** Jeu de l'extension : fixe le rapport des images. */
  game: string;
  /** Liste elle-même, focalisable par programme : reçoit le focus quand l'élément qui l'avait a quitté les filtres. */
  listRef?: Ref<HTMLUListElement>;
}

/** Grille du classeur : chaque élément a son emplacement, atténué s'il n'est pas possédé. */
export function BinderGrid({ items, group, quantities, language, onOpen, holdingsKnown = true, game, listRef }: BinderGridProps) {
  const { t } = useTranslation();
  return (
    <ul ref={listRef} className="binder-grid" aria-label={t('catalog.cards')} tabIndex={-1}>
      {items.map((item, index) => (
        <li key={itemKey(item)} className="binder-item">
          <ItemBody
            item={item}
            versions={group === 'card' ? item.card.printings : item.printing ? [item.printing] : []}
            quantities={quantities}
            language={language}
            known={holdingsKnown}
            game={game}
            onOpen={onOpen ? () => onOpen(item, index) : undefined}
          />
        </li>
      ))}
    </ul>
  );
}

interface ItemBodyProps {
  item: BinderItem;
  versions: Printing[];
  quantities: Map<string, number>;
  language: string | undefined;
  known: boolean;
  game: string;
  onOpen?: () => void;
}

function ItemBody({ item, versions, quantities, language, known, game, onOpen }: ItemBodyProps) {
  const { t, i18n } = useTranslation();
  const { card, printing, quantity } = item;
  const name = cardName(card, language);
  const owned = quantity > 0;
  // The shown printing's own image (whatever the grouping) replaces the card image, and its overlay label, which the image already carries.
  const ownImage = printing?.imageUrl ?? null;
  const imageUrl = ownImage ?? card.imageUrl;
  // Image state is tracked per URL, so a tile whose image changes starts again from the loading state.
  const [loadedUrl, setLoadedUrl] = useState<string | null>(null);
  const [failedUrl, setFailedUrl] = useState<string | null>(null);
  const image = isApiImage(imageUrl) && failedUrl !== imageUrl;
  const imageLoaded = loadedUrl === imageUrl;
  const size = cardImageSize(game);
  // Texte d'une rareté à effet (« EXTENDED ART »…), affiché par la feuille de style via `attr(data-label)`.
  const labelKey = printing ? `games.${game}.tileLabel.${printing.rarity.code}` : null;
  const label = !ownImage && labelKey && i18n.exists(labelKey) ? t(labelKey) : undefined;
  const tileClasses = ['tile'];
  if (printing) {
    tileClasses.push(`fx-${rarityClass(printing.rarity.code)}`);
  }
  if (image) {
    tileClasses.push('tile--real');
  }
  if (known && !owned) {
    tileClasses.push('tile--missing');
  }

  const content: ReactNode = (
    <>
      <div className={tileClasses.join(' ')} data-testid="card-tile" data-label={label}>
        {image ? (
          <img
            className={imageLoaded ? 'tile__img--loaded' : 'tile__img--loading'}
            src={imageUrl ?? undefined}
            alt={name}
            loading="lazy"
            width={size.width}
            height={size.height}
            onLoad={() => setLoadedUrl(imageUrl)}
            onError={() => setFailedUrl(imageUrl)}
          />
        ) : (
          <div className="tile__empty" data-testid="card-placeholder" aria-hidden="true" />
        )}
        {known &&
          (owned ? (
            <span className="tile__qty">{t('binder.quantity', { count: quantity })}</span>
          ) : (
            <span className="tile__missing">
              <span>{t('binder.missing')}</span>
            </span>
          ))}
      </div>
      <div className="binder-item__meta">
        <span className="binder-item__number" data-testid="card-number">
          {card.number}
        </span>
        <span className="binder-item__name">{name}</span>
        {versions.length > 0 && (
          <span className="binder-item__rarities">
            {versions.map((version) => (
              <RarityChip key={version.id} rarity={version.rarity} finish={version.finish} off={known && (quantities.get(version.id) ?? 0) === 0} />
            ))}
          </span>
        )}
      </div>
    </>
  );

  return onOpen ? (
    <button type="button" className="binder-item__open" data-item-key={itemKey(item)} onClick={onOpen}>
      {content}
    </button>
  ) : (
    <div className="binder-item__open">{content}</div>
  );
}
