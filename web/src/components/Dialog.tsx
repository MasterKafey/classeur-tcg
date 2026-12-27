import { useContext, useEffect, useId, useRef, type KeyboardEvent, type ReactNode, type RefObject } from 'react';
import { useTranslation } from 'react-i18next';
import { ToastHostContext } from './toast';

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/** Fenêtres ouvertes (elles peuvent s'imbriquer) : le défilement de la page n'est rendu qu'à la fermeture de la dernière. */
let openDialogs = 0;
let overflowBeforeDialogs = '';

/** Locks the page scroll for a modal surface (Dialog, drawer); returns the unlock. Nested locks share one count. */
export function lockPageScroll(): () => void {
  if (openDialogs === 0) {
    overflowBeforeDialogs = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
  }
  openDialogs += 1;
  return () => {
    openDialogs -= 1;
    if (openDialogs === 0) {
      document.body.style.overflow = overflowBeforeDialogs;
    }
  };
}

/** Whether a modal surface (a Dialog or a modal drawer) is open, from the scroll lock count. */
export function hasOpenModal(): boolean {
  return openDialogs > 0;
}

/** Keeps Tab and Shift+Tab inside `container` (focus trap of a modal surface); other keys are left alone. */
export function trapTab(event: KeyboardEvent<HTMLElement>, container: HTMLElement): void {
  if (event.key !== 'Tab') {
    return;
  }
  const focusable = Array.from(container.querySelectorAll<HTMLElement>(FOCUSABLE));
  if (focusable.length === 0) {
    event.preventDefault();
    return;
  }
  const first = focusable[0];
  const last = focusable[focusable.length - 1];
  if (event.shiftKey && (document.activeElement === first || document.activeElement === container)) {
    event.preventDefault();
    last.focus();
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault();
    first.focus();
  }
}

interface DialogProps {
  title: ReactNode;
  subtitle?: ReactNode;
  onClose(): void;
  /** Élément qui reçoit le focus à l'ouverture (sinon la fenêtre elle-même). */
  initialFocus?: RefObject<HTMLElement | null>;
  className?: string;
  children: ReactNode;
}

/**
 * Fenêtre modale : focus déplacé dedans à l'ouverture et gardé dedans (Tab), Échap ou un clic sur le fond la ferme,
 * le focus revient ensuite à l'élément qui l'avait, et la page derrière ne défile pas. Pas de <dialog> modal natif :
 * les notifications de l'application s'affichent dans la fenêtre ouverte (emplacement inscrit auprès du ToastProvider),
 * donc dans son piège de focus, « Annuler » reste atteignable au clavier.
 */
export function Dialog({ title, subtitle, onClose, initialFocus, className, children }: DialogProps) {
  const { t } = useTranslation();
  const titleId = useId();
  const panel = useRef<HTMLDivElement>(null);
  const toastSlot = useRef<HTMLDivElement>(null);
  const toastHost = useContext(ToastHostContext);

  useEffect(lockPageScroll, []);

  useEffect(() => (toastSlot.current ? toastHost?.register(toastSlot.current) : undefined), [toastHost]);

  useEffect(() => {
    const previous = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    (initialFocus?.current ?? panel.current)?.focus();
    return () => previous?.focus();
  }, [initialFocus]);

  function onKeyDown(event: KeyboardEvent<HTMLDivElement>) {
    if (event.key === 'Escape') {
      event.stopPropagation();
      onClose();
      return;
    }
    if (panel.current) {
      trapTab(event, panel.current);
    }
  }

  return (
    <div
      className="dialog-backdrop"
      onMouseDown={(event) => {
        if (event.target === event.currentTarget) {
          onClose();
        }
      }}
    >
      <div
        ref={panel}
        className={className ? `dialog card ${className}` : 'dialog card'}
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        tabIndex={-1}
        onKeyDown={onKeyDown}
      >
        <header className="dialog__head">
          <div>
            <h2 id={titleId}>{title}</h2>
            {subtitle && <p className="note">{subtitle}</p>}
          </div>
          <button type="button" className="btn ghost" onClick={onClose}>
            {t('common.close')}
          </button>
        </header>
        {children}
        <div ref={toastSlot} className="dialog__toasts" />
      </div>
    </div>
  );
}
