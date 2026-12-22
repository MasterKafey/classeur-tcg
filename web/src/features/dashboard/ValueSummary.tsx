import { useId } from 'react';
import { useTranslation } from 'react-i18next';
import type { CollectionValue, ValuePoint } from '../../api/types';
import { LineChart } from '../../components/LineChart';
import { formatCents, formatDay } from '../../lib/money';

const PERCENT = new Intl.NumberFormat('fr-FR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
/** True minus sign (U+2212), as typeset in French amounts. */
const MINUS = '−';

function sign(delta: number): string {
  return delta > 0 ? '+' : delta < 0 ? MINUS : '';
}

/**
 * Variation between the last two history points: « +1,50 € (+2,0 %) », « −0,75 € (−1,0 %) ». Null without a previous
 * point; no percentage when the previous value is zero.
 */
export function formatVariation(history: ValuePoint[]): string | null {
  if (history.length < 2) {
    return null;
  }
  const previous = history[history.length - 2].valueCents;
  const delta = history[history.length - 1].valueCents - previous;
  const amount = `${sign(delta)}${formatCents(Math.abs(delta))}`;
  if (previous === 0) {
    return amount;
  }
  const percent = Math.round((delta / previous) * 1000) / 10;
  return `${amount} (${sign(delta)}${PERCENT.format(Math.abs(percent))} %)`;
}

interface ValueSummaryProps {
  value: CollectionValue;
  history: ValuePoint[];
  /** Le chargement de l'historique a échoué : le total reste affiché, avec un message pour la courbe. */
  historyFailed?: boolean;
}

/** Bloc « Valeur de la collection » du tableau de bord : total, variation, source de la cote et courbe sur 90 jours. */
export function ValueSummary({ value, history, historyFailed = false }: ValueSummaryProps) {
  const { t } = useTranslation();
  const titleId = useId();
  const variation = formatVariation(history);
  const points = history.map((point) => ({ date: point.date, value: point.valueCents }));

  return (
    <section className="dash-value card" aria-labelledby={titleId}>
      <h2 id={titleId} className="dash-value__title">
        {t('value.title')}
      </h2>
      {value.priceDate === null ? (
        <p className="note">{t('value.none')}</p>
      ) : (
        <>
          <p className="dash-value__hero">
            <b data-testid="value-total">{formatCents(value.totalCents)}</b>
            {variation !== null && (
              <span
                className="dash-value__variation"
                data-testid="value-variation"
                title={t('value.variation')}
              >
                {variation}
              </span>
            )}
          </p>
          <p className="note dash-value__note">{t('value.source', { date: formatDay(value.priceDate) })}</p>
          {value.unpricedCopies > 0 && (
            <p className="note dash-value__note">{t('value.unpriced', { count: value.unpricedCopies })}</p>
          )}
          {historyFailed && (
            <p className="form-err" role="alert">
              {t('value.historyError')}
            </p>
          )}
          <LineChart title={t('value.chart')} points={points} formatValue={formatCents} />
        </>
      )}
    </section>
  );
}
