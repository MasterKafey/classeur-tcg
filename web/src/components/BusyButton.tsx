import type { ButtonHTMLAttributes } from 'react';
import { Spinner } from './loading/Spinner';
import { useDelayedFlag } from './loading/useDelayedFlag';

interface BusyButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  busy?: boolean;
}

/** Button with a pending state: disabled and aria-busy at once, decorative spinner after the 150 ms anti-flash delay. */
export function BusyButton({ busy = false, disabled, children, className, ...rest }: BusyButtonProps) {
  const showSpinner = useDelayedFlag(busy);
  return (
    <button
      {...rest}
      className={showSpinner ? `${className ?? ''} btn--busy`.trim() : className}
      disabled={disabled || busy}
      aria-busy={busy || undefined}
    >
      {showSpinner && <Spinner size="sm" />}
      {children}
    </button>
  );
}
