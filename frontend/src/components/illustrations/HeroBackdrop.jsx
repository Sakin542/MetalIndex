// The README's default metals, placed on a few highlighted tiles.
const SYMBOLS = ['Pb', 'Cd', 'Cr', 'As', 'Hg', 'Ni', 'Cu', 'Zn', 'Fe', 'Mn', 'Co', 'Mo']

const COLS = 26
const ROWS = 9
const W = 64
const H = 76
const GAP = 12

// Build the tile grid once; a scattered few carry a metal symbol.
const TILES = (() => {
  const out = []
  let k = 0
  for (let r = 0; r < ROWS; r++) {
    for (let c = 0; c < COLS; c++) {
      const on = (r * 5 + c * 7) % 11 === 0
      out.push({ x: c * (W + GAP), y: r * (H + GAP), on, sym: on ? SYMBOLS[k++ % SYMBOLS.length] : null, k })
    }
  }
  return out
})()

const VB_W = COLS * (W + GAP)
const VB_H = ROWS * (H + GAP)

/** Decorative hero background: a periodic-table grid laid out as a floor receding into the distance. */
export default function HeroBackdrop({ className = '' }) {
  return (
    <div
      className={`overflow-hidden ${className}`}
      aria-hidden="true"
      style={{
        maskImage: 'linear-gradient(to bottom, transparent 18%, #000 62%)',
        WebkitMaskImage: 'linear-gradient(to bottom, transparent 18%, #000 62%)',
      }}
    >
      <svg
        viewBox={`0 0 ${VB_W} ${VB_H}`}
        preserveAspectRatio="xMidYMax slice"
        className="absolute left-[-30%] bottom-0 h-[115%] w-[160%]"
        style={{ transform: 'perspective(900px) rotateX(58deg)', transformOrigin: '50% 100%' }}
      >
        {TILES.map(({ x, y, on, sym, k }, i) => (
          <g key={i} transform={`translate(${x} ${y})`}>
            <rect
              width={W}
              height={H}
              rx="9"
              fill={on ? '#ffffff' : 'none'}
              fillOpacity={on ? 0.75 : 0}
              stroke={on ? '#4a862c' : '#0b7a86'}
              strokeOpacity={on ? 0.4 : 0.13}
              strokeWidth="2"
            >
              {on && <animate attributeName="stroke-opacity" values="0.25;0.65;0.25" dur="7.2s" begin={`${(k % 12) * 0.6}s`} repeatCount="indefinite" />}
            </rect>
            {on && (
              <text x={W / 2} y={H / 2 + 11} textAnchor="middle" fontFamily="Fredoka, sans-serif" fontWeight="700" fontSize="30" fill="#4a862c" opacity="0.45">
                {sym}
                <animate attributeName="opacity" values="0.3;0.7;0.3" dur="7.2s" begin={`${(k % 12) * 0.6}s`} repeatCount="indefinite" />
              </text>
            )}
          </g>
        ))}
      </svg>
    </div>
  )
}
