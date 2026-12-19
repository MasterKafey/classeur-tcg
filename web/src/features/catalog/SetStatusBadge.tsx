import { useTranslation } from 'react-i18next';
import type { SetStatus } from '../../api/types';

export function SetStatusBadge({ status }: { status: SetStatus }) {
  const { t } = useTranslation();
  return <span className={`badge set-status set-status--${status}`}>{t(`catalog.status.${status}`, { defaultValue: status })}</span>;
}
