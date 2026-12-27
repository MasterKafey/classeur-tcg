import { useId } from 'react';

interface LogoProps {
  className?: string;
}

/** Brand mark: a binder page with its ring holes behind a gold card. Same drawing as public/favicon.svg. */
export function Logo({ className = 'logo' }: LogoProps) {
  const gradient = `logo-gold-${useId().replace(/:/g, '')}`;
  return (
    <svg className={className} viewBox="0 0 64 64" aria-hidden="true" focusable="false">
      <defs>
        <linearGradient id={gradient} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#f7dc8c" />
          <stop offset=".55" stopColor="#e6b84a" />
          <stop offset="1" stopColor="#9a6d12" />
        </linearGradient>
      </defs>
      <rect x="8" y="9" width="30" height="43" rx="5" transform="rotate(-13 23 30.5)" fill="#1b2136" stroke="#e6b84a" strokeWidth="2.5" />
      <g transform="rotate(-13 23 30.5)" fill="#e6b84a">
        <circle cx="13.5" cy="18" r="2" />
        <circle cx="13.5" cy="30.5" r="2" />
        <circle cx="13.5" cy="43" r="2" />
      </g>
      <g transform="rotate(9 39 33)">
        <rect x="24" y="11.5" width="30" height="43" rx="5" fill={`url(#${gradient})`} />
        <rect x="28" y="15.5" width="22" height="35" rx="2.5" fill="none" stroke="#151a2c" strokeOpacity=".35" strokeWidth="1.5" />
        <path d="M39 22.5 L48 33 L39 43.5 L30 33 Z" fill="#151a2c" />
        <path d="M39 27.5 L43.5 33 L39 38.5 L34.5 33 Z" fill="#f7dc8c" />
      </g>
    </svg>
  );
}
