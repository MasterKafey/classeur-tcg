import { createContext, useContext } from 'react';

export interface ToastAction {
  label: string;
  onAction(): void;
}

export interface ToastOptions {
  message: string;
  tone?: 'info' | 'error';
  /** Bouton d'action (ex. « Annuler ») ; un clic ferme la notification puis lance l'action. */
  action?: ToastAction;
}

/** Durée d'affichage d'une notification, suspendue tant que la souris ou le focus est dessus. */
export const TOAST_DURATION_MS = 8000;

export const ToastContext = createContext<(toast: ToastOptions) => void>(() => {});

/** Affiche une notification (elle remplace la précédente). */
export function useToast(): (toast: ToastOptions) => void {
  return useContext(ToastContext);
}
