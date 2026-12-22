import { useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { BusyButton } from './BusyButton';

interface ConfirmButtonProps {
  children: ReactNode;
  onConfirm: () => void;
  disabled?: boolean;
  busy?: boolean;
}

/** Action destructive en deux temps dans la page (pas de window.confirm) : un premier clic arme, le second confirme. */
export function ConfirmButton({ children, onConfirm, disabled, busy }: ConfirmButtonProps) {
  const { t } = useTranslation();
  const [armed, setArmed] = useState(false);

  return (
    <BusyButton
      type="button"
      busy={busy}
      className={armed ? 'btn danger armed' : 'btn danger'}
      disabled={disabled}
      onBlur={() => setArmed(false)}
      onClick={() => {
        if (armed) {
          setArmed(false);
          onConfirm();
        } else {
          setArmed(true);
        }
      }}
    >
      {armed ? t('admin.confirm') : children}
    </BusyButton>
  );
}
