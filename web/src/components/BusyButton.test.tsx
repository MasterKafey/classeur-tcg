import { act, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '../i18n';
import { BusyButton } from './BusyButton';

afterEach(() => vi.useRealTimers());

describe('BusyButton', () => {
  it('is a normal button when idle', () => {
    render(<BusyButton className="btn primary">Suivre</BusyButton>);
    const button = screen.getByRole('button', { name: 'Suivre' });
    expect(button).toBeEnabled();
    expect(button).not.toHaveAttribute('aria-busy');
    expect(button).toHaveClass('btn', 'primary');
  });

  it('is disabled and aria-busy at once, keeps its name, and shows a decorative spinner after 150 ms', () => {
    vi.useFakeTimers();
    render(<BusyButton busy>Suivre</BusyButton>);
    const button = screen.getByRole('button', { name: 'Suivre' });
    expect(button).toBeDisabled();
    expect(button).toHaveAttribute('aria-busy', 'true');
    expect(button.querySelector('.spinner')).toBeNull();
    act(() => vi.advanceTimersByTime(150));
    const spinner = button.querySelector('.spinner');
    expect(spinner).toHaveAttribute('aria-hidden', 'true');
    expect(screen.getByRole('button', { name: 'Suivre' })).toBe(button);
  });
});
