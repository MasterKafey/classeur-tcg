import { useEffect, useId, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useLogout } from '../../features/auth/useLogout';

export function AccountMenu() {
  const { t } = useTranslation();
  const logout = useLogout();
  const [open, setOpen] = useState(false);
  const panelId = useId();
  const root = useRef<HTMLDivElement>(null);
  const button = useRef<HTMLButtonElement>(null);
  const firstItem = useRef<HTMLAnchorElement>(null);

  useEffect(() => {
    if (!open) {
      return;
    }
    firstItem.current?.focus();
    const onPointer = (event: MouseEvent) => {
      if (!root.current?.contains(event.target as Node)) {
        setOpen(false);
      }
    };
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setOpen(false);
        button.current?.focus();
      }
    };
    document.addEventListener('mousedown', onPointer);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onPointer);
      document.removeEventListener('keydown', onKey);
    };
  }, [open]);

  return (
    <div
      className="account-menu"
      ref={root}
      onBlur={(event) => {
        // Focus moved to another element outside the menu (Tab away): close it. A null
        // relatedTarget is ignored: Safari/Firefox on macOS do not focus clicked buttons,
        // and outside clicks are already handled by the mousedown listener.
        const next = event.relatedTarget as Node | null;
        if (open && next !== null && !root.current?.contains(next)) {
          setOpen(false);
        }
      }}
    >
      <button
        ref={button}
        type="button"
        className="account-menu__button"
        aria-label={t('nav.accountMenu')}
        aria-expanded={open}
        aria-controls={open ? panelId : undefined}
        onClick={() => setOpen((v) => !v)}
      >
        <span className="account-menu__caret" aria-hidden="true" />
      </button>
      {open && (
        <div className="account-menu__panel" id={panelId}>
          <Link ref={firstItem} to="/compte" onClick={() => setOpen(false)}>
            {t('nav.myAccount')}
          </Link>
          <button type="button" onClick={logout}>
            {t('nav.logout')}
          </button>
        </div>
      )}
    </div>
  );
}
