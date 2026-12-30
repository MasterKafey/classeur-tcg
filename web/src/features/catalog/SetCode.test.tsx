import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import '../../i18n';
import { SetCode } from './SetCode';

describe('SetCode', () => {
  it('shows the French code next to the code when they differ', () => {
    const { container } = render(<SetCode code="LOB" regionalCodes={{ fr: 'LDD', pt: 'LDB' }} />);

    expect(container).toHaveTextContent('LOB · LDD');
    expect(screen.getByTitle('Code imprimé sur les cartes françaises : LDD')).toHaveClass('set-code__regional');
    expect(container).not.toHaveTextContent('LDB');
  });

  it('shows the code alone without a French code', () => {
    const { container } = render(<SetCode code="MAMO" regionalCodes={{ it: 'MIK' }} />);

    expect(container.textContent).toBe('MAMO');
    expect(container.querySelector('.set-code__regional')).toBeNull();
  });

  it('shows the code alone when the regional codes are unknown', () => {
    const { container } = render(<SetCode code="SDK" />);

    expect(container.textContent).toBe('SDK');
  });

  it('shows the region of non-English cards as a chip', () => {
    const { container } = render(<SetCode code="SK2" region="JP" />);

    expect(container).toHaveTextContent('SK2 JP');
    expect(screen.getByText('JP')).toHaveClass('badge', 'set-code__region');
    expect(screen.getByText('JP')).toHaveAttribute('title', 'Cartes japonaises (JP)');
    // Read out in words, not as two letters (a title alone is not read by every screen reader).
    expect(screen.getByText('JP')).toHaveAttribute('aria-hidden', 'true');
    expect(screen.getByText('Cartes japonaises (JP)')).toHaveClass('sr-only');
  });

  it('shows no chip for English cards or an unknown region', () => {
    const english = render(<SetCode code="TKN3" region="EN" />);
    expect(english.container.querySelector('.set-code__region')).toBeNull();
    english.unmount();

    const { container } = render(<SetCode code="TKN3" region={null} />);
    expect(container.textContent).toBe('TKN3');
  });

  it('names a region without a label by its code', () => {
    render(<SetCode code="XX1" region="ZZ" />);

    expect(screen.getByText('ZZ')).toHaveAttribute('title', 'Cartes de la région ZZ');
  });
});
