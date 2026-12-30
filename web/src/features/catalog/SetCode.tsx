import { useTranslation } from 'react-i18next';

interface SetCodeProps {
  code: string;
  /** Codes of the set in other regions differing from its own, by region (fr, de...). */
  regionalCodes?: Record<string, string>;
}

/** The code of a set, followed by the code printed on its French cards when it differs: « LOB · LDD ». */
export function SetCode({ code, regionalCodes }: SetCodeProps) {
  const { t } = useTranslation();
  const french = regionalCodes?.fr;
  return (
    <span className="set-row__code">
      {code}
      {french && (
        <span className="set-code__regional" title={t('catalog.frenchCode', { code: french })}>
          {' · '}
          {french}
        </span>
      )}
    </span>
  );
}
