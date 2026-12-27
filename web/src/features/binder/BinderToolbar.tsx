import { useId } from 'react';
import { useTranslation } from 'react-i18next';
import { SORT_KEYS, type BinderPrefs } from './binderFilters';

interface BinderToolbarProps {
  game: string;
  prefs: BinderPrefs;
  families: string[];
  onChange(patch: Partial<BinderPrefs>): void;
}

/** Zone de droite du classeur : recherche, famille et tri (statut, raretés et regroupement sont dans la colonne de résumé). */
export function BinderToolbar({ game, prefs, families, onChange }: BinderToolbarProps) {
  const { t } = useTranslation();
  const ids = useId();
  return (
    <div className="binder-toolbar">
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
