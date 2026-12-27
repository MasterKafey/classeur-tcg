import { useTranslation } from 'react-i18next';

/** Same page for a private, unknown or renamed profile and a set it does not show: nothing tells them apart. */
export function ProfileNotFound() {
  const { t } = useTranslation();
  return (
    <section className="card profile-missing">
      <h1>{t('profile.notFound')}</h1>
    </section>
  );
}
