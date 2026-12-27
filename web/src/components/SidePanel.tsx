import { useContext, useEffect, useId, useLayoutEffect, useRef, useState, type KeyboardEvent, type PointerEvent, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { hasOpenModal, lockPageScroll, trapTab } from './Dialog';
import { ToastHostContext } from './toast';

const NON_TEXT_INPUTS = ['button', 'checkbox', 'radio', 'submit', 'reset', 'range', 'color', 'file', 'image'];

/** Whether the key event target is a text entry field, which handles Escape itself (e.g. clearing a search). */
function isTextEntry(target: EventTarget | null): boolean {
  if (!(target instanceof HTMLElement)) {
    return false;
  }
  if (target instanceof HTMLInputElement) {
    return !NON_TEXT_INPUTS.includes(target.type);
  }
  return target instanceof HTMLTextAreaElement || target instanceof HTMLSelectElement || target.isContentEditable;
}

/** Downward drag, in px, past which releasing the drawer's grip or header closes it. */
export const DRAWER_CLOSE_DRAG_PX = 80;

interface SidePanelProps {
  title: ReactNode;
  subtitle?: ReactNode;
  /**
   * false: side panel fixed over the right of the page (no backdrop, no scroll lock, no focus trap, notifications in the page region).
   * true: modal bottom drawer (backdrop, scroll lock, focus trap, notification slot, drag down to close).
   */
  modal: boolean;
  onClose(): void;
  /**
   * Non-modal only: CSS selector of a page region where Escape also closes the panel (e.g. the grid it details), except
   * from a text field of that region, which keeps Escape for itself.
   */
  escapeScope?: string;
  /**
   * Set aside while another dialog is open: kept mounted (content state survives) but hidden, inert and without any
   * modal effect; it does not take the focus when it comes back.
   */
  suspended?: boolean;
  className?: string;
  children: ReactNode;
}

/**
 * Card detail surface that is either a non-modal side panel (wide screens) or a modal bottom drawer (narrow screens).
 * Switching `modal` keeps the same element, so its content and focus survive a resize. The focus moves into it when it
 * opens (and when it turns modal); giving the focus back on close is left to the owner, which knows the right target.
 */
export function SidePanel({ title, subtitle, modal, onClose, escapeScope, suspended = false, className, children }: SidePanelProps) {
  const { t } = useTranslation();
  const titleId = useId();
  const panel = useRef<HTMLElement>(null);
  const toastSlot = useRef<HTMLDivElement>(null);
  const toastHost = useContext(ToastHostContext);
  const dragStart = useRef<number | null>(null);
  const [drag, setDrag] = useState(0);
  const active = !suspended;
  const modalActive = modal && active;
  const suspendedRef = useRef(suspended);
  // Non-modal: the panel starts under the top bar, which scrolls away with the page: it then takes the whole height.
  useLayoutEffect(() => {
    if (modal) {
      return;
    }
    function place() {
      const barBottom = document.querySelector('.topnav')?.getBoundingClientRect().bottom ?? 0;
      panel.current?.style.setProperty('--panel-top', `${Math.max(0, barBottom)}px`);
    }
    place();
    window.addEventListener('scroll', place, { passive: true });
    window.addEventListener('resize', place);
    return () => {
      window.removeEventListener('scroll', place);
      window.removeEventListener('resize', place);
    };
  }, [modal]);
  // Declared before the focus effect, so that effect reads this commit's value.
  useEffect(() => {
    suspendedRef.current = suspended;
  });

  useEffect(() => (modalActive ? lockPageScroll() : undefined), [modalActive]);

  useEffect(() => (modalActive && toastSlot.current ? toastHost?.register(toastSlot.current) : undefined), [modalActive, toastHost]);

  // Focus on open, and again when it turns modal so the trap starts with the focus inside; never while suspended, and
  // coming back from a suspension is not an opening.
  useEffect(() => {
    if (!suspendedRef.current && !panel.current?.contains(document.activeElement)) {
      panel.current?.focus();
    }
  }, [modal]);

  // Non-modal: Escape from inside the panel (or from its scope region) closes it, unless a modal surface is on top
  // (it handles Escape itself) or something already handled the key.
  useEffect(() => {
    if (modal || suspended) {
      return;
    }
    function onKeyDown(event: globalThis.KeyboardEvent) {
      if (event.key !== 'Escape' || event.defaultPrevented || hasOpenModal()) {
        return;
      }
      const target = event.target;
      // Text fields keep Escape for themselves (clearing a search, cancelling a draft).
      if (isTextEntry(target)) {
        return;
      }
      const inPanel = target instanceof Node && panel.current?.contains(target);
      const inScope = escapeScope !== undefined && target instanceof Element && target.closest(escapeScope) !== null;
      // Focus lost on the page (a click on blank space, Safari not focusing buttons): the panel is what Escape is for.
      if (inPanel || inScope || target === document.body) {
        onClose();
      }
    }
    document.addEventListener('keydown', onKeyDown);
    return () => document.removeEventListener('keydown', onKeyDown);
  }, [modal, suspended, escapeScope, onClose]);

  function onModalKeyDown(event: KeyboardEvent<HTMLElement>) {
    if (event.key === 'Escape') {
      event.stopPropagation();
      onClose();
      return;
    }
    if (panel.current) {
      trapTab(event, panel.current);
    }
  }

  function onPointerDown(event: PointerEvent<HTMLElement>) {
    if (event.target instanceof Element && event.target.closest('button, a, input, select, textarea')) {
      return;
    }
    dragStart.current = event.clientY;
    event.currentTarget.setPointerCapture?.(event.pointerId);
  }

  function onPointerMove(event: PointerEvent<HTMLElement>) {
    if (dragStart.current !== null) {
      setDrag(Math.max(0, event.clientY - dragStart.current));
    }
  }

  function onPointerUp(event: PointerEvent<HTMLElement>) {
    if (dragStart.current === null) {
      return;
    }
    const distance = event.clientY - dragStart.current;
    dragStart.current = null;
    setDrag(0);
    if (distance > DRAWER_CLOSE_DRAG_PX) {
      onClose();
    }
  }

  function onPointerCancel() {
    dragStart.current = null;
    setDrag(0);
  }

  const dragHandlers = modalActive ? { onPointerDown, onPointerMove, onPointerUp, onPointerCancel } : {};
  const classes = ['side-panel', 'card', modal ? 'side-panel--drawer' : 'side-panel--overlay', className ?? ''].filter(Boolean).join(' ');

  return (
    <>
      {modalActive && <div className="side-panel-backdrop" onMouseDown={onClose} />}
      <section
        ref={panel}
        className={classes}
        role="dialog"
        aria-modal={modal}
        aria-labelledby={titleId}
        tabIndex={-1}
        hidden={suspended}
        inert={suspended}
        onKeyDown={modalActive ? onModalKeyDown : undefined}
        style={drag > 0 ? { transform: `translateY(${drag}px)`, transition: 'none' } : undefined}
      >
        {modal && <div className="side-panel__grip" aria-hidden="true" {...dragHandlers} />}
        <header className="side-panel__head" {...dragHandlers}>
          <div>
            <h2 id={titleId}>{title}</h2>
            {subtitle && <p className="note">{subtitle}</p>}
          </div>
          <button type="button" className="btn ghost" onClick={onClose}>
            {t('common.close')}
          </button>
        </header>
        {children}
        {modalActive && <div ref={toastSlot} className="dialog__toasts" />}
      </section>
    </>
  );
}
