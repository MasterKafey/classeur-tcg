import { useId } from 'react';
import { useTranslation } from 'react-i18next';
import type { CardLanguage } from '../../api/types';
import { Loading } from '../../components/loading/Loading';
import { Skeleton, SkeletonText } from '../../components/loading/Skeleton';
import { LineChart } from '../../components/LineChart';
import { formatCents, formatDay } from '../../lib/money';
import { usePriceHistory, usePrintingLinks, type PriceView } from './usePrices';
import './pricing.css';

interface PricePanelProps {
  printingId: string;
  /** Langue des exemplaires : celle des liens de marché (sélecteur du zoom). */
  language: CardLanguage;
}

/** Panneau « Cote » d'une version : prix moyen en tête, détail, évolution, date de la cote et liens de marché. */
export function PricePanel({ printingId, language }: PricePanelProps) {
  const { t } = useTranslation();
  const titleId = useId();
  const history = usePriceHistory(printingId);
  const links = usePrintingLinks(printingId, language);
  const latest = history.data?.latest ?? null;

  return (
    <section className="price-panel" aria-labelledby={titleId}>
      <h3 id={titleId} className="price-panel__title">
        {t('pricing.title')}
      </h3>
      {history.isPending ? (
        <Loading label={t('pricing.loading')}>
          <SkeletonText lines={3} lastWidth="40%" />
          <Skeleton variant="block" width="100%" height={120} />
        </Loading>
      ) : history.isError ? (
        <p className="form-err" role="alert">
          {t('pricing.error')}
        </p>
      ) : latest ? (
        <PriceDetail latest={latest} history={history.data?.history ?? []} />
      ) : (
        <p className="note">{t('pricing.none')}</p>
      )}
      {links.data && (
        <div className="price-panel__links">
          {links.data.cardmarketUrl !== null && (
            <a className="btn" href={links.data.cardmarketUrl} target="_blank" rel="noopener noreferrer">
              {t('pricing.cardmarket')}
            </a>
          )}
          <a className="btn" href={links.data.ebayUrl} target="_blank" rel="noopener noreferrer">
            {t('pricing.ebay')}
          </a>
        </div>
      )}
    </section>
  );
}

/**
 * Panneau « Cote » en lecture seule d'un profil public : la dernière cote de la version (prix moyen en tête, détail,
 * date), sans évolution ni liens de marché. Jamais de total ni de valeur d'exemplaires.
 */
export function StaticPricePanel({ latest }: { latest: PriceView | null }) {
  const { t } = useTranslation();
  const titleId = useId();
  return (
    <section className="price-panel" aria-labelledby={titleId}>
      <h3 id={titleId} className="price-panel__title">
        {t('pricing.title')}
      </h3>
      {latest ? <PriceDetail latest={latest} /> : <p className="note">{t('pricing.none')}</p>}
    </section>
  );
}

/** Détail d'une cote ; l'évolution n'est tracée qu'avec un historique. */
function PriceDetail({ latest, history }: { latest: PriceView; history?: PriceView[] }) {
  const { t } = useTranslation();
  const lead = latest.avg30 ?? latest.avg;
  const rows: [string, number | null][] = [
    [t('pricing.trend'), latest.trend],
    [t('pricing.low'), latest.low],
    [t('pricing.avg7'), latest.avg7],
    [t('pricing.avg1'), latest.avg1],
  ];
  const points = (history ?? []).flatMap((day) => (day.reference === null ? [] : [{ date: day.date, value: day.reference }]));

  return (
    <>
      <p className="price-panel__hero" data-testid="price-hero">
        <b>{formatCents(lead)}</b>
        <span>{t(latest.avg30 !== null ? 'pricing.avg30' : 'pricing.avg')}</span>
      </p>
      <div className="price-panel__kv">
        {rows.map(([label, value]) => (
          <div key={label}>
            <span>{label}</span>
            <b>{formatCents(value)}</b>
          </div>
        ))}
      </div>
      {history && <LineChart title={t('pricing.chart')} points={points} formatValue={formatCents} />}
      <p className="note price-panel__source">{t('pricing.source', { date: formatDay(latest.date) })}</p>
    </>
  );
}
