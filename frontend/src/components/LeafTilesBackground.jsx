// Animated page background: leaves drifting down the screen while small
// periodic-table tiles flip green one after another.
// Fixed behind the page content; sections with their own solid background
// (like the home hero) simply cover it.

const LEAF_COLORS = ['#6fb34f', '#4c9a3f', '#8fd05f']

// Deterministic spread so leaves don't fall in step.
const LEAVES = Array.from({ length: 12 }, (_, i) => ({
  left: (i * 37 + 5) % 100,
  size: 18 + ((i * 7) % 14),
  duration: 14 + ((i * 5) % 11),
  delay: -((i * 13) % 24),
  dx: `${((i % 3) - 1) * 60 + 40}px`,
  rot: `${200 + ((i * 47) % 220)}deg`,
  color: LEAF_COLORS[i % LEAF_COLORS.length],
}))

const RIGHT_TILES = ['Pb', 'Cd', 'Hg', 'As', 'Cr', 'Zn']
const LEFT_TILES = ['Ni', 'Cu', 'Fe', 'Mn']

function Leaf({ leaf, hideOnMobile }) {
  return (
    <svg
      viewBox="0 0 24 24"
      className={`leafbg-leaf absolute top-0 ${hideOnMobile ? 'hidden sm:block' : ''}`}
      style={{
        left: `${leaf.left}%`,
        width: leaf.size,
        height: leaf.size,
        animationDuration: `${leaf.duration}s`,
        animationDelay: `${leaf.delay}s`,
        '--leaf-dx': leaf.dx,
        '--leaf-rot': leaf.rot,
      }}
    >
      <path d="M4 20 C4 9 11 4 20 4 C20 13 15 20 4 20 Z M4 20 L13 11" fill={leaf.color} fillOpacity=".75" stroke="#3b7023" strokeWidth="1.2" />
    </svg>
  )
}

function Tiles({ symbols, cols, className }) {
  return (
    <div className={`absolute gap-2 ${className}`} style={{ gridTemplateColumns: `repeat(${cols}, minmax(0, 1fr))` }}>
      {symbols.map((s, i) => (
        <span
          key={s}
          className="leafbg-tile grid h-12 w-11 place-items-center rounded-lg border border-ink/15 bg-white/80 font-display text-[15px] font-semibold text-ink/70"
          style={{ animationDelay: `${-((i * 5) % symbols.length) * (7 / symbols.length)}s` }}
        >
          {s}
        </span>
      ))}
    </div>
  )
}

/**
 * @param {{ subtle?: boolean, className?: string }} props
 * subtle: lighter version for dense screens such as the dashboard.
 */
export default function LeafTilesBackground({ subtle = false, className = '' }) {
  return (
    <div
      aria-hidden="true"
      className={`pointer-events-none fixed inset-0 -z-5 overflow-hidden print:hidden ${subtle ? 'opacity-55' : 'opacity-90'} ${className}`}
    >
      {LEAVES.map((leaf, i) => (
        <Leaf key={i} leaf={leaf} hideOnMobile={i % 2 === 1} />
      ))}
      <Tiles symbols={RIGHT_TILES} cols={3} className="bottom-6 right-6 grid" />
      <Tiles symbols={LEFT_TILES} cols={2} className="bottom-6 left-6 hidden md:grid" />
    </div>
  )
}
