import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { act, render, renderHook, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '../../i18n';
import { mockApi, renderRoute } from '../../test-utils';
import { CardSkeletonGrid } from './Skeleton';
import { Loading } from './Loading';
import { useDelayedFlag } from './useDelayedFlag';

afterEach(() => {
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

describe('useDelayedFlag', () => {
  it('reste faux avant 150 ms, devient vrai à 150 ms et retombe aussitôt', () => {
    vi.useFakeTimers();
    const { result, rerender } = renderHook(({ active }) => useDelayedFlag(active), { initialProps: { active: true } });
    expect(result.current).toBe(false);
    act(() => vi.advanceTimersByTime(149));
    expect(result.current).toBe(false);
    act(() => vi.advanceTimersByTime(1));
    expect(result.current).toBe(true);
    rerender({ active: false });
    expect(result.current).toBe(false);
  });

  it('repart de zéro quand il redevient actif', () => {
    vi.useFakeTimers();
    const { result, rerender } = renderHook(({ active }) => useDelayedFlag(active), { initialProps: { active: true } });
    act(() => vi.advanceTimersByTime(150));
    rerender({ active: false });
    rerender({ active: true });
    expect(result.current).toBe(false);
    act(() => vi.advanceTimersByTime(150));
    expect(result.current).toBe(true);
  });
});

describe('Loading', () => {
  it('annonce son libellé tout de suite et ne montre la silhouette qu’après 150 ms', () => {
    vi.useFakeTimers();
    render(
      <Loading label="Chargement de la cote…">
        <div data-testid="silhouette" />
      </Loading>,
    );
    expect(screen.getByRole('status')).toHaveTextContent('Chargement de la cote…');
    expect(screen.queryByTestId('silhouette')).not.toBeInTheDocument();
    act(() => vi.advanceTimersByTime(150));
    const silhouette = screen.getByTestId('silhouette');
    expect(silhouette.closest('[aria-hidden="true"]')).not.toBeNull();
  });
});

describe('CardSkeletonGrid', () => {
  it('rend autant de silhouettes masquées que demandé', () => {
    const { container } = render(<CardSkeletonGrid count={5} game="yugioh" />);
    const grid = container.querySelector('.binder-grid');
    expect(grid).not.toBeNull();
    expect(grid).toHaveAttribute('aria-hidden', 'true');
    const tiles = container.querySelectorAll('.binder-item .skeleton--card');
    expect(tiles).toHaveLength(5);
    tiles.forEach((tile) => expect(tile.closest('[aria-hidden="true"]')).not.toBeNull());
    expect((tiles[0] as HTMLElement).style.aspectRatio).toBe('421 / 614');
  });

  it('prend le format des cartes du jeu', () => {
    const { container } = render(<CardSkeletonGrid count={1} game="magic" />);
    expect((container.querySelector('.skeleton--card') as HTMLElement).style.aspectRatio).toBe('488 / 680');
  });
});

describe('RequireAuth', () => {
  it('affiche l’écran de démarrage pendant la vérification de session', async () => {
    // /api/me never answers: the session stays pending.
    mockApi({ 'GET /api/me': () => new Promise(() => {}) });
    renderRoute('/compte');
    expect(await screen.findByRole('status')).toHaveTextContent('Chargement…');
    expect(document.querySelector('.splash')).not.toBeNull();
  });
});

/** Selectors of rules declaring `prop` (or its longhands), outside or inside reduced-motion blocks. */
function parseRules(css: string): { selector: string; body: string; reduced: boolean }[] {
  const source = css.replace(/\/\*[\s\S]*?\*\//g, '');
  const rules: { selector: string; body: string; reduced: boolean }[] = [];
  let index = 0;
  const walk = (end: number, reduced: boolean, inKeyframes: boolean) => {
    while (index < end) {
      const open = source.indexOf('{', index);
      const close = source.indexOf('}', index);
      if (close !== -1 && (open === -1 || close < open)) {
        index = close + 1;
        return;
      }
      if (open === -1) {
        index = end;
        return;
      }
      const prelude = source.slice(index, open).trim();
      index = open + 1;
      if (prelude.startsWith('@media')) {
        walk(end, reduced || /prefers-reduced-motion:\s*reduce/.test(prelude), false);
      } else if (prelude.startsWith('@keyframes')) {
        walk(end, reduced, true);
      } else {
        const bodyEnd = source.indexOf('}', index);
        if (!inKeyframes) {
          rules.push({ selector: prelude, body: source.slice(index, bodyEnd), reduced });
        }
        index = bodyEnd + 1;
      }
    }
  };
  walk(source.length, false, false);
  return rules;
}

describe('loading.css', () => {
  it('fige toute animation et toute transition avec prefers-reduced-motion', () => {
    const css = readFileSync(resolve(__dirname, '../../styles/loading.css'), 'utf8');
    const rules = parseRules(css);
    const selectors = (rule: { selector: string }) => rule.selector.split(',').map((s) => s.trim());
    const frozen = (prop: 'animation' | 'transition') =>
      new Set(rules.filter((r) => r.reduced && new RegExp(`(^|;|\\s)${prop}\\s*:\\s*none`).test(r.body)).flatMap(selectors));
    const moving = (prop: 'animation' | 'transition') =>
      rules.filter((r) => !r.reduced && new RegExp(`(^|;|\\s)${prop}(-[a-z-]+)?\\s*:`).test(r.body)).flatMap(selectors);

    // The reduced-motion block must come last: any animation/transition rule after it would override it.
    const lastReduced = rules.map((r) => r.reduced).lastIndexOf(true);
    const after = rules.slice(lastReduced + 1).filter((r) => /(^|;|\s)(animation|transition)(-[a-z-]+)?\s*:/.test(r.body));
    expect(after.map((r) => r.selector), 'règles animées après le bloc reduced-motion').toEqual([]);

    expect(moving('animation').length).toBeGreaterThan(0);
    for (const prop of ['animation', 'transition'] as const) {
      const done = frozen(prop);
      for (const selector of moving(prop)) {
        expect(done, `${selector} garde son ${prop}`).toContain(selector);
      }
    }
  });
});
