import { useTranslation } from 'react-i18next';

/** Deckodex asks API users to credit it with a link to its developer page. */
const DECKODEX_URL = 'https://deckodex.com/developers';

/** Unofficial-product notice and data source credits, in the footer of every page. */
export function LegalNotice() {
  const { t } = useTranslation();
  return (
    <footer className="legal-notice">
      <p className="note">{t('app.legal')}</p>
      <p className="note">
        {t('app.credits')}{' '}
        <a href={DECKODEX_URL} target="_blank" rel="noopener noreferrer">
          {t('app.creditsLink')}
        </a>
      </p>
    </footer>
  );
}
