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

/** Les fenêtres modales y inscrivent un emplacement : les notifications s'y affichent, donc dans leur piège de focus. */
export interface ToastHost {
  /** Inscrit l'emplacement d'une fenêtre ouverte ; renvoie la désinscription. La plus récente reçoit les notifications. */
  register(slot: HTMLElement): () => void;
}

export const ToastHostContext = createContext<ToastHost | null>(null);
