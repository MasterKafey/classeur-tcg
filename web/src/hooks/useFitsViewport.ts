import { useLayoutEffect, useState, type RefObject } from 'react';

/**
 * Whether the element, plus `offset` px (e.g. its sticky top), is no taller than the window. Recomputed on window resize
 * and, where `ResizeObserver` exists, when the element itself changes size.
 */
export function useFitsViewport(ref: RefObject<HTMLElement | null>, offset = 0): boolean {
  const [fits, setFits] = useState(false);

  useLayoutEffect(() => {
    const element = ref.current;
    if (!element) {
      return;
    }
    const measure = () => setFits(element.offsetHeight + offset <= window.innerHeight);
    measure();
    window.addEventListener('resize', measure);
    const observer = typeof ResizeObserver === 'function' ? new ResizeObserver(measure) : null;
    observer?.observe(element);
    return () => {
      window.removeEventListener('resize', measure);
      observer?.disconnect();
    };
  }, [ref, offset]);

  return fits;
}
