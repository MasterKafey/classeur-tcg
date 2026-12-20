import { useMemo, useRef, useState, type RefObject } from 'react';
import { Link, useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { apiFetch } from '../../api/client';
import { errorText } from '../../api/errors';
import type { SetDetail } from '../../api/types';
import { useSession } from '../auth/useSession';
import { isPending, POLL_INTERVAL_MS } from '../catalog/useFollowedSets';
import {
  buildItems,
  DEFAULT_PREFS,
  families,
  quantitiesByPrinting,
  readStoredPrefs,
  storePrefs,
  summarize,
  type BinderPrefs,
} from './binderFilters';
import { BinderGrid } from './BinderGrid';
import { BinderHeader } from './BinderHeader';
import { BinderToolbar } from './BinderToolbar';
import { useHoldings } from './useHoldings';
import './binder.css';

/** Une fois l'extension vue prête, durée pendant laquelle on attend encore ses images manquantes. */
export const MISSING_IMAGES_POLL_WINDOW_MS = 2 * 60 * 1000;

/**
 * Réinterrogée toutes les 5 s tant que l'extension est en file ou en synchronisation, puis, prête, tant qu'il manque
 * des images (elles se téléchargent juste après), mais au plus deux minutes après la première réponse « prête ».
 */
function setPollInterval(data: SetDetail | undefined, readySince: RefObject<number | null>): number | false {
  if (!data) {
    return false;
  }
  if (isPending(data.status)) {
    return POLL_INTERVAL_MS;
  }
  if (data.status !== 'ready') {
    return false;
  }
  readySince.current ??= Date.now();
  const missingImages = data.cards.some((card) => card.imageUrl === null);
  return missingImages && Date.now() - readySince.current < MISSING_IMAGES_POLL_WINDOW_MS ? POLL_INTERVAL_MS : false;
}

function useBinderSet(setId: string) {
  const readySince = useRef<number | null>(null);
  return useQuery({
    queryKey: ['catalog-set', setId],
    queryFn: () => apiFetch<SetDetail>(`/api/catalog/sets/${encodeURIComponent(setId)}`),
    refetchInterval: (query) => setPollInterval(query.state.data, readySince),
  });
}

/** Classeur d'une extension : une page par extension, remise à zéro quand on change d'extension. */
export function BinderPage() {
  const { setId = '' } = useParams();
  return <Binder key={setId} setId={setId} />;
}

function Binder({ setId }: { setId: string }) {
  const { t } = useTranslation();
  const { me } = useSession();
  const set = useBinderSet(setId);
  const holdings = useHoldings(setId);
  const [prefs, setPrefs] = useState<BinderPrefs>(() => ({ ...DEFAULT_PREFS, ...readStoredPrefs() }));

  const data = set.data;
  const cards = useMemo(() => data?.cards ?? [], [data]);
  const owned = useMemo(() => holdings.data ?? [], [holdings.data]);
  const language = me?.cardLanguage;
  const view = useMemo(
    () => buildItems(cards, owned, prefs, { setCode: data?.code ?? '', language }),
    [cards, owned, prefs, data?.code, language],
  );
  const summary = useMemo(() => summarize(cards, owned), [cards, owned]);
  const quantities = useMemo(() => quantitiesByPrinting(owned), [owned]);
  const cardFamilies = useMemo(() => families(cards), [cards]);

  function update(patch: Partial<BinderPrefs>) {
    const next = { ...prefs, ...patch };
    setPrefs(next);
    storePrefs(next);
  }

  const error = set.error ?? holdings.error;

  return (
    <div className="binder">
      <p className="note">
        <Link to="/extensions">{t('catalog.back')}</Link>
      </p>
      {error && (
        <p className="form-err" role="alert">
          {errorText(t, error)}
        </p>
      )}
      {data && (
        <>
          <BinderHeader
            set={data}
            summary={summary}
            rarities={view.rarities}
            onSelectRarity={(rarity) => update({ rarity, group: 'version', status: 'all' })}
          />
          {cards.length === 0 ? (
            <p className="note">{t('catalog.noCards')}</p>
          ) : (
            <>
              <BinderToolbar
                game={data.game}
                prefs={prefs}
                statusCounts={view.statusCounts}
                rarities={view.rarities}
                families={cardFamilies}
                onChange={update}
              />
              {view.items.length === 0 && <p className="note binder-empty">{t('binder.noMatch')}</p>}
              <BinderGrid items={view.items} group={prefs.group} quantities={quantities} language={language} />
            </>
          )}
        </>
      )}
    </div>
  );
}
