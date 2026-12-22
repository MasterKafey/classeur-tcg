import { render, screen, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it } from 'vitest';
import '../../i18n';
import { Breadcrumbs } from './Breadcrumbs';

describe('Breadcrumbs', () => {
  it('rend des liens sauf pour le dernier élément, qui porte aria-current', () => {
    render(
      <MemoryRouter>
        <Breadcrumbs items={[{ label: 'Extensions', to: '/extensions' }, { label: 'Mystic Armory' }]} />
      </MemoryRouter>,
    );
    const nav = screen.getByRole('navigation', { name: "Fil d'Ariane" });
    expect(within(nav).getByRole('link', { name: 'Extensions' })).toHaveAttribute('href', '/extensions');
    expect(within(nav).queryByRole('link', { name: 'Mystic Armory' })).toBeNull();
    expect(within(nav).getByText('Mystic Armory')).toHaveAttribute('aria-current', 'page');
  });
});
