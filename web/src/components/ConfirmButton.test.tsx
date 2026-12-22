import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import '../i18n';
import { ConfirmButton } from './ConfirmButton';

describe('ConfirmButton', () => {
  it('busy: disabled and aria-busy, label kept', () => {
    render(
      <ConfirmButton busy onConfirm={() => undefined}>
        Bloquer
      </ConfirmButton>,
    );
    const button = screen.getByRole('button', { name: 'Bloquer' });
    expect(button).toBeDisabled();
    expect(button).toHaveAttribute('aria-busy', 'true');
  });
});
