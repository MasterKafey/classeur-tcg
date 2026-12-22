import { render, screen, waitFor, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it } from 'vitest';
import '../../i18n';
import type { ShowcaseCard } from '../../api/types';
import { ShowcaseHero } from './ShowcaseHero';

function showcaseCard(number: string, names: Record<string, string>, rarity: string, priceCents: number | null): ShowcaseCard {
  return {
    printingId: `0197c4e0-0000-7000-8000-000000000${number}`,
    setId: '0197c4e0-0000-7000-8000-0000000demo1',
    setCode: 'DEMO1',
    setName: 'Brumes du Marais',
    number,
    names,
    rarity,
    imageUrl: `/api/catalog/images/yugioh/DEMO1/${number}.jpg`,
    priceCents,
  };
}

const THREE_BEST = [
  showcaseCard('007', { fr: 'Dragon des Brumes', en: 'Mist Dragon' }, 'SCR', 4250),
  showcaseCard('003', { en: 'Marsh Witch' }, 'UR', 1200),
  showcaseCard('011', {}, 'SR', null),
];

const renderHero = (ui: ReactNode) => render(<MemoryRouter>{ui}</MemoryRouter>);

describe('ShowcaseHero', () => {
  it('trois cartes : éventail, étiquette, nom, extension, rareté et cote de la meilleure', () => {
    renderHero(<ShowcaseHero cards={THREE_BEST} language="fr" />);
    const hero = screen.getByRole('region', { name: 'Tes plus belles cartes' });
    expect(within(hero).getByText('Tes plus belles cartes')).toBeInTheDocument();
    const images = within(hero).getAllByRole('img');
    expect(images.map((img) => img.getAttribute('alt'))).toEqual(['Dragon des Brumes', 'Marsh Witch', '011']);
    expect(images[0].closest('.card-fan__item')).toHaveClass('card-fan__item--center');
    expect(images[0]).toHaveAttribute('src', '/api/catalog/images/yugioh/DEMO1/007.jpg');
    expect(within(hero).getByRole('heading', { name: 'Dragon des Brumes' })).toBeInTheDocument();
    expect(within(hero).getByText('DEMO1')).toBeInTheDocument();
    expect(within(hero).getByText('Brumes du Marais')).toBeInTheDocument();
    expect(within(hero).getByText('SCR')).toBeInTheDocument();
    expect(within(hero).getByTestId('showcase-price')).toHaveTextContent('42,50 €');
  });

  it('sans langue préférée, le nom anglais puis le numéro', () => {
    renderHero(<ShowcaseHero cards={[THREE_BEST[0]]} language={undefined} />);
    expect(screen.getByRole('heading', { name: 'Mist Dragon' })).toBeInTheDocument();
  });

  it('une carte sans cote : une seule image, pas de cote', () => {
    renderHero(<ShowcaseHero cards={[THREE_BEST[2]]} language="fr" />);
    const hero = screen.getByRole('region', { name: 'Tes plus belles cartes' });
    expect(within(hero).getAllByRole('img')).toHaveLength(1);
    expect(within(hero).queryByTestId('showcase-price')).not.toBeInTheDocument();
  });

  it('les chiffres passés en enfants sont dans le bandeau', () => {
    renderHero(
      <ShowcaseHero cards={THREE_BEST} language="fr">
        <p>chiffres</p>
      </ShowcaseHero>,
    );
    expect(within(screen.getByRole('region', { name: 'Tes plus belles cartes' })).getByText('chiffres')).toBeInTheDocument();
  });

  it('aucune carte : invitation « Ton classeur est vide » vers /extensions, sans éventail', () => {
    const { container } = renderHero(<ShowcaseHero cards={[]} language="fr" />);
    expect(screen.getByText('Ton classeur est vide.')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Choisir des extensions' })).toHaveAttribute('href', '/extensions');
    expect(screen.queryByRole('region', { name: 'Tes plus belles cartes' })).not.toBeInTheDocument();
    expect(container.querySelector('.card-fan')).toBeNull();
  });

  it('pendant le chargement : zone Loading avec une silhouette d’éventail', async () => {
    renderHero(<ShowcaseHero cards={undefined} language="fr" />);
    const status = screen.getByRole('status');
    expect(status).toHaveTextContent('Chargement…');
    await waitFor(() => expect(status.querySelector('.card-fan .skeleton--card')).not.toBeNull());
    expect(status.querySelectorAll('.card-fan__item')).toHaveLength(3);
    expect(status.querySelector('.loading__content')).toHaveAttribute('aria-hidden', 'true');
    expect(screen.queryByRole('img')).not.toBeInTheDocument();
  });
});
