import { Skeleton } from './loading/Skeleton';

export type CardFanSize = 'sm' | 'md' | 'lg';

interface CardFanImage {
  src: string;
  alt: string;
}

type Slot = 'center' | 'left' | 'right';

/** Slot of each image, by count: the first image (the best) takes the centre whenever there is one. */
const SLOTS: Record<number, Slot[]> = {
  1: ['center'],
  2: ['left', 'right'],
  3: ['center', 'left', 'right'],
};

/** Up to three card images fanned out (−10°, 0°, +10°; −6°, +6° for two), the centre one on top. Geometry in loading.css. */
export function CardFan({ images, size = 'md' }: { images: CardFanImage[]; size?: CardFanSize }) {
  const shown = images.slice(0, 3);
  if (shown.length === 0) {
    return null;
  }
  const slots = SLOTS[shown.length];
  return (
    <div className={`card-fan card-fan--${shown.length} card-fan--${size}`}>
      {shown.map((image, index) => (
        <span key={`${index}-${image.src}`} className={`card-fan__item card-fan__item--${slots[index]}`}>
          <img className="card-fan__img" src={image.src} alt={image.alt} loading="lazy" decoding="async" />
        </span>
      ))}
    </div>
  );
}

/** Decorative silhouette of a three-card fan, for loading zones. */
export function CardFanSkeleton({ size = 'md' }: { size?: CardFanSize }) {
  return (
    <div className={`card-fan card-fan--3 card-fan--${size}`} aria-hidden="true">
      {SLOTS[3].map((slot) => (
        <span key={slot} className={`card-fan__item card-fan__item--${slot}`}>
          <Skeleton variant="card" />
        </span>
      ))}
    </div>
  );
}

/** Decorative silhouette of a three-card fan made of card backs, for sets without a cover yet. */
export function CardFanBacks({ size = 'md' }: { size?: CardFanSize }) {
  return (
    <div className={`card-fan card-fan--3 card-fan--${size}`} aria-hidden="true">
      {SLOTS[3].map((slot) => (
        <span key={slot} className={`card-fan__item card-fan__item--${slot}`}>
          <span className="card-back" />
        </span>
      ))}
    </div>
  );
}
