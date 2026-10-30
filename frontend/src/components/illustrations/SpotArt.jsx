import { useId } from 'react'

// Small round-badge spot illustrations for decorating open space. Decorative only.

function useIds(...names) {
  const uid = useId().replace(/:/g, '')
  return Object.fromEntries(names.map((n) => [n, `sa-${n}-${uid}`]))
}

function Badge({ id }) {
  return (
    <>
      <defs>
        <radialGradient id={id} cx=".5" cy=".4" r=".7">
          <stop offset="0" stopColor="#f3faee" />
          <stop offset="1" stopColor="#dcefe6" />
        </radialGradient>
      </defs>
      <circle cx="60" cy="60" r="56" fill={`url(#${id})`} />
    </>
  )
}

/** Water drop under a magnifying lens — analysing samples. */
export function DropLens({ className = 'h-20 w-20' }) {
  const ids = useIds('badge', 'water')
  return (
    <svg viewBox="0 0 120 120" className={className} aria-hidden="true">
      <Badge id={ids.badge} />
      <defs>
        <linearGradient id={ids.water} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#38bdf0" />
          <stop offset="1" stopColor="#1a68c0" />
        </linearGradient>
      </defs>
      <path d="M52 26c0 0-18 22-18 34a18 18 0 0 0 36 0c0-12-18-34-18-34z" fill={`url(#${ids.water})`} />
      <path d="M43 62a9 9 0 0 0 6 9" stroke="#fff" strokeOpacity=".7" strokeWidth="3" fill="none" strokeLinecap="round" />
      <circle cx="72" cy="66" r="17" fill="#fff" fillOpacity=".35" stroke="#0f3445" strokeWidth="5" />
      <path d="M84 79l12 12" stroke="#0f3445" strokeWidth="7" strokeLinecap="round" />
      <path d="M66 60a7 7 0 0 1 8-3" stroke="#fff" strokeWidth="3" fill="none" strokeLinecap="round" />
    </svg>
  )
}

/** Small globe with a sampling pin and a pulsing ring. */
export function PinGlobe({ className = 'h-20 w-20' }) {
  const ids = useIds('badge', 'water')
  return (
    <svg viewBox="0 0 120 120" className={className} aria-hidden="true">
      <Badge id={ids.badge} />
      <defs>
        <linearGradient id={ids.water} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#38bdf0" />
          <stop offset="1" stopColor="#1a68c0" />
        </linearGradient>
      </defs>
      <circle cx="60" cy="66" r="28" fill={`url(#${ids.water})`} />
      <path
        d="M42 58c6-6 14-4 15 2s-5 6-2 11-6 9-10 5-8-12-3-18zM66 52c6-2 12 1 13 6s-4 4-7 3-6 1-7-3 0-5 1-6zM62 80c4-1 8 1 8 4s-5 4-8 2-2-5 0-6z"
        fill="#5fb84a"
      />
      <circle cx="72" cy="40" r="10" fill="#f2702f" opacity=".35">
        <animate attributeName="r" values="8;16;8" dur="3s" repeatCount="indefinite" />
        <animate attributeName="opacity" values=".45;0;.45" dur="3s" repeatCount="indefinite" />
      </circle>
      <path d="M72 22a10 10 0 0 1 10 10c0 8-10 17-10 17s-10-9-10-17a10 10 0 0 1 10-10z" fill="#0f3445" />
      <circle cx="72" cy="32" r="3.5" fill="#fff" />
    </svg>
  )
}

/** Spinning atom with a leaf nucleus — chemistry for the environment. */
export function AtomLeaf({ className = 'h-20 w-20' }) {
  const ids = useIds('badge', 'ring', 'leaf')
  return (
    <svg viewBox="0 0 120 120" className={className} aria-hidden="true">
      <Badge id={ids.badge} />
      <defs>
        <linearGradient id={ids.ring} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#4a862c" />
          <stop offset="1" stopColor="#0b7a86" />
        </linearGradient>
        <linearGradient id={ids.leaf} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#8fd05f" />
          <stop offset="1" stopColor="#3b7023" />
        </linearGradient>
      </defs>
      <g fill="none" stroke={`url(#${ids.ring})`} strokeWidth="2.4">
        <animateTransform attributeName="transform" type="rotate" from="0 60 60" to="360 60 60" dur="18s" repeatCount="indefinite" />
        <ellipse cx="60" cy="60" rx="40" ry="14" />
        <ellipse cx="60" cy="60" rx="40" ry="14" transform="rotate(60 60 60)" />
        <ellipse cx="60" cy="60" rx="40" ry="14" transform="rotate(120 60 60)" />
        <circle cx="100" cy="60" r="4" fill="#19a7d6" stroke="none" />
        <circle cx="40" cy="25" r="4" fill="#4a862c" stroke="none" />
        <circle cx="40" cy="95" r="4" fill="#0b7a86" stroke="none" />
      </g>
      <path d="M50 70c-2-14 6-24 22-26 2 14-6 24-22 26z" fill={`url(#${ids.leaf})`} />
      <path d="M52 68c6-6 12-12 18-22" stroke="#fff" strokeOpacity=".7" strokeWidth="1.6" fill="none" />
    </svg>
  )
}

/** Three test tubes holding water, soil and sediment extracts. */
export function TestTubes({ className = 'h-20 w-20' }) {
  const ids = useIds('badge')
  const tubes = [
    [38, '#38bdf0', 54],
    [60, '#c48a4a', 46],
    [82, '#6fd0b0', 60],
  ]
  return (
    <svg viewBox="0 0 120 120" className={className} aria-hidden="true">
      <Badge id={ids.badge} />
      <rect x="28" y="84" width="64" height="8" rx="3" fill="#0f3445" />
      {tubes.map(([x, c, y]) => (
        <g key={x}>
          <rect x={x - 7} y="26" width="14" height="60" rx="7" fill="#fff" stroke="#0f3445" strokeWidth="2.5" />
          <rect x={x - 5} y={y} width="10" height={86 - y - 2} rx="5" fill={c} />
          <rect x={x - 9} y="23" width="18" height="5" rx="2" fill="#0f3445" />
        </g>
      ))}
    </svg>
  )
}
