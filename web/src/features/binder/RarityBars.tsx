import type { CSSProperties } from 'react';
import { useTranslation } from 'react-i18next';
import { rarityClass, type RarityCount } from './binderFilters';
import { RarityChip } from './RarityChip';

/** Barres de progression par rareté (cartes possédées / disponibles) ; un clic filtre sur la rareté. */
export function RarityBars({ rarities, onSelect }: { rarities: RarityCount[]; onSelect(code: string): void }) {
  const { t } = useTranslation();
  if (rarities.length === 0) {
    return null;
  }
  return (
    <div className="binder-bars" role="group" aria-label={t('binder.rarityProgress')}>
      {rarities.map((rarity) => (
        <button
          key={rarity.code}
          type="button"
          className={`binder-bar binder-bar--${rarityClass(rarity.code)}`}
          aria-label={t('binder.showRarity', { label: rarity.label, owned: rarity.owned, available: rarity.available })}
          onClick={() => onSelect(rarity.code)}
        >
          <RarityChip rarity={rarity} />
          <span className="binder-bar__track">
            <i style={{ width: `${rarity.available ? (rarity.owned / rarity.available) * 100 : 0}%` } as CSSProperties} />
          </span>
          <span className="binder-bar__n">
            {rarity.owned} / {rarity.available}
          </span>
        </button>
      ))}
    </div>
  );
}
