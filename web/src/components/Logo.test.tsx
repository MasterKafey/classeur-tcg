import { render } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { Logo } from './Logo';

describe('Logo', () => {
  it('est décoratif : masqué des lecteurs d’écran', () => {
    const { container } = render(<Logo />);
    const svg = container.querySelector('svg.logo');
    expect(svg).not.toBeNull();
    expect(svg).toHaveAttribute('aria-hidden', 'true');
  });

  it('chaque logo a son propre dégradé, pour que deux logos sur la page ne se marchent pas dessus', () => {
    const { container } = render(<><Logo /><Logo className="autre" /></>);
    const ids = [...container.querySelectorAll('linearGradient')].map((g) => g.id);
    expect(ids).toHaveLength(2);
    expect(new Set(ids).size).toBe(2);
    container.querySelectorAll('svg').forEach((svg, i) => {
      expect(svg.querySelector('[fill^="url(#"]')).toHaveAttribute('fill', `url(#${ids[i]})`);
    });
  });
});
