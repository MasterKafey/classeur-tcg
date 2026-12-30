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
});
