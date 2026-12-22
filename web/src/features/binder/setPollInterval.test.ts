import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { POLL_INTERVAL_MS } from '../catalog/useFollowedSets';
import { MISSING_IMAGES_POLL_WINDOW_MS, setPollInterval } from './BinderPage';
import { card, DETAIL, RARITIES } from './testData';

const WITHOUT_IMAGE = { ...DETAIL, cards: [card('001', { en: 'No image' }, [RARITIES.C], { imageUrl: null })] };

describe("Réinterrogation d'une extension", () => {
  beforeEach(() => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2026-12-21T10:00:00Z'));
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it('repasser en synchronisation remet la fenêtre des images manquantes à zéro', () => {
    const readySince = { current: null as number | null };

    // Prête depuis presque deux minutes : la fenêtre va se fermer.
    expect(setPollInterval(WITHOUT_IMAGE, readySince)).toBe(POLL_INTERVAL_MS);
    vi.advanceTimersByTime(MISSING_IMAGES_POLL_WINDOW_MS - 1000);
    expect(setPollInterval(WITHOUT_IMAGE, readySince)).toBe(POLL_INTERVAL_MS);

    // Une nouvelle synchronisation, puis de nouveau prête : la fenêtre repart.
    expect(setPollInterval({ ...WITHOUT_IMAGE, status: 'syncing' }, readySince)).toBe(POLL_INTERVAL_MS);
    expect(readySince.current).toBeNull();
    vi.advanceTimersByTime(60_000);
    expect(setPollInterval(WITHOUT_IMAGE, readySince)).toBe(POLL_INTERVAL_MS);
    vi.advanceTimersByTime(MISSING_IMAGES_POLL_WINDOW_MS - 1000);
    expect(setPollInterval(WITHOUT_IMAGE, readySince)).toBe(POLL_INTERVAL_MS);

    vi.advanceTimersByTime(2000);
    expect(setPollInterval(WITHOUT_IMAGE, readySince)).toBe(false);
  });

  it("sans image manquante, une extension prête n'est plus réinterrogée", () => {
    expect(setPollInterval({ ...DETAIL, cards: [card('001', { en: 'Image' })] }, { current: null })).toBe(false);
  });
});
