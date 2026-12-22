interface SpinnerProps {
  size?: 'sm' | 'md';
}

/** Decorative spinning ring; the accessible label belongs to the surrounding status zone. */
export function Spinner({ size = 'md' }: SpinnerProps) {
  return <span className={`spinner spinner--${size}`} aria-hidden="true" />;
}
