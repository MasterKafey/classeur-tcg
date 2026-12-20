import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { TOAST_DURATION_MS, ToastContext, type ToastOptions } from './toast';

interface ShownToast extends ToastOptions {
  id: number;
}

/**
 * Notifications de l'application : une zone annoncée (role="status") toujours présente, une notification à la fois,
 * fermée automatiquement après quelques secondes sauf tant que la souris ou le focus est dessus.
 */
export function ToastProvider({ children }: { children: ReactNode }) {
  const { t } = useTranslation();
  const [toast, setToast] = useState<ShownToast | null>(null);
  const [paused, setPaused] = useState(false);
  const nextId = useRef(0);

  const show = useCallback((options: ToastOptions) => {
    nextId.current += 1;
    setPaused(false);
    setToast({ ...options, id: nextId.current });
  }, []);

  const dismiss = useCallback(() => {
    setPaused(false);
    setToast(null);
  }, []);

  useEffect(() => {
    if (!toast || paused) {
      return;
    }
    const timer = setTimeout(dismiss, TOAST_DURATION_MS);
    return () => clearTimeout(timer);
  }, [toast, paused, dismiss]);

  return (
    <ToastContext.Provider value={show}>
      {children}
      <div
        className="toast-region"
        role="status"
        aria-live="polite"
        aria-label={t('toast.region')}
        onMouseEnter={() => setPaused(true)}
        onMouseLeave={() => setPaused(false)}
        onFocus={() => setPaused(true)}
        onBlur={() => setPaused(false)}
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
    </ToastContext.Provider>
  );
}
