import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { cardName, rarityClass, type BinderItem, type Grouping, type Printing } from './binderFilters';
import { RarityChip } from './RarityChip';

/** Seules les images servies par notre API (chemin même origine) sont affichées, jamais une URL externe. */
function isApiImage(url: string | null): url is string {
  return url !== null && url.startsWith('/api/') && !url.startsWith('//');
}

interface BinderGridProps {
  items: BinderItem[];
  group: Grouping;
  quantities: Map<string, number>;
  language: string | undefined;
  /** Ouverture d'un élément (zoom de la carte) ; sans elle, les tuiles ne sont pas cliquables. */
  onOpen?: (item: BinderItem, index: number) => void;
  /** Possessions connues ; sinon tuiles neutres, sans « Manquante » ni quantité. */
  holdingsKnown?: boolean;
}

/** Grille du classeur : chaque élément a son emplacement, atténué s'il n'est pas possédé. */
export function BinderGrid({ items, group, quantities, language, onOpen, holdingsKnown = true }: BinderGridProps) {
  const { t } = useTranslation();
  return (
    <ul className="binder-grid" aria-label={t('catalog.cards')}>
      {items.map((item, index) => (
        <li key={`${item.card.id}:${item.printing?.id ?? ''}`} className="binder-item">
          <ItemBody
            item={item}
            versions={group === 'card' ? item.card.printings : item.printing ? [item.printing] : []}
            quantities={quantities}
            language={language}
            known={holdingsKnown}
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
  onOpen?: () => void;
}

function ItemBody({ item, versions, quantities, language, known, onOpen }: ItemBodyProps) {
  const { t } = useTranslation();
  const { card, printing, quantity } = item;
  const name = cardName(card, language);
  const owned = quantity > 0;
  const image = isApiImage(card.imageUrl);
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
      <div className={tileClasses.join(' ')} data-testid="card-tile">
        {image ? (
          <img src={card.imageUrl ?? undefined} alt={name} loading="lazy" width={421} height={614} />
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
              <RarityChip key={version.id} rarity={version.rarity} off={known && (quantities.get(version.id) ?? 0) === 0} />
            ))}
          </span>
        )}
      </div>
    </>
  );

  return onOpen ? (
    <button type="button" className="binder-item__open" onClick={onOpen}>
      {content}
    </button>
  ) : (
    <div className="binder-item__open">{content}</div>
  );
}
