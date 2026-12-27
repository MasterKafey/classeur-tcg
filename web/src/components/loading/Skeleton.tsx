import type { CSSProperties } from 'react';
import { CardFanSkeleton } from '../CardFan';
import { cardImageSize } from '../../features/binder/cardImage';
import '../../features/binder/binder.css';

type Size = number | string;

interface SkeletonProps {
  variant?: 'line' | 'block' | 'card';
  width?: Size;
  height?: Size;
  className?: string;
  style?: CSSProperties;
}

/** Shimmering placeholder shape; always decorative. */
export function Skeleton({ variant = 'line', width, height, className, style }: SkeletonProps) {
  const classes = ['skeleton', `skeleton--${variant}`];
  if (className) {
    classes.push(className);
  }
  return <span className={classes.join(' ')} style={{ width, height, ...style }} aria-hidden="true" />;
}

interface SkeletonTextProps {
  lines?: number;
  /** Width of the last line, shorter to read as a paragraph end. */
  lastWidth?: Size;
}

/** A few text lines, the last one shorter. */
export function SkeletonText({ lines = 3, lastWidth = '60%' }: SkeletonTextProps) {
  return (
    <span className="skeleton-text" aria-hidden="true">
      {Array.from({ length: lines }, (_, index) => (
        <Skeleton key={index} variant="line" width={index === lines - 1 && lines > 1 ? lastWidth : undefined} />
      ))}
    </span>
  );
}

interface CardSkeletonGridProps {
  count: number;
  game: string;
}

/** Binder grid placeholder: same list, grid and tile geometry as BinderGrid. */
export function CardSkeletonGrid({ count, game }: CardSkeletonGridProps) {
  const { width, height } = cardImageSize(game);
  return (
    <ul className="binder-grid card-skeleton-grid" aria-hidden="true">
      {Array.from({ length: count }, (_, index) => (
        <li key={index} className="binder-item">
          <div className="binder-item__open">
            <Skeleton variant="card" style={{ aspectRatio: `${width} / ${height}` }} />
            <div className="binder-item__meta">
              <Skeleton variant="line" width="34%" height={11} />
              <Skeleton variant="line" width="82%" height={13} />
            </div>
          </div>
        </li>
      ))}
    </ul>
  );
}

interface TableSkeletonProps {
  rows?: number;
  columns: number;
}

/** Placeholder rows for an admin table (no header: the real one is not known to be needed yet). */
export function TableSkeleton({ rows = 5, columns }: TableSkeletonProps) {
  return (
    <div className="table-wrap" aria-hidden="true">
      <table className="users">
        <tbody>
          {Array.from({ length: rows }, (_, row) => (
            <tr key={row}>
              {Array.from({ length: columns }, (_, column) => (
                <td key={column}>
                  <Skeleton variant="line" width={column === 0 ? '70%' : '90%'} />
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

/** Placeholder rows for a set list (code and name, meta, button). */
export function SetRowsSkeleton({ rows = 4 }: { rows?: number }) {
  return (
    <ul className="set-list set-row-skeleton" aria-hidden="true">
      {Array.from({ length: rows }, (_, index) => (
        <li key={index} className="set-row">
          <Skeleton variant="line" width={180} height={14} />
          <Skeleton variant="line" width={90} />
          <Skeleton variant="block" width={96} height={34} />
        </li>
      ))}
    </ul>
  );
}

/** Placeholder tiles for the followed sets (fan, code and name, progress bar, button). */
export function SetTilesSkeleton({ tiles = 3 }: { tiles?: number }) {
  return (
    <ul className="set-tiles set-tiles-skeleton" aria-hidden="true">
      {Array.from({ length: tiles }, (_, index) => (
        <li key={index} className="set-tile">
          <CardFanSkeleton />
          <Skeleton variant="line" width="70%" height={14} />
          <Skeleton variant="line" width="45%" />
          <Skeleton variant="line" width="100%" height={6} />
          <Skeleton variant="block" width={96} height={34} />
        </li>
      ))}
    </ul>
  );
}
