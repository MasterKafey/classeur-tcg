import { act, renderHook } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { useMediaQuery } from './useMediaQuery';

afterEach(() => vi.unstubAllGlobals());

type Listener = (event: { matches: boolean }) => void;

describe('useMediaQuery', () => {
  it('follows the query: true, then false once the media query emits change', () => {
    const listeners = new Set<Listener>();
    const mql = {
      matches: true,
      addEventListener: (_: string, listener: Listener) => listeners.add(listener),
      removeEventListener: (_: string, listener: Listener) => listeners.delete(listener),
    };
    vi.stubGlobal('matchMedia', vi.fn(() => mql));

    const { result, unmount } = renderHook(() => useMediaQuery('(min-width: 900px)'));
    expect(result.current).toBe(true);

    act(() => {
      mql.matches = false;
      listeners.forEach((listener) => listener({ matches: false }));
    });
    expect(result.current).toBe(false);

    unmount();
    expect(listeners.size).toBe(0);
  });

  it('is false when matchMedia does not exist', () => {
    vi.stubGlobal('matchMedia', undefined);
    const { result } = renderHook(() => useMediaQuery('(min-width: 900px)'));
    expect(result.current).toBe(false);
  });
});
