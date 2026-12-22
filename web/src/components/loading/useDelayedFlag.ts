import { useEffect, useState } from 'react';

/** Anti-flash delay: true only once `active` has stayed true for `delayMs`; false as soon as `active` drops. */
export function useDelayedFlag(active: boolean, delayMs = 150): boolean {
  const [elapsed, setElapsed] = useState(false);
  // Reset during render (not in an effect) so the flag falls on the very render where `active` drops.
  if (!active && elapsed) {
    setElapsed(false);
  }
  useEffect(() => {
    if (!active) {
      return undefined;
    }
    const timer = setTimeout(() => setElapsed(true), delayMs);
    return () => clearTimeout(timer);
  }, [active, delayMs]);
  return active && elapsed;
}
