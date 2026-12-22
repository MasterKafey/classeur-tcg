import { useId, type ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import type { ShowcaseCard } from '../../api/types';
import { CardFan, CardFanSkeleton } from '../../components/CardFan';
import { Loading } from '../../components/loading/Loading';
import { Skeleton } from '../../components/loading/Skeleton';
import { formatCents } from '../../lib/money';
import { cardName, rarityClass } from '../binder/binderFilters';
import './dashboard.css';

interface ShowcaseHeroProps {
  /** The best cards, best first; `undefined` while they load. */
  cards: ShowcaseCard[] | undefined;
  /** Preferred card language; `undefined` falls back to English, then the number. */
  language: string | undefined;
  /** Collection figures, shown inside the banner (or under the invitation). */
  children?: ReactNode;
}

/** Bandeau de l'Accueil : les plus belles cartes en éventail et la meilleure en détail ; une invitation sans carte. */
export function ShowcaseHero({ cards, language, children }: ShowcaseHeroProps) {
  const { t } = useTranslation();
  const tagId = useId();

  if (cards === undefined) {
    return (
      <>
        <Loading label={t('app.loading')}>
          <div className="dash-hero">
            <div className="dash-hero__fan">
              <CardFanSkeleton size="lg" />
            </div>
            <div className="dash-hero__text">
              <Skeleton variant="line" width={150} height={11} />
              <Skeleton variant="line" width="75%" height={28} />
              <Skeleton variant="line" width="55%" />
            </div>
          </div>
        </Loading>
        {children && <div className="card dash-stats-card">{children}</div>}
      </>
    );
  }

  if (cards.length === 0) {
    return (
      <>
        <section className="card stack dash-empty">
          <p>{t('home.empty')}</p>
          <p>
            <Link className="btn primary" to="/extensions">
              {t('home.chooseSets')}
            </Link>
          </p>
        </section>
        {children && <div className="card dash-stats-card">{children}</div>}
      </>
    );
  }

  const [best] = cards;
  return (
    <section className="dash-hero" aria-labelledby={tagId}>
      <div className="dash-hero__fan">
        <CardFan size="lg" images={cards.map((card) => ({ src: card.imageUrl, alt: cardName(card, language) }))} />
      </div>
      <div className="dash-hero__text">
        <p className="dash-hero__tag" id={tagId}>
          {t('dashboard.showcase.tag')}
        </p>
        <h2 className="dash-hero__name">{cardName(best, language)}</h2>
        <p className="dash-hero__set">
          <span className="dash-hero__code">{best.setCode}</span>
          <span className="dash-hero__set-name">{best.setName}</span>
        </p>
        <p className="dash-hero__meta">
          <span className={`rarity r-${rarityClass(best.rarity)}`}>{best.rarity}</span>
          {best.priceCents !== null && (
            <span className="dash-hero__price" data-testid="showcase-price">
              {formatCents(best.priceCents)}
            </span>
          )}
        </p>
        {children && <div className="dash-hero__stats">{children}</div>}
      </div>
    </section>
  );
}
