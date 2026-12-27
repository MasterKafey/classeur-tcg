import { act, renderHook } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { useFitsViewport } from './useFitsViewport';

afterEach(() => {
  vi.unstubAllGlobals();
});

function elementOfHeight(height: number) {
  const element = document.createElement('div');
  Object.defineProperty(element, 'offsetHeight', { value: height });
  return { current: element };
}

describe('useFitsViewport', () => {
  it('vrai quand l’élément tient dans la fenêtre', () => {
    vi.stubGlobal('innerHeight', 800);
    const ref = elementOfHeight(500);

    const { result } = renderHook(() => useFitsViewport(ref));

    expect(result.current).toBe(true);
  });

  it('faux quand il dépasse, et se met à jour au redimensionnement', () => {
    vi.stubGlobal('innerHeight', 800);
    const ref = elementOfHeight(900);

    const { result } = renderHook(() => useFitsViewport(ref));
    expect(result.current).toBe(false);

    vi.stubGlobal('innerHeight', 1000);
    act(() => {
      window.dispatchEvent(new Event('resize'));
    });
    expect(result.current).toBe(true);
  });

  it('compte le décalage collant dans la hauteur', () => {
    vi.stubGlobal('innerHeight', 800);
    const ref = elementOfHeight(790);

    const { result } = renderHook(() => useFitsViewport(ref, 16));

    expect(result.current).toBe(false);
  });
});
