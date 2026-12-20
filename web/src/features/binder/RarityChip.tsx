import type { ReactNode } from 'react';
import { rarityClass, type Rarity } from './binderFilters';

/** Pastille d'une rareté : libellé court, couleur propre au code (`r-<CODE>`), prestige distinct. */
export function RarityChip({ rarity, off = false, children }: { rarity: Rarity; off?: boolean; children?: ReactNode }) {
  const classes = ['rarity', `r-${rarityClass(rarity.code)}`];
  if (rarity.prestige) {
    classes.push('rarity--prestige');
  }
  if (off) {
    classes.push('rarity--off');
  }
  return (
    <span className={classes.join(' ')} title={rarity.label}>
      {children ?? rarity.shortLabel}
    </span>
  );
}
