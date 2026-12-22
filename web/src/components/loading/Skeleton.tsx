import type { CSSProperties } from 'react';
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
