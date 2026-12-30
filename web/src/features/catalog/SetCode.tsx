import { useTranslation } from 'react-i18next';

/** Regions whose cards are the usual English ones: no chip. */
const ENGLISH_REGIONS = ['EN', 'NA', 'EU', 'OC', 'AU'];

interface SetCodeProps {
  code: string;
  /** Codes of the set in other regions differing from its own, by region (fr, de...). */
  regionalCodes?: Record<string, string>;
  /** Region of the cards of a set added from Yugipedia (JP, KR...); null for the others. */
  region?: string | null;
}

/**
 * The code of a set, followed by the code printed on its French cards when it differs: « LOB · LDD »; a set of
 * non-English cards (added from Yugipedia) carries its region: « SK2 JP ».
 */
export function SetCode({ code, regionalCodes, region }: SetCodeProps) {
  const { t } = useTranslation();
  const french = regionalCodes?.fr;
  const chip = region && !ENGLISH_REGIONS.includes(region) ? region : null;
  const regionLabel = chip ? t(`catalog.region.${chip}`, { defaultValue: t('catalog.region.other', { region: chip }) }) : '';
  return (
    <span className="set-row__code">
      {code}
      {french && (
        <span className="set-code__regional" title={t('catalog.frenchCode', { code: french })}>
          {' · '}
          {french}
        </span>
      )}
      {chip && (
        <>
          {' '}
          <span className="badge set-code__region" title={regionLabel} aria-hidden="true">
            {chip}
          </span>
          <span className="sr-only">{regionLabel}</span>
        </>
      )}
    </span>
  );
}
