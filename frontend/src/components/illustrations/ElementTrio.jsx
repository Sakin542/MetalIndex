import { useId } from 'react'

/** Small spot illustration: Pb, Hg and Cd periodic tiles fanned like cards. */
export default function ElementTrio({ className = 'h-24 w-24' }) {
  const uid = useId().replace(/:/g, '')
  const badge = `et-badge-${uid}`
  const teal = `et-teal-${uid}`

  return (
    <svg viewBox="0 0 120 120" className={className} aria-hidden="true">
      <defs>
        <radialGradient id={badge} cx=".5" cy=".4" r=".7">
          <stop offset="0" stopColor="#f3faee" />
          <stop offset="1" stopColor="#dcefe6" />
        </radialGradient>
        <linearGradient id={teal} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#4a862c" />
          <stop offset="1" stopColor="#0b7a86" />
        </linearGradient>
      </defs>

      <circle cx="60" cy="60" r="56" fill={`url(#${badge})`} />

      <g transform="rotate(-16 60 60)">
        <rect x="12" y="46" width="30" height="34" rx="7" fill="#fdf0e1" stroke="#e58a2e" strokeWidth="2" />
        <text x="27" y="72" textAnchor="middle" fontFamily="Fredoka, sans-serif" fontWeight="700" fontSize="15" fill="#c46a14">
          Pb
        </text>
      </g>
      <g transform="rotate(16 60 60)">
        <rect x="74" y="46" width="30" height="34" rx="7" fill="#e6f4fb" stroke="#2f8fc9" strokeWidth="2" />
        <text x="93" y="72" textAnchor="middle" fontFamily="Fredoka, sans-serif" fontWeight="700" fontSize="15" fill="#1d6fa8">
          Cd
        </text>
      </g>

      <g className="animate-float transform-fill">
        <rect x="41" y="30" width="38" height="44" rx="8" fill={`url(#${teal})`} />
        <text x="49" y="42" fontFamily="Lexend, sans-serif" fontWeight="600" fontSize="7" fill="#fff" opacity=".8">
          80
        </text>
        <text x="60" y="63" textAnchor="middle" fontFamily="Fredoka, sans-serif" fontWeight="700" fontSize="20" fill="#fff">
          Hg
        </text>
      </g>

      <path d="M44 92c10 4 22 4 32 0" stroke="#4a862c" strokeWidth="3" fill="none" strokeLinecap="round" opacity=".5" />
    </svg>
  )
}
