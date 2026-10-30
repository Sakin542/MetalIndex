/** Fluffy cloud shape, drawn as overlapping circles. */
function Cloud({ className = '', style }) {
  return (
    <svg viewBox="0 0 200 90" className={className} style={style} aria-hidden="true">
      <defs>
        <linearGradient id="sky-cloud" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#ffffff" />
          <stop offset="1" stopColor="#e7f2f2" />
        </linearGradient>
      </defs>
      <g fill="url(#sky-cloud)">
        <circle cx="62" cy="52" r="30" />
        <circle cx="100" cy="38" r="36" />
        <circle cx="140" cy="52" r="28" />
        <rect x="36" y="52" width="130" height="30" rx="15" />
      </g>
      <path d="M44 74h120" stroke="#cfe3e1" strokeWidth="3" strokeLinecap="round" opacity="0.7" />
    </svg>
  )
}

/** Sun with slowly turning rays. */
function Sun({ className = '' }) {
  return (
    <svg viewBox="0 0 160 160" className={className} aria-hidden="true">
      <defs>
        <radialGradient id="sky-sun-glow">
          <stop offset="0" stopColor="#fff3c4" />
          <stop offset="0.55" stopColor="#ffe7a0" stopOpacity="0.55" />
          <stop offset="1" stopColor="#ffe7a0" stopOpacity="0" />
        </radialGradient>
        <radialGradient id="sky-sun-core" cx="0.4" cy="0.35" r="0.7">
          <stop offset="0" stopColor="#fff8d6" />
          <stop offset="1" stopColor="#ffd36a" />
        </radialGradient>
      </defs>
      <circle cx="80" cy="80" r="78" fill="url(#sky-sun-glow)" className="origin-center animate-glow [transform-box:view-box]" />
      <g className="origin-center animate-spin-slow [transform-box:view-box]">
        {Array.from({ length: 12 }, (_, i) => (
          <rect key={i} x="77" y="16" width="6" height="18" rx="3" fill="#ffd36a" opacity="0.75" transform={`rotate(${i * 30} 80 80)`} />
        ))}
      </g>
      <circle cx="80" cy="80" r="34" fill="url(#sky-sun-core)" />
      <circle cx="70" cy="70" r="10" fill="#fff" opacity="0.45" />
    </svg>
  )
}

/** Decorative sun and clouds for the top corners of the hero. */
export default function SkyDecor() {
  return (
    <div className="pointer-events-none absolute inset-x-0 top-0 h-56" aria-hidden="true">
      {/* left: sun with a small cloud passing in front */}
      <div className="absolute -left-2 -top-3 sm:left-[5%] sm:top-2">
        <Sun className="h-20 w-20 sm:h-36 sm:w-36" />
        <Cloud className="absolute -right-8 top-10 w-16 animate-float sm:-right-14 sm:top-20 sm:w-28" />
      </div>

      {/* right: two clouds drifting gently */}
      <Cloud className="absolute right-[3%] top-2 w-20 animate-float sm:right-[7%] sm:top-8 sm:w-40" style={{ animationDelay: '-2s' }} />
      <Cloud className="absolute right-[16%] top-16 hidden w-24 animate-float-slow opacity-80 md:block" style={{ animationDelay: '-4s' }} />
    </div>
  )
}
