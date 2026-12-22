import { useTranslation } from 'react-i18next';

/** Mention « produit non officiel », en pied de toutes les pages. */
export function LegalNotice() {
  const { t } = useTranslation();
  return (
    <footer className="legal-notice">
      <p className="note">{t('app.legal')}</p>
    </footer>
  );
}
