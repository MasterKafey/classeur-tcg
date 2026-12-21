import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { rarityClass, type Rarity } from './binderFilters';

/** Finition courte (« F », « G ») à côté d'une rareté ; rien pour la finition normale. Le libellé long est en `title`. */
export function FinishLabel({ finish }: { finish: string }) {
  const { t } = useTranslation();
  if (finish === 'normal') {
    return null;
  }
  const long = t(`catalog.finish.${finish}`, { defaultValue: finish });
  return (
    <span className="rarity__finish" title={long} aria-label={long}>
      {t(`catalog.finishShort.${finish}`, { defaultValue: finish.charAt(0).toUpperCase() })}
    </span>
  );
}

/** Pastille d'une rareté : libellé court, couleur propre au code (`r-<CODE>`), prestige distinct, finition éventuelle. */
export function RarityChip({
  rarity,
  finish = 'normal',
  off = false,
  children,
}: {
  rarity: Rarity;
  finish?: string;
  off?: boolean;
  children?: ReactNode;
}) {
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
      {finish !== 'normal' && (
        <>
          {' · '}
          <FinishLabel finish={finish} />
        </>
      )}
    </span>
  );
}
