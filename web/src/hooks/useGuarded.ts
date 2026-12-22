import { useRef, useState } from 'react';

/** Exécute une action asynchrone une seule fois à la fois : les ré-entrées (double clic) sont ignorées. */
export function useGuarded() {
  const running = useRef(false);
  const [busy, setBusy] = useState(false);

  async function run(action: () => Promise<void>): Promise<void> {
    if (running.current) {
      return;
    }
    running.current = true;
    setBusy(true);
    try {
      await action();
    } finally {
      running.current = false;
      setBusy(false);
    }
  }

  return { busy, run };
}
