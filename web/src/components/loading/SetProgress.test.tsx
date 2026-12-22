import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import '../../i18n';
import type { SetStatus } from '../../api/types';
import { SetProgress } from './SetProgress';

function states(container: HTMLElement) {
  return Array.from(container.querySelectorAll('.set-progress__step')).map((li) => li.getAttribute('data-state'));
}

describe('SetProgress', () => {
  const cases: [SetStatus, string[]][] = [
    ['listed', ['pending', 'pending', 'pending']],
    ['queued', ['current', 'pending', 'pending']],
    ['syncing', ['done', 'current', 'pending']],
    ['ready', ['done', 'done', 'done']],
    ['failed', ['done', 'error', 'pending']],
  ];

  it.each(cases)('maps %s to its steps (full variant)', (status, expected) => {
    const { container } = render(<SetProgress status={status} variant="full" />);
    expect(states(container)).toEqual(expected);
  });

  it('animates only the current step', () => {
    const { container } = render(<SetProgress status="syncing" />);
    expect(container.querySelectorAll('.set-progress__bar')).toHaveLength(1);
    expect(container.querySelector('.set-progress__step--current .set-progress__bar')).not.toBeNull();
  });

  it('failed has an error step, no animation and the failure label', () => {
    const { container } = render(<SetProgress status="failed" />);
    expect(container.querySelector('.set-progress__step--error')).not.toBeNull();
    expect(container.querySelector('.set-progress__bar')).toBeNull();
    expect(screen.getByText('Erreur, nouvel essai prévu')).toBeInTheDocument();
  });

  it('ready shows the text « Prête » once and no animation', () => {
    const { container } = render(<SetProgress status="ready" />);
    expect(screen.getAllByText('Prête')).toHaveLength(1);
    expect(container.querySelector('.set-progress__bar')).toBeNull();
  });

  it('keeps the steps hidden from assistive technology', () => {
    const { container } = render(<SetProgress status="queued" />);
    expect(container.querySelector('.set-progress__steps')).toHaveAttribute('aria-hidden', 'true');
    expect(screen.getByText('En préparation')).toBeInTheDocument();
  });
});
