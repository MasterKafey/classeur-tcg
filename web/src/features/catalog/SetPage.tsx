import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { apiFetch } from '../../api/client';
import { errorText } from '../../api/errors';
import type { CatalogCard, SetDetail } from '../../api/types';
import { useSession } from '../auth/useSession';
import { formatReleaseDate } from './format';
import { SetStatusBadge } from './SetStatusBadge';
import { isPending, POLL_INTERVAL_MS } from './useFollowedSets';

/** Après l'ouverture de la page, durée pendant laquelle on attend encore les images manquantes d'une extension prête. */
export const MISSING_IMAGES_POLL_WINDOW_MS = 2 * 60 * 1000;

/** Seules les images servies par notre API (chemin même origine) sont affichées, jamais une URL externe. */
function isApiImage(url: string | null): url is string {
  return url !== null && url.startsWith('/api/') && !url.startsWith('//');
}

/**
 * Réinterrogée toutes les 5 s tant que l'extension est en file ou en synchronisation, puis, prête, tant qu'il
 * manque des images (elles se téléchargent juste après), mais au plus deux minutes après l'ouverture de la page.
 */
function setPollInterval(data: SetDetail | undefined, openedAt: number): number | false {
  if (!data) {
    return false;
  }
  if (isPending(data.status)) {
    return POLL_INTERVAL_MS;
  }
  const missingImages = data.status === 'ready' && data.cards.some((card) => card.imageUrl === null);
  return missingImages && Date.now() - openedAt < MISSING_IMAGES_POLL_WINDOW_MS ? POLL_INTERVAL_MS : false;
}

/** Nom dans la langue des cartes de l'utilisateur, sinon en anglais (toujours présent). */
function cardName(card: CatalogCard, language: string | undefined): string {
  return (language ? card.names[language] : undefined) ?? card.names.en ?? card.number;
}

/** Famille et tags propres au jeu, traduits si connus, sinon affichés tels quels (un nouveau jeu ne casse rien). */
function useCardKind(game: string, card: CatalogCard): string {
  const { t } = useTranslation();
  const { family, tags } = card.attributes;
  const parts: string[] = [];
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

function CardTile({ game, card, language }: { game: string; card: CatalogCard; language: string | undefined }) {
  const name = cardName(card, language);
  const kind = useCardKind(game, card);
  return (
    <li className="card-tile">
      {isApiImage(card.imageUrl) ? (
        <img className="card-tile__image" src={card.imageUrl} alt={name} loading="lazy" width={421} height={614} />
      ) : (
        <div className="card-tile__image card-tile__image--empty" data-testid="card-placeholder" aria-hidden="true" />
      )}
      <div className="card-tile__body">
        <span className="card-tile__number" data-testid="card-number">
          {card.number}
        </span>
        <span className="card-tile__name">{name}</span>
        {kind && <span className="note">{kind}</span>}
        <span className="card-tile__rarities">
          {card.printings.map((printing) => (
            <span
              key={printing.id}
              className={printing.rarity.prestige ? 'rarity rarity--prestige' : 'rarity'}
              title={printing.rarity.label}
            >
              {printing.rarity.shortLabel}
            </span>
          ))}
        </span>
      </div>
    </li>
  );
}

export function SetPage() {
  const { t } = useTranslation();
  const { setId = '' } = useParams();
  const { me } = useSession();
  const [openedAt] = useState(() => Date.now());
  const set = useQuery({
    queryKey: ['catalog-set', setId],
    queryFn: () => apiFetch<SetDetail>(`/api/catalog/sets/${encodeURIComponent(setId)}`),
    refetchInterval: (query) => setPollInterval(query.state.data, openedAt),
  });

  const data = set.data;
  const released = formatReleaseDate(data?.releaseDate ?? null);

  return (
    <>
      <p className="note">
        <Link to="/extensions">{t('catalog.back')}</Link>
      </p>
      {set.error && (
        <p className="form-err" role="alert">
          {errorText(t, set.error)}
        </p>
      )}
      {data && (
        <>
          <header className="set-head">
            <h1>
              <span className="set-row__code">{data.code}</span> {data.name}
            </h1>
            <div className="set-head__meta">
              <SetStatusBadge status={data.status} />
              {released && <span className="note">{t('catalog.released', { date: released })}</span>}
              <span className="note">{t('catalog.cardCount', { count: data.cards.length })}</span>
            </div>
          </header>
          {data.cards.length === 0 ? (
            <p className="note">{t('catalog.noCards')}</p>
          ) : (
            <ul className="card-grid" aria-label={t('catalog.cards')}>
              {data.cards.map((card) => (
                <CardTile key={card.id} game={data.game} card={card} language={me?.cardLanguage} />
              ))}
            </ul>
          )}
        </>
      )}
    </>
  );
}
