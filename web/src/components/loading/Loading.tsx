import type { ReactNode } from 'react';
import { useDelayedFlag } from './useDelayedFlag';

interface LoadingProps {
  /** Screen-reader label (existing i18n text), announced at once. */
  label: string;
  /** Decorative silhouette, shown only after the anti-flash delay. */
  children: ReactNode;
}

/** Accessible loading zone: the label is announced immediately, the silhouette appears after 150 ms. */
export function Loading({ label, children }: LoadingProps) {
  const visible = useDelayedFlag(true);
  return (
    <div className="loading" role="status">
      <span className="sr-only">{label}</span>
      {visible && (
        <div className="loading__content" aria-hidden="true">
          {children}
        </div>
      )}
    </div>
  );
}
