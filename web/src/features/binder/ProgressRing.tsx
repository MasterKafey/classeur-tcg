import type { CSSProperties } from 'react';
import { useTranslation } from 'react-i18next';
import './binder.css';

/** Anneau de progression : part possédée, en %, arrondie à l'unité inférieure (0 % pour un total nul). */
export function ProgressRing({ value, total }: { value: number; total: number }) {
  const { t } = useTranslation();
  const ratio = total > 0 ? Math.min(value / total, 1) : 0;
  const percent = Math.floor(ratio * 100);
  return (
    <div
      className="progress-ring"
      role="img"
      aria-label={t('binder.ringLabel', { percent })}
      style={{ '--p': (ratio * 100).toFixed(1) } as CSSProperties}
    >
      <div aria-hidden="true">
        <b>{t('binder.ringValue', { percent })}</b>
      </div>
    </div>
  );
}
