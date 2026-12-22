import { useEffect, useId, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { formatDay } from '../lib/money';

export interface LinePoint {
  /** Jour ISO (AAAA-MM-JJ). */
  date: string;
  value: number;
}

interface LineChartProps {
  /** Nomme la série : légende du graphique et du tableau, pas de boîte de légende (une seule série). */
  title: string;
  points: LinePoint[];
  formatValue(value: number): string;
}

/** Width used until the container is measured (and in tests, where ResizeObserver is absent). */
const DEFAULT_WIDTH = 520;
const HEIGHT = 180;
const MARGIN = { left: 76, right: 12, top: 12, bottom: 26 };

/** Clean tick step close to range / 3 (1, 2 or 5 times a power of ten). */
function niceStep(range: number): number {
  const raw = range / 3;
  const power = 10 ** Math.floor(Math.log10(raw));
  const unit = raw / power;
  return (unit <= 1 ? 1 : unit <= 2 ? 2 : unit <= 5 ? 5 : 10) * power;
}

function yTicks(values: number[]): number[] {
  const min = Math.min(...values);
  const max = Math.max(...values);
  const step = Math.max(1, niceStep(max > min ? max - min : Math.max(Math.abs(max) / 10, 1)));
  const low = Math.floor(min / step) * step;
  let high = Math.ceil(max / step) * step;
  if (high === low) {
    high = low + step;
  }
  const ticks: number[] = [];
  for (let tick = low; tick <= high + step / 2; tick += step) {
    ticks.push(tick);
  }
  return ticks;
}

/** Courbe SVG d'une seule série : réticule et infobulle au survol et au clavier, tableau masqué reprenant les points. */
export function LineChart({ title, points, formatValue }: LineChartProps) {
  const { t } = useTranslation();
  const [width, setWidth] = useState(DEFAULT_WIDTH);
  // Position du pointeur et position au clavier sont distinctes : le pointeur qui sort ne déplace pas la seconde.
  const [pointed, setPointed] = useState<number | null>(null);
  const [keyboard, setKeyboard] = useState<number | null>(null);
  const active = pointed ?? keyboard;
  const container = useRef<HTMLDivElement>(null);
  // Le focus pris par un clic ne donne pas de position au clavier : seul le pointeur est alors sur le graphique.
  const focusedByPointer = useRef(false);
  const tooltipId = useId();
  const drawn = points.length >= 2;

  useEffect(() => {
    const element = container.current;
    if (!element || typeof ResizeObserver === 'undefined') {
      return;
    }
    const observer = new ResizeObserver(([entry]) => {
      const measured = Math.round(entry.contentRect.width);
      if (measured > 0) {
        setWidth(measured);
      }
    });
    observer.observe(element);
    return () => observer.disconnect();
  }, [drawn]);

  // A touch tooltip survives the finger lifting (pointerleave follows pointerup): a tap outside the chart clears it.
  const shown = active !== null;
  useEffect(() => {
    if (!shown) {
      return;
    }
    function onPointerDown(event: globalThis.PointerEvent) {
      if (event.target instanceof Node && !container.current?.contains(event.target)) {
        setPointed(null);
      }
    }
    document.addEventListener('pointerdown', onPointerDown);
    return () => document.removeEventListener('pointerdown', onPointerDown);
  }, [shown]);

  if (!drawn) {
    return null;
  }

  const ticks = yTicks(points.map((point) => point.value));
  const low = ticks[0];
  const high = ticks[ticks.length - 1];
  const plotLeft = MARGIN.left;
  const plotRight = width - MARGIN.right;
  const plotBottom = HEIGHT - MARGIN.bottom;
  const x = (index: number) => plotLeft + (index * (plotRight - plotLeft)) / (points.length - 1);
  const y = (value: number) => MARGIN.top + ((high - value) / (high - low)) * (plotBottom - MARGIN.top);
  const path = points.map((point, index) => `${index === 0 ? 'M' : 'L'}${x(index).toFixed(1)} ${y(point.value).toFixed(1)}`).join(' ');
  const last = points.length - 1;
  const current = active === null ? null : points[active];

  function nearest(event: PointerEvent<SVGRectElement>) {
    const box = event.currentTarget.getBoundingClientRect();
    const svgX = box.width > 0 ? ((event.clientX - box.left) * width) / box.width : 0;
    const ratio = (svgX - plotLeft) / (plotRight - plotLeft);
    setPointed(Math.min(last, Math.max(0, Math.round(ratio * last))));
  }

  function onKeyDown(event: KeyboardEvent<HTMLDivElement>) {
    const moves: Record<string, (index: number) => number> = {
      ArrowLeft: (index) => Math.max(0, index - 1),
      ArrowRight: (index) => Math.min(last, index + 1),
      Home: () => 0,
      End: () => last,
    };
    const move = moves[event.key];
    if (!move) {
      return;
    }
    // Les flèches parcourent les points : elles ne doivent pas changer de carte dans le zoom.
    event.preventDefault();
    event.stopPropagation();
    setPointed(null);
    setKeyboard(move(pointed ?? keyboard ?? 0));
  }

  const activeX = active === null ? 0 : x(active);
  const align = activeX < width / 3 ? 'start' : activeX > (2 * width) / 3 ? 'end' : 'middle';

  return (
    <figure className="line-chart">
      <figcaption className="line-chart__title">{title}</figcaption>
      <div
        ref={container}
        className="line-chart__plot"
        tabIndex={0}
        role="group"
        aria-label={`${title}. ${t('chart.keyboard')}`}
        aria-describedby={current ? tooltipId : undefined}
        onKeyDown={onKeyDown}
        onPointerDownCapture={() => {
          focusedByPointer.current = true;
        }}
        onPointerUp={() => {
          focusedByPointer.current = false;
        }}
        onPointerCancel={() => {
          focusedByPointer.current = false;
        }}
        onFocus={() => {
          if (!focusedByPointer.current) {
            setKeyboard((index) => index ?? 0);
          }
        }}
        onBlur={() => {
          setKeyboard(null);
          setPointed(null);
        }}
      >
        <svg width="100%" height={HEIGHT} viewBox={`0 0 ${width} ${HEIGHT}`} aria-hidden="true" focusable="false">
          <g className="line-chart__grid">
            {ticks.map((tick) => (
              <g key={tick}>
                <line x1={plotLeft} x2={plotRight} y1={y(tick)} y2={y(tick)} />
                <text x={plotLeft - 8} y={y(tick)} textAnchor="end" dominantBaseline="middle">
                  {formatValue(tick)}
                </text>
              </g>
            ))}
            <text x={plotLeft} y={HEIGHT - 6} textAnchor="start">
              {formatDay(points[0].date).slice(0, 5)}
            </text>
            <text x={plotRight} y={HEIGHT - 6} textAnchor="end">
              {formatDay(points[last].date).slice(0, 5)}
            </text>
          </g>
          <path className="line-chart__line" d={path} />
          {current && (
            <g className="line-chart__cursor">
              <line x1={activeX} x2={activeX} y1={MARGIN.top} y2={plotBottom} />
              <circle cx={activeX} cy={y(current.value)} r={4} />
            </g>
          )}
          {/* Hit area: the whole plot, not the 2px line; the crosshair snaps to the nearest day. */}
          <rect
            data-testid="chart-hit"
            className="line-chart__hit"
            x={0}
            y={0}
            width={width}
            height={HEIGHT}
            onPointerMove={nearest}
            onPointerDown={nearest}
            onPointerLeave={(event) => {
              if (event.pointerType !== 'touch') {
                setPointed(null);
              }
            }}
          />
        </svg>
        {current && (
          <div
            id={tooltipId}
            role="tooltip"
            aria-live="polite"
            className={`line-chart__tooltip line-chart__tooltip--${align}`}
            style={{ left: `${(activeX / width) * 100}%` }}
          >
            <strong>{formatValue(current.value)}</strong>
            <span>{formatDay(current.date)}</span>
          </div>
        )}
      </div>
      <table className="sr-only">
        <caption>{title}</caption>
        <thead>
          <tr>
            <th scope="col">{t('chart.date')}</th>
            <th scope="col">{t('chart.value')}</th>
          </tr>
        </thead>
        <tbody>
          {points.map((point) => (
            <tr key={point.date}>
              <td>{formatDay(point.date)}</td>
              <td>{formatValue(point.value)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </figure>
  );
}
