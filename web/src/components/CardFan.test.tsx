import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { CardFan, CardFanBacks } from './CardFan';

const image = (name: string) => ({ src: `/api/catalog/images/yugioh/DEMO1/${name}.jpg`, alt: name });

describe('CardFan', () => {
  it('trois images : trois img avec leur alt, la première au centre', () => {
    const { container } = render(<CardFan images={[image('Meilleure'), image('Deuxième'), image('Troisième')]} />);
    const images = screen.getAllByRole('img');
    expect(images.map((img) => img.getAttribute('alt'))).toEqual(['Meilleure', 'Deuxième', 'Troisième']);
    expect(container.querySelector('.card-fan')).toHaveClass('card-fan--3', 'card-fan--md');
    expect(images[0].closest('.card-fan__item')).toHaveClass('card-fan__item--center');
    expect(images[1].closest('.card-fan__item')).toHaveClass('card-fan__item--left');
    expect(images[2].closest('.card-fan__item')).toHaveClass('card-fan__item--right');
  });

  it('deux images : disposition à deux, sans carte au centre', () => {
    const { container } = render(<CardFan images={[image('A'), image('B')]} size="lg" />);
    expect(container.querySelector('.card-fan')).toHaveClass('card-fan--2', 'card-fan--lg');
    expect(screen.getAllByRole('img')).toHaveLength(2);
    expect(container.querySelector('.card-fan__item--center')).toBeNull();
    expect(container.querySelectorAll('.card-fan__item--left, .card-fan__item--right')).toHaveLength(2);
  });

  it('une image : seule, au centre', () => {
    const { container } = render(<CardFan images={[image('Seule')]} />);
    expect(container.querySelector('.card-fan')).toHaveClass('card-fan--1');
    expect(screen.getByRole('img', { name: 'Seule' }).closest('.card-fan__item')).toHaveClass('card-fan__item--center');
  });

  it('aucune image : ne rend rien', () => {
    const { container } = render(<CardFan images={[]} />);
    expect(container).toBeEmptyDOMElement();
  });
});

describe('CardFanBacks', () => {
  it('CardFanBacks : trois dos décoratifs, masqués aux technologies d’assistance', () => {
    const { container } = render(<CardFanBacks />);
    expect(container.querySelectorAll('.card-back')).toHaveLength(3);
    expect(container.querySelector('.card-fan')).toHaveAttribute('aria-hidden', 'true');
    expect(container.querySelector('.card-fan')).toHaveClass('card-fan--3');
    expect(screen.queryAllByRole('img', { hidden: true })).toHaveLength(0);
    expect(container.querySelector('img')).toBeNull();
  });
});
