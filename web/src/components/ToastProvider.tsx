import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { useTranslation } from 'react-i18next';
import { TOAST_DURATION_MS, ToastContext, ToastHostContext, type ToastHost, type ToastOptions } from './toast';

interface ShownToast extends ToastOptions {
  id: number;
}

/**
 * Notifications de l'application : une zone annoncée (role="status") toujours présente, une notification à la fois,
 * fermée automatiquement après quelques secondes sauf tant que la souris ou le focus est dessus. Quand une fenêtre
 * modale est ouverte, la zone s'affiche dans son emplacement (piège de focus compris) au lieu de la page.
 */
export function ToastProvider({ children }: { children: ReactNode }) {
  const { t } = useTranslation();
  const [toast, setToast] = useState<ShownToast | null>(null);
  const [hovered, setHovered] = useState(false);
  const [focused, setFocused] = useState(false);
  const [slots, setSlots] = useState<HTMLElement[]>([]);
  const region = useRef<HTMLDivElement>(null);
  const nextId = useRef(0);
  const paused = hovered || focused;
  const slot = slots.at(-1) ?? null;

  const host = useMemo<ToastHost>(
    () => ({
      register(element) {
        setSlots((current) => [...current, element]);
        return () => setSlots((current) => current.filter((candidate) => candidate !== element));
      },
    }),
    [],
  );

  // La zone change de parent (page ou fenêtre) : elle est recréée, sans événement de sortie de la souris ou du focus.
  const [zoneParent, setZoneParent] = useState(slot);
  if (zoneParent !== slot) {
    setZoneParent(slot);
    setHovered(false);
    setFocused(false);
  }

  const show = useCallback((options: ToastOptions) => {
    nextId.current += 1;
    // The replaced notification leaves with its focus and pointer, without any blur or leave event.
    setHovered(false);
    setFocused(false);
    setToast({ ...options, id: nextId.current });
  }, []);

  const dismiss = useCallback(() => {
    // Le focus était sur la notification : il retourne à la fenêtre qui la contient pour rester dans son piège.
    if (region.current?.contains(document.activeElement)) {
      region.current.closest<HTMLElement>('[role="dialog"]')?.focus();
    }
    setHovered(false);
    setFocused(false);
    setToast(null);
  }, []);

  useEffect(() => {
    if (!toast || paused) {
      return;
    }
    const timer = setTimeout(dismiss, TOAST_DURATION_MS);
    return () => clearTimeout(timer);
  }, [toast, paused, dismiss]);

  const zone = (
    <div
      ref={region}
      className="toast-region"
      role="status"
      aria-live="polite"
      aria-label={t('toast.region')}
      onMouseEnter={() => setHovered(true)}
      onMouseLeave={() => setHovered(false)}
      onFocus={() => setFocused(true)}
      onBlur={(event) => {
        if (!event.currentTarget.contains(event.relatedTarget)) {
          setFocused(false);
        }
      }}
    >
      {toast && (
        <div key={toast.id} className={`toast toast--${toast.tone ?? 'info'}`}>
          <span className="toast__message">{toast.message}</span>
          {toast.action && (
            <button
              type="button"
              className="btn ghost toast__action"
              onClick={() => {
                const action = toast.action;
                dismiss();
                action?.onAction();
              }}
            >
              {toast.action.label}
            </button>
          )}
          <button type="button" className="toast__close" aria-label={t('toast.dismiss')} onClick={dismiss}>
            ×
          </button>
        </div>
      )}
    </div>
  );

  return (
    <ToastContext.Provider value={show}>
      <ToastHostContext.Provider value={host}>
        {children}
        {slot ? createPortal(zone, slot) : zone}
      </ToastHostContext.Provider>
    </ToastContext.Provider>
  );
}
