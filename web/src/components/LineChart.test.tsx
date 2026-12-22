import { fireEvent, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import '../i18n';
import { LineChart } from './LineChart';

const POINTS = [
  { date: '2026-12-18', value: 1000 },
  { date: '2026-12-19', value: 1250 },
  { date: '2026-12-20', value: 1100 },
];
const format = (value: number) => `${value / 100} €`;

describe('LineChart', () => {
  it('renders nothing with fewer than two points', () => {
    const { container } = render(<LineChart title="Évolution" points={[POINTS[0]]} formatValue={format} />);
    expect(container).toBeEmptyDOMElement();
  });

  it('repeats every point in a visually hidden table', () => {
    render(<LineChart title="Évolution de la cote" points={POINTS} formatValue={format} />);

    const table = screen.getByRole('table', { name: 'Évolution de la cote' });
    expect(table).toHaveClass('sr-only');
    const rows = within(table).getAllByRole('row').slice(1);
    expect(rows.map((row) => row.textContent)).toEqual(['18/12/202610 €', '19/12/202612.5 €', '20/12/202611 €']);
  });

  it('keyboard: focus shows the first point, arrows move the crosshair tooltip', async () => {
    const user = userEvent.setup();
    render(<LineChart title="Évolution de la cote" points={POINTS} formatValue={format} />);

    expect(screen.queryByRole('tooltip')).not.toBeInTheDocument();
    await user.tab();
    const chart = screen.getByRole('group', { name: /Évolution de la cote/ });
    expect(chart).toHaveFocus();
    expect(screen.getByRole('tooltip')).toHaveTextContent('10 €18/12/2026');

    await user.keyboard('{ArrowRight}');
    expect(screen.getByRole('tooltip')).toHaveTextContent('12.5 €19/12/2026');
    await user.keyboard('{End}');
    expect(screen.getByRole('tooltip')).toHaveTextContent('11 €20/12/2026');
    await user.keyboard('{ArrowRight}');
    expect(screen.getByRole('tooltip')).toHaveTextContent('11 €20/12/2026');
    await user.keyboard('{ArrowLeft}{Home}');
    expect(screen.getByRole('tooltip')).toHaveTextContent('10 €18/12/2026');

    await user.tab();
    expect(screen.queryByRole('tooltip')).not.toBeInTheDocument();
  });

  it('arrow keys do not bubble to page-level shortcuts', () => {
    let reached = false;
    const listener = () => {
      reached = true;
    };
    document.addEventListener('keydown', listener);
    render(<LineChart title="Évolution" points={POINTS} formatValue={format} />);
    const chart = screen.getByRole('group', { name: /Évolution/ });
    chart.focus();
    fireEvent.keyDown(chart, { key: 'ArrowRight' });
    document.removeEventListener('keydown', listener);
    expect(reached).toBe(false);
  });

  it('pointer: the crosshair snaps to the nearest point', () => {
    render(<LineChart title="Évolution" points={POINTS} formatValue={format} />);
    const hit = screen.getByTestId('chart-hit');
    // Zone de tracé sur la largeur par défaut : le point du milieu est au centre.
    hit.getBoundingClientRect = () => ({ left: 0, top: 0, width: 520, height: 170, right: 520, bottom: 170, x: 0, y: 0, toJSON: () => ({}) });
    fireEvent.pointerMove(hit, { clientX: 300, clientY: 50 });
    expect(screen.getByRole('tooltip')).toHaveTextContent('12.5 €19/12/2026');
    fireEvent.pointerLeave(hit);
    expect(screen.queryByRole('tooltip')).not.toBeInTheDocument();
  });

  it('the pointer leaving the chart keeps the keyboard position', async () => {
    const user = userEvent.setup();
    render(<LineChart title="Évolution de la cote" points={POINTS} formatValue={format} />);
    const hit = screen.getByTestId('chart-hit');
    hit.getBoundingClientRect = () => ({ left: 0, top: 0, width: 520, height: 170, right: 520, bottom: 170, x: 0, y: 0, toJSON: () => ({}) });

    await user.tab();
    await user.keyboard('{ArrowRight}');
    expect(screen.getByRole('tooltip')).toHaveTextContent('12.5 €19/12/2026');
    fireEvent.pointerMove(hit, { clientX: 520, clientY: 50 });
    expect(screen.getByRole('tooltip')).toHaveTextContent('11 €20/12/2026');
    fireEvent.pointerLeave(hit);

    expect(screen.getByRole('tooltip')).toHaveTextContent('12.5 €19/12/2026');
    await user.keyboard('{ArrowRight}');
    expect(screen.getByRole('tooltip')).toHaveTextContent('11 €20/12/2026');
  });

  it('touch: the tooltip stays after the finger lifts, an outside tap clears it', () => {
    render(
      <>
        <LineChart title="Évolution" points={POINTS} formatValue={format} />
        <p>Ailleurs</p>
      </>,
    );
    const hit = screen.getByTestId('chart-hit');
    hit.getBoundingClientRect = () => ({ left: 0, top: 0, width: 520, height: 170, right: 520, bottom: 170, x: 0, y: 0, toJSON: () => ({}) });

    fireEvent.pointerDown(hit, { clientX: 300, clientY: 50, pointerType: 'touch' });
    // Le navigateur envoie pointerup puis pointerleave quand le doigt se lève.
    fireEvent.pointerUp(hit, { clientX: 300, clientY: 50, pointerType: 'touch' });
    fireEvent.pointerLeave(hit, { pointerType: 'touch' });
    expect(screen.getByRole('tooltip')).toHaveTextContent('12.5 €19/12/2026');

    fireEvent.pointerDown(hit, { clientX: 300, clientY: 50, pointerType: 'touch' });
    expect(screen.getByRole('tooltip')).toBeInTheDocument();
    fireEvent.pointerDown(screen.getByText('Ailleurs'), { pointerType: 'touch' });
    expect(screen.queryByRole('tooltip')).not.toBeInTheDocument();
  });

  it('draws a single series without legend, its title shown as the caption', () => {
    const { container } = render(<LineChart title="Évolution de la cote" points={POINTS} formatValue={format} />);

    expect(container.querySelectorAll('path.line-chart__line')).toHaveLength(1);
    expect(container.querySelector('.legend, [class*="legend"]')).toBeNull();
    expect(screen.queryByRole('list')).not.toBeInTheDocument();
    expect(screen.getByText('Évolution de la cote', { selector: 'figcaption' })).toBeInTheDocument();
  });
});
