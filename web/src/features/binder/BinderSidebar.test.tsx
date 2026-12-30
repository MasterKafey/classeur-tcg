import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import '../../i18n';
import type { FollowedSet, SetDetail } from '../../api/types';
import { BinderSidebar } from './BinderSidebar';
import { DEFAULT_PREFS, type BinderPrefs, type RarityCount } from './binderFilters';
import { DETAIL, RARITIES } from './testData';

const RARITY_COUNTS: RarityCount[] = [
  { ...RARITIES.C, owned: 1, available: 3 },
  { ...RARITIES.SCR, owned: 0, available: 1 },
];
const STATUS_COUNTS = { all: 4, owned: 2, missing: 2, duplicates: 1 };
const SUMMARY = { cardCount: 4, ownedCards: 2, copies: 4, duplicates: 2 };
const cover = (count: number) =>
  Array.from({ length: count }, (_, index) => ({ imageUrl: `/img/${index}.jpg` })) as unknown as FollowedSet['cover'];

interface Options {
  cover?: FollowedSet['cover'];
  set?: SetDetail;
  holdings?: 'ready' | 'loading' | 'unavailable';
  statusCounts?: typeof STATUS_COUNTS | null;
  prefs?: BinderPrefs;
}

function setup(options: Options = {}) {
  const onChange = vi.fn();
  const onSelectRarity = vi.fn();
  const view = render(
    <BinderSidebar
      breadcrumbs={<nav aria-label="Fil d'Ariane">fil</nav>}
      set={options.set ?? DETAIL}
      cover={options.cover}
      summary={SUMMARY}
      rarities={RARITY_COUNTS}
      statusCounts={options.statusCounts === undefined ? STATUS_COUNTS : options.statusCounts}
      prefs={options.prefs ?? DEFAULT_PREFS}
      holdings={options.holdings ?? 'ready'}
      value={{ cents: 1250, priceDate: '2026-12-20' }}
      quickEntry={<button type="button">Ajout rapide</button>}
      onChange={onChange}
      onSelectRarity={onSelectRarity}
    />,
  );
  return { ...view, onChange, onSelectRarity };
}

describe('BinderSidebar', () => {
  it('puts the breadcrumbs first in the column', () => {
    const { container } = setup();
    expect(container.querySelector('aside')?.firstElementChild).toBe(screen.getByRole('navigation', { name: "Fil d'Ariane" }));
  });

  it('shows the three cover images as decorative images', () => {
    const { container } = setup({ cover: cover(3) });
    const images = container.querySelectorAll('img.card-fan__img');
    expect(images).toHaveLength(3);
    images.forEach((image) => expect(image).toHaveAttribute('alt', ''));
    expect(container.querySelectorAll('.card-back')).toHaveLength(0);
  });

  it.each([['absent', undefined], ['empty', cover(0)]])('falls back on three card backs when the cover is %s', (_, value) => {
    const { container } = setup({ cover: value });
    expect(container.querySelectorAll('.card-back')).toHaveLength(3);
    expect(container.querySelectorAll('img.card-fan__img')).toHaveLength(0);
  });

  it('titles the set with its code and name', () => {
    setup();
    const title = screen.getByRole('heading', { level: 1 });
    expect(title).toHaveTextContent('DEMO1');
    expect(title).toHaveTextContent('Brumes du Marais');
  });

  it('shows the French code next to the code in the title when it differs', () => {
    setup({ set: { ...DETAIL, code: 'LOB', regionalCodes: { fr: 'LDD' } } });
    expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent('LOB · LDD');
  });

  it('lists the status filters with their counts and switches them', async () => {
    const { onChange } = setup({ prefs: { ...DEFAULT_PREFS, status: 'owned' } });
    const group = screen.getByRole('group', { name: 'Statut' });
    expect(within(group).getByRole('button', { name: 'Possédées 2' })).toHaveAttribute('aria-pressed', 'true');
    expect(within(group).getByRole('button', { name: 'Toutes 4' })).toHaveAttribute('aria-pressed', 'false');
    await userEvent.setup().click(within(group).getByRole('button', { name: 'Manquantes 2' }));
    expect(onChange).toHaveBeenCalledWith({ status: 'missing' });
  });

  it('disables the status filters without counts', () => {
    setup({ statusCounts: null });
    const group = screen.getByRole('group', { name: 'Statut' });
    for (const button of within(group).getAllByRole('button')) {
      expect(button).toBeDisabled();
      expect(button).toHaveAttribute('aria-pressed', 'false');
    }
  });

  it('lists a button per rarity with owned/total and selects it on click', async () => {
    const { onSelectRarity } = setup();
    const group = screen.getByRole('group', { name: 'Raretés' });
    expect(within(group).getByRole('button', { name: 'Commune 1/3' })).toBeInTheDocument();
    await userEvent.setup().click(within(group).getByRole('button', { name: 'Secret Rare 0/1' }));
    expect(onSelectRarity).toHaveBeenCalledWith('SCR');
  });

  it('clears the rarity filter from « Toutes raretés » and from the active rarity', async () => {
    const { onChange } = setup({ prefs: { ...DEFAULT_PREFS, rarity: 'C' } });
    const user = userEvent.setup();
    await user.click(screen.getByRole('button', { name: 'Toutes raretés' }));
    expect(onChange).toHaveBeenLastCalledWith({ rarity: null });
    await user.click(screen.getByRole('button', { name: 'Commune 1/3' }));
    expect(onChange).toHaveBeenLastCalledWith({ rarity: null });
  });

  it('changes the grouping', async () => {
    const { onChange } = setup();
    await userEvent.setup().click(screen.getByRole('button', { name: 'Par version' }));
    expect(onChange).toHaveBeenCalledWith({ group: 'version' });
  });

  it('renders the quick entry content', () => {
    setup();
    expect(screen.getByRole('button', { name: 'Ajout rapide' })).toBeInTheDocument();
  });

  it('puts the history in a details closed by default', () => {
    const { container } = setup();
    const details = container.querySelector('details') as HTMLDetailsElement;
    expect(details.open).toBe(false);
    expect(within(details).getByText('Historique').tagName).toBe('SUMMARY');
  });

  it('shows a silhouette and no ring while holdings load', async () => {
    const { container } = setup({ holdings: 'loading' });
    expect(screen.queryByRole('img', { name: /des cartes possédées/ })).not.toBeInTheDocument();
    expect(screen.getByRole('status')).toHaveTextContent('Chargement de ta collection…');
    await waitFor(() => expect(container.querySelector('.skeleton')).not.toBeNull());
  });

  it('shows the ring and the counters once holdings are known', () => {
    setup();
    const summary = screen.getByRole('group', { name: 'Progression' });
    expect(within(summary).getByRole('img', { name: '50 % des cartes possédées' })).toBeInTheDocument();
    expect(within(summary).getByText('2 / 4')).toBeInTheDocument();
  });

  it('shows the preparation steps while the set is syncing', () => {
    const { container } = setup({ set: { ...DETAIL, status: 'syncing' } });
    expect(container.querySelector('.set-progress--full')).not.toBeNull();
    expect(container.querySelectorAll('.set-progress__step')).toHaveLength(3);
  });
});
