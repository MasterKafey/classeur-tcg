import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import '../../i18n';
import type { CollectionValue, ValuePoint } from '../../api/types';
import { ValueSummary } from './ValueSummary';

function value(overrides: Partial<CollectionValue> = {}): CollectionValue {
  return {
    currency: 'EUR',
    priceDate: '2026-12-20',
    totalCents: 7650,
    pricedCopies: 12,
    unpricedCopies: 0,
    sets: [],
    ...overrides,
  };
}

const RISING: ValuePoint[] = [
  { date: '2026-12-18', valueCents: 7000 },
  { date: '2026-12-19', valueCents: 7500 },
  { date: '2026-12-20', valueCents: 7650 },
];

describe('ValueSummary', () => {
  it('shows the formatted total under its heading', () => {
    render(<ValueSummary value={value()} history={RISING} />);

    expect(screen.getByRole('heading', { name: 'Valeur de la collection' })).toBeInTheDocument();
    expect(screen.getByTestId('value-total')).toHaveTextContent('76,50 €');
  });

  it('shows the variation since the previous history point, with its sign', () => {
    render(<ValueSummary value={value()} history={RISING} />);

    expect(screen.getByText('+1,50 € (+2,0 %)')).toBeInTheDocument();
  });

  it('shows a negative variation with a true minus sign', () => {
    const falling: ValuePoint[] = [
      { date: '2026-12-19', valueCents: 7500 },
      { date: '2026-12-20', valueCents: 7425 },
    ];
    render(<ValueSummary value={value({ totalCents: 7425 })} history={falling} />);

    expect(screen.getByText('−0,75 € (−1,0 %)')).toBeInTheDocument();
  });

  it('shows no variation without a previous point', () => {
    render(<ValueSummary value={value()} history={[{ date: '2026-12-20', valueCents: 7650 }]} />);

    expect(screen.queryByTestId('value-variation')).not.toBeInTheDocument();
  });

  it('shows the euro variation without percentage when the previous value is zero', () => {
    const fromZero: ValuePoint[] = [
      { date: '2026-12-19', valueCents: 0 },
      { date: '2026-12-20', valueCents: 7650 },
    ];
    render(<ValueSummary value={value()} history={fromZero} />);

    expect(screen.getByTestId('value-variation')).toHaveTextContent(/^\+76,50\s€$/);
  });

  it('notes the price date and the method', () => {
    render(<ValueSummary value={value()} history={RISING} />);

    expect(screen.getByText('Cote Cardmarket du 20/12/2026 · prix tendance × exemplaires')).toBeInTheDocument();
  });

  it('counts the copies without price', () => {
    const { rerender } = render(<ValueSummary value={value({ unpricedCopies: 3 })} history={RISING} />);
    expect(screen.getByText('3 exemplaires sans cote')).toBeInTheDocument();

    rerender(<ValueSummary value={value({ unpricedCopies: 1 })} history={RISING} />);
    expect(screen.getByText('1 exemplaire sans cote')).toBeInTheDocument();

    rerender(<ValueSummary value={value({ unpricedCopies: 0 })} history={RISING} />);
    expect(screen.queryByText(/sans cote/)).not.toBeInTheDocument();
  });

  it('draws the day-by-day value chart', () => {
    render(<ValueSummary value={value()} history={RISING} />);

    expect(screen.getByRole('table', { name: 'Valeur jour par jour' })).toBeInTheDocument();
  });

  it('without any price, says prices arrive every morning', () => {
    render(
      <ValueSummary value={value({ priceDate: null, totalCents: 0, pricedCopies: 0, unpricedCopies: 4 })} history={[]} />,
    );

    expect(screen.getByText('Pas encore de cote. Elles arrivent chaque matin.')).toBeInTheDocument();
    expect(screen.queryByTestId('value-total')).not.toBeInTheDocument();
    expect(screen.queryByText(/Cote Cardmarket du/)).not.toBeInTheDocument();
  });
});
