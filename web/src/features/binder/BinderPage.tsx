import { useEffect, useId, useMemo, useRef, useState, type ReactNode, type RefObject } from 'react';
import { useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { apiFetch } from '../../api/client';
import { errorText } from '../../api/errors';
import { CARD_LANGUAGES, type CardLanguage, type FollowedSet, type Holding, type SetDetail } from '../../api/types';
import { Loading } from '../../components/loading/Loading';
import { Breadcrumbs } from '../../components/nav/Breadcrumbs';
import { CardSkeletonGrid, Skeleton } from '../../components/loading/Skeleton';
import { useDelayedFlag } from '../../components/loading/useDelayedFlag';
import { useMediaQuery } from '../../hooks/useMediaQuery';
import { useSession } from '../auth/useSession';
import { useSetPrices, type PriceView } from '../pricing/usePrices';
import { isPending, POLL_INTERVAL_MS, useFollowedSets } from '../catalog/useFollowedSets';
import { SEARCH_DEBOUNCE_MS, useDebounced } from '../catalog/useSetSearch';
import {
  buildItems,
  DEFAULT_PREFS,
  families,
  itemKey,
  quantitiesByPrinting,
  readStoredPrefs,
  storePrefs,
  summarize,
  type BinderItem,
  type BinderPrefs,
  type RarityCount,
} from './binderFilters';
import { BinderGrid } from './BinderGrid';
import { BinderSidebar } from './BinderSidebar';
import { BinderToolbar } from './BinderToolbar';
import { CardZoom } from './CardZoom';
import { frenchNumbering } from './frenchEdition';
import { useHoldings } from './useHoldings';
import { QuickEntryDialog } from './QuickEntryDialog';
import './binder.css';

/** Une fois l'extension vue prête, durée pendant laquelle on attend encore ses images manquantes. */
export const MISSING_IMAGES_POLL_WINDOW_MS = 2 * 60 * 1000;

/**
 * Réinterrogée toutes les 5 s tant que l'extension est en file ou en synchronisation, puis, prête, tant qu'il manque
 * des images (elles se téléchargent juste après), mais au plus deux minutes après la première réponse « prête ».
 */
export function setPollInterval(data: SetDetail | undefined, readySince: RefObject<number | null>): number | false {
  if (!data) {
    return false;
  }
  if (isPending(data.status)) {
    // L'extension repasse en synchronisation : la fenêtre des images manquantes repartira à sa prochaine arrivée « prête ».
    readySince.current = null;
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

/**
 * Valeur des possessions : Σ quantité (toutes langues, une cote ne distingue pas la langue) × cote de référence.
 * Une version sans cote compte pour 0 ; null quand aucune version possédée n'a de cote (extension sans cote, cotes
 * illisibles, ou seulement des versions non cotées), comme la carte du tableau de bord (au moins un exemplaire coté).
 */
function ownedValue(owned: Holding[], prices: Record<string, PriceView> | undefined, priceDate: string | null): number | null {
  if (!prices || priceDate === null) {
    return null;
  }
  let total = 0;
  let priced = false;
  for (const holding of owned) {
    const reference = prices[holding.printingId]?.reference;
    if (reference !== undefined && reference !== null) {
      priced = true;
      total += holding.quantity * reference;
    }
  }
  return priced ? total : null;
}

/** Classeur d'une extension : une page par extension, remise à zéro quand on change d'extension. */
export function BinderPage() {
  const { setId = '' } = useParams();
  return <Binder key={setId} setId={setId} />;
}

/** Loading silhouette of the two columns (summary aside, card grid), shown after the anti-flash delay. */
export function BinderSkeleton({ breadcrumbs, count, game }: { breadcrumbs: ReactNode; count: number; game: string }) {
  const { t } = useTranslation();
  const visible = useDelayedFlag(true);
  return (
    <div className="binder-layout">
      <aside className="binder-side">
        {breadcrumbs}
        {visible && (
          <div className="binder-side__skeleton" aria-hidden="true">
            <Skeleton variant="block" width="100%" height={150} />
            <Skeleton variant="line" width="70%" height={24} />
            <Skeleton variant="line" width="40%" height={16} />
            <div className="binder-side__dash">
              <Skeleton variant="block" width={88} height={88} style={{ borderRadius: '50%' }} />
              <Skeleton variant="block" width="100%" height={88} />
            </div>
            <Skeleton variant="block" width="100%" height={180} />
          </div>
        )}
      </aside>
      <div className="binder-main">
        <Loading label={t('app.loading')}>
          <CardSkeletonGrid count={count} game={game} />
        </Loading>
      </div>
    </div>
  );
}

/** Owner's quick entry, given to the view: its button in the summary column and its dialog (the zoom steps aside while it is open). */
export interface QuickEntrySlot {
  open: boolean;
  button: ReactNode;
  dialog(rarities: RarityCount[]): ReactNode;
}

export interface BinderViewProps {
  set: SetDetail;
  /** Holdings of the set, all languages; undefined while they load (or when they failed). */
  holdings: Holding[] | undefined;
  holdingsFailed?: boolean;
  /** Followed entry of the set, for its cover; absent, the card backs are shown. */
  followed: Pick<FollowedSet, 'cover'> | undefined;
  /** Language card names are shown in (the owner's, on a public profile). */
  language: string | undefined;
  breadcrumbs: ReactNode;
  /** Public profile: nothing that writes or tells the value or history is rendered; only each card's own price, in its zoom. */
  readOnly: boolean;
  value?: { cents: number | null; priceDate: string | null };
  prices?: Record<string, PriceView>;
  quickEntry?: QuickEntrySlot;
}

/** Display of a loaded set: summary column, toolbar, grid and card zoom; it fetches nothing and writes nothing itself. */
export function BinderView({
  set: data,
  holdings,
  holdingsFailed = false,
  followed,
  language,
  breadcrumbs,
  readOnly,
  value,
  prices: priceMap,
  quickEntry,
}: BinderViewProps) {
  const { t } = useTranslation();
  const [prefs, setPrefs] = useState<BinderPrefs>(() => ({ ...DEFAULT_PREFS, ...readStoredPrefs() }));
  const [zoom, setZoom] = useState<{ item: BinderItem; index: number } | null>(null);
  const focusAfterClose = useRef<string | null>(null);
  const gridList = useRef<HTMLUListElement>(null);
  // Wide screens show the zoom as a side panel over the page, narrow ones as a modal bottom drawer.
  const wide = useMediaQuery('(min-width: 900px)');

  const cards = data.cards;
  const owned = useMemo(() => holdings ?? [], [holdings]);
  // Tant que les possessions ne sont pas là, le statut mémorisé ne s'applique pas (filtres inactifs, aucune carte masquée).
  const holdingsKnown = holdings !== undefined;
  const query = useDebounced(prefs.query, SEARCH_DEBOUNCE_MS);
  const applied = useMemo<BinderPrefs>(
    () => ({ ...prefs, query, status: holdingsKnown ? prefs.status : 'all' }),
    [prefs, query, holdingsKnown],
  );
  // Collection en français et extension à édition française propre (LDD pour LOB) : numéros, ordre et complétion français.
  const french = frenchNumbering(data, language);
  const view = useMemo(
    () => buildItems(cards, owned, applied, { setCode: data.code, language, french }),
    [cards, owned, applied, data.code, language, french],
  );
  const summary = useMemo(() => summarize(cards, owned, french), [cards, owned, french]);
  const quantities = useMemo(() => quantitiesByPrinting(owned), [owned]);
  const cardFamilies = useMemo(() => families(cards), [cards]);

  // Fermé, le zoom rend le focus à la tuile de la carte affichée en dernier, ou à la grille si elle a quitté les filtres.
  useEffect(() => {
    const key = focusAfterClose.current;
    if (zoom === null && key !== null) {
      focusAfterClose.current = null;
      const tile = document.querySelector<HTMLElement>(`[data-item-key="${CSS.escape(key)}"]`);
      (tile ?? gridList.current)?.focus();
    }
  }, [zoom]);

  /** Changement de filtre explicite (barre d'outils) : seuls statut, regroupement et tri sont mémorisés, la recherche non. */
  function update(patch: Partial<BinderPrefs>) {
    setPrefs({ ...prefs, ...patch });
    const { status, group, sort } = patch;
    if (status !== undefined || group !== undefined || sort !== undefined) {
      storePrefs({ ...DEFAULT_PREFS, ...readStoredPrefs(), ...(status && { status }), ...(group && { group }), ...(sort && { sort }) });
    }
  }

  /** Un clic sur une barre de rareté ne touche qu'à l'affichage en cours : rien n'est mémorisé. */
  function selectRarity(rarity: string) {
    setPrefs({ ...prefs, rarity, group: 'version', status: 'all' });
  }

  // Tant que les possessions ne sont pas là (chargement ou échec), rien n'est affiché comme manquant ni compté à zéro.
  const holdingsState = holdingsKnown ? 'ready' : holdingsFailed ? 'unavailable' : 'loading';
  // The quick entry is the only dialog while open: the zoom steps aside (kept mounted) and comes back as it was.
  const zoomShown = zoom !== null && !quickEntry?.open;
  const cardLanguage: CardLanguage = CARD_LANGUAGES.find((code) => code === language) ?? 'en';

  /** Déplace le zoom dans les éléments filtrés (circulaire) ; si l'élément affiché a disparu des filtres, repart de sa place. */
  function moveZoom(step: 1 | -1) {
    const count = view.items.length;
    if (!zoom || count === 0) {
      return;
    }
    const found = view.items.findIndex((item) => itemKey(item) === itemKey(zoom.item));
    const index =
      found === -1
        ? step > 0
          ? Math.min(zoom.index, count - 1)
          : (zoom.index - 1 + count) % count
        : (found + step + count) % count;
    setZoom({ item: view.items[index], index });
    // Beside the panel the page follows: the tile of the card shown stays in view (the drawer locks the scroll).
    if (wide) {
      const tile = document.querySelector<HTMLElement>(`[data-item-key="${CSS.escape(itemKey(view.items[index]))}"]`);
      tile?.scrollIntoView?.({ block: 'nearest' });
    }
  }

  return (
    <>
      <div className="binder-layout">
        <BinderSidebar
          breadcrumbs={breadcrumbs}
          set={data}
          cover={followed?.cover}
          summary={summary}
          rarities={view.rarities}
          statusCounts={holdingsKnown ? view.statusCounts : null}
          prefs={prefs}
          holdings={holdingsState}
          readOnly={readOnly}
          value={value}
          onChange={update}
          onSelectRarity={selectRarity}
          quickEntry={quickEntry?.button}
        />
        <div className="binder-main">
          {cards.length === 0 ? (
            <p className="note">{t('catalog.noCards')}</p>
          ) : (
            <>
              <BinderToolbar game={data.game} prefs={prefs} families={cardFamilies} onChange={update} />
              {view.items.length === 0 && <p className="note binder-empty">{t('binder.noMatch')}</p>}
              <BinderGrid
                items={view.items}
                group={prefs.group}
                quantities={quantities}
                language={language}
                listRef={gridList}
                onOpen={(item, index) => setZoom({ item, index })}
                holdingsKnown={holdingsKnown}
                game={data.game}
                setCode={data.code}
                french={french}
              />
            </>
          )}
        </div>
        {zoom && (
          <CardZoom
            card={cards.find((candidate) => candidate.id === zoom.item.card.id) ?? zoom.item.card}
            game={data.game}
            setId={data.id}
            holdings={owned}
            prices={priceMap}
            language={cardLanguage}
            initialPrintingId={zoom.item.printing?.id}
            count={view.items.length}
            modal={!wide}
            readOnly={readOnly}
            setCode={data.code}
            french={french}
            suspended={!zoomShown}
            onPrevious={() => moveZoom(-1)}
            onNext={() => moveZoom(1)}
            onClose={() => {
              focusAfterClose.current = itemKey(zoom.item);
              setZoom(null);
            }}
          />
        )}
      </div>
      {quickEntry?.dialog(view.rarities)}
    </>
  );
}

function Binder({ setId }: { setId: string }) {
  const { t } = useTranslation();
  const { me } = useSession();
  const set = useBinderSet(setId);
  // Followed sets are usually cached already (Accueil, Mes extensions): they tell the loading skeleton the game and card count.
  const followed = useFollowedSets().data?.find((s) => s.id === setId);
  const holdings = useHoldings(setId);
  const prices = useSetPrices(setId);
  const [quickEntryOpen, setQuickEntryOpen] = useState(false);
  const notReadyId = useId();

  const data = set.data;
  const owned = useMemo(() => holdings.data ?? [], [holdings.data]);
  const language = me?.cardLanguage;
  const priceMap = prices.data?.prices;
  const priceDate = prices.data?.priceDate ?? null;
  const value = useMemo(() => ({ cents: ownedValue(owned, priceMap, priceDate), priceDate }), [owned, priceMap, priceDate]);

  const error = set.error ?? holdings.error;
  const ready = data?.status === 'ready' && data.cards.length > 0;
  // The set went back to syncing: the quick entry closes (it is not offered any more) instead of staying open in the state.
  if (quickEntryOpen && !ready) {
    setQuickEntryOpen(false);
  }
  const cardLanguage: CardLanguage = CARD_LANGUAGES.find((code) => code === language) ?? 'en';

  const breadcrumbs = (
    <Breadcrumbs
      items={[{ label: t('nav.sets'), to: '/extensions' }, { label: data?.name ?? followed?.name ?? <Skeleton variant="line" width={120} /> }]}
    />
  );

  return (
    <div className="binder" data-game={data?.game}>
      {error && (
        <p className="form-err" role="alert">
          {errorText(t, error)}
        </p>
      )}
      {!data && !set.isPending && breadcrumbs}
      {set.isPending && !set.error && (
        // Unknown set: fall back to 12 Yu-Gi-Oh! tiles; a followed set gives its game and (capped) card count.
        <BinderSkeleton
          breadcrumbs={breadcrumbs}
          count={followed && followed.declaredCardCount > 0 ? Math.min(followed.declaredCardCount, 36) : 12}
          game={followed?.game ?? 'yugioh'}
        />
      )}
      {data && (
        <BinderView
          set={data}
          holdings={holdings.data}
          holdingsFailed={holdings.isError}
          followed={followed}
          language={language}
          breadcrumbs={breadcrumbs}
          readOnly={false}
          value={value}
          prices={priceMap}
          quickEntry={{
            open: quickEntryOpen,
            button: (
              <>
                <button
                  type="button"
                  className="btn primary"
                  disabled={!ready}
                  aria-describedby={ready ? undefined : notReadyId}
                  onClick={() => setQuickEntryOpen(true)}
                >
                  {t('quickEntry.open')}
                </button>
                {!ready && (
                  <span id={notReadyId} className="note">
                    {t('quickEntry.notReady')}
                  </span>
                )}
              </>
            ),
            dialog: (rarities) =>
              quickEntryOpen &&
              ready && (
                <QuickEntryDialog set={data} rarities={rarities} defaultLanguage={cardLanguage} onClose={() => setQuickEntryOpen(false)} />
              ),
          }}
        />
      )}
    </div>
  );
}
