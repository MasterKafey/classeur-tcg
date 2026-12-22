import { useId } from 'react';
import { useTranslation } from 'react-i18next';
import {
  GROUPINGS,
  SORT_KEYS,
  STATUS_FILTERS,
  type BinderPrefs,
  type RarityCount,
  type StatusFilter,
} from './binderFilters';
import { RarityChip } from './RarityChip';

interface BinderToolbarProps {
  game: string;
  prefs: BinderPrefs;
  /** Compteurs des statuts et des raretés ; `null` tant que les possessions ne sont pas connues (filtres de statut inactifs). */
  statusCounts: Record<StatusFilter, number> | null;
  rarities: RarityCount[];
  families: string[];
  onChange(patch: Partial<BinderPrefs>): void;
}

/** Filtres du classeur : statut, rareté, famille, regroupement, tri et recherche. */
export function BinderToolbar({ game, prefs, statusCounts, rarities, families, onChange }: BinderToolbarProps) {
  const { t } = useTranslation();
  const ids = useId();
  return (
    <div className="binder-toolbar">
      <div className="binder-toolbar__row">
        <div className="binder-seg" role="group" aria-label={t('binder.status.label')}>
          {STATUS_FILTERS.map((status) => (
            <button
              key={status}
              type="button"
              aria-pressed={statusCounts !== null && prefs.status === status}
              disabled={statusCounts === null}
              onClick={() => onChange({ status })}
            >
              {t(`binder.status.${status}`)}
              {statusCounts && (
                <>
                  {' '}
                  <span className="binder-seg__n">{statusCounts[status]}</span>
                </>
              )}
            </button>
          ))}
        </div>
        <div className="binder-seg" role="group" aria-label={t('binder.group.label')}>
          {GROUPINGS.map((group) => (
            <button key={group} type="button" aria-pressed={prefs.group === group} onClick={() => onChange({ group })}>
              {t(`binder.group.${group}`)}
            </button>
          ))}
        </div>
      </div>

      {rarities.length > 0 && (
        <div className="binder-chips" role="group" aria-label={t('binder.rarities')}>
          <button
            type="button"
            className="rarity rarity--all"
            aria-pressed={prefs.rarity === null}
            onClick={() => onChange({ rarity: null })}
          >
            {t('binder.allRarities')}
          </button>
          {rarities.map((rarity) => (
            <button
              key={rarity.code}
              type="button"
              aria-pressed={prefs.rarity === rarity.code}
              onClick={() => onChange({ rarity: prefs.rarity === rarity.code ? null : rarity.code })}
            >
              <RarityChip rarity={rarity}>
                {rarity.label}
                {statusCounts && (
                  <>
                    {' '}
                    <span className="binder-chips__n">
                      {rarity.owned}/{rarity.available}
                    </span>
                  </>
                )}
              </RarityChip>
            </button>
          ))}
        </div>
      )}

      <div className="binder-toolbar__row">
        <div className="field binder-toolbar__search">
          <label htmlFor={`${ids}-q`}>{t('binder.search')}</label>
          <input
            id={`${ids}-q`}
            className="input"
            type="search"
            value={prefs.query}
            onChange={(event) => onChange({ query: event.target.value })}
          />
        </div>
        <div className="field">
          <label htmlFor={`${ids}-family`}>{t('binder.family')}</label>
          <select
            id={`${ids}-family`}
            className="input"
            value={prefs.family ?? ''}
            onChange={(event) => onChange({ family: event.target.value === '' ? null : event.target.value })}
          >
            <option value="">{t('binder.allFamilies')}</option>
            {families.map((family) => (
              <option key={family} value={family}>
                {t(`games.${game}.family.${family}`, { defaultValue: family })}
              </option>
            ))}
          </select>
        </div>
        <div className="field">
          <label htmlFor={`${ids}-sort`}>{t('binder.sort.label')}</label>
          <select
            id={`${ids}-sort`}
            className="input"
            value={prefs.sort}
            onChange={(event) => onChange({ sort: event.target.value as BinderPrefs['sort'] })}
          >
            {SORT_KEYS.map((sort) => (
              <option key={sort} value={sort}>
                {t(`binder.sort.${sort}`)}
              </option>
            ))}
          </select>
        </div>
      </div>
    </div>
  );
}
