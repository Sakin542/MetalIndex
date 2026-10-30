import { useId } from 'react'

/** Small spot illustration: three floating layers — samples, indices, maps. */
export default function DataStack({ className = 'h-24 w-24' }) {
  const badge = `ds-badge-${useId().replace(/:/g, '')}`
  const layer = 'animate-float transform-fill'

  return (
    <svg viewBox="0 0 120 120" className={className} aria-hidden="true">
      <defs>
        <radialGradient id={badge} cx=".5" cy=".4" r=".7">
          <stop offset="0" stopColor="#f3faee" />
          <stop offset="1" stopColor="#dcefe6" />
        </radialGradient>
      </defs>
      <circle cx="60" cy="60" r="56" fill={`url(#${badge})`} />

      {/* samples */}
      <g className={layer}>
        <path d="M60 92l32-12-32-12-32 12z" fill="#c8a776" />
        <path d="M28 80v4l32 12v-4z" fill="#9a6a3a" />
        <path d="M92 80v4l-32 12v-4z" fill="#7d5530" />
      </g>
      {/* indices */}
      <g className={layer} style={{ animationDelay: '-0.6s' }}>
        <path d="M60 74l32-12-32-12-32 12z" fill="#6fd0b0" />
        <path d="M28 62v4l32 12v-4z" fill="#1d8a9c" />
        <path d="M92 62v4l-32 12v-4z" fill="#0b6a75" />
        <path d="M52 62l4-2v-6l-4 2zM60 59l4-2v-10l-4 2zM68 56l4-2v-7l-4 2z" fill="#fff" />
      </g>
      {/* maps */}
      <g className={layer} style={{ animationDelay: '-1.2s' }}>
        <path d="M60 56l32-12-32-12-32 12z" fill="#38bdf0" />
        <path d="M28 44v4l32 12v-4z" fill="#1a68c0" />
        <path d="M92 44v4l-32 12v-4z" fill="#13508f" />
        <path d="M42 44c6-3 12 3 18 0s12 3 18 0" stroke="#fff" strokeWidth="2" fill="none" />
        <circle cx="66" cy="40" r="3" fill="#f2702f" />
      </g>
    </svg>
  )
}
