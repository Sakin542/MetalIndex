// Background of the welcome banner and of the organization header: the peaks of a laboratory measurement
// (X-ray fluorescence), in the order in which the metals appear. The curve is
// drawn once; then a scan line passes and lights up one metal after another.
// Decoration only. The animations are in index.css (.spectrum-*).
const WIDTH = 960
const HEIGHT = 120
const PEAKS = [
  ['Cr', 130, 38],
  ['Fe', 245, 74],
  ['Cu', 375, 34],
  ['Zn', 455, 52],
  ['As', 590, 82],
  ['Pb', 715, 60],
  ['Cd', 860, 44],
]
const SCAN_SECONDS = 10

const level = (x) =>
  HEIGHT - 10 - PEAKS.reduce((sum, [, at, height]) => sum + height * Math.exp(-(((x - at) / 9) ** 2)), 0) - 8 * Math.exp(-(((x - 560) / 330) ** 2)) - 1.2 * Math.sin(x * 1.7)
const LINE = `M${Array.from({ length: WIDTH / 3 + 1 }, (_, i) => `${i * 3},${level(i * 3).toFixed(1)}`).join(' L')}`
const GRID = [
  ...Array.from({ length: 16 }, (_, i) => `M${i * 60 + 30},0V${HEIGHT}`),
  ...[20, 50, 80, 110].map((y) => `M0,${y}H${WIDTH}`),
].join('')

/** Wide screens: right of the text. Smaller ones: faint behind it, without the names of the metals. className: where it lies. */
export default function Spectrum({ className }) {
  return (
    <div aria-hidden="true" className={`pointer-events-none absolute right-0 top-0 -z-10 overflow-hidden mask-[linear-gradient(to_right,transparent,#000_4rem)] max-xl:left-0 max-xl:opacity-30 xl:bottom-0 ${className}`}>
      <svg
        viewBox={`0 0 ${WIDTH} ${HEIGHT}`}
        preserveAspectRatio="xMaxYMax meet"
        className="absolute bottom-0 right-0 h-full w-auto max-w-none"
      >
        <path d={GRID} stroke="#fff" strokeOpacity=".06" fill="none" />
        <path d={`${LINE} L${WIDTH},${HEIGHT} L0,${HEIGHT}Z`} fill="#8fd05f" className="spectrum-area" />
        <path d={LINE} pathLength="1" fill="none" stroke="#8fd05f" strokeWidth="1.8" strokeLinejoin="round" className="spectrum-line" />
        {PEAKS.map(([symbol, x]) => (
          <text key={symbol} x={x} y={level(x) - 7} textAnchor="middle" fontSize="14" fontWeight="600" className="spectrum-metal font-display max-xl:hidden" style={{ animationDelay: `${(x / WIDTH) * SCAN_SECONDS}s` }}>
            {symbol}
          </text>
        ))}
        <rect width="1.5" height={HEIGHT} fill="#c9f2a8" className="spectrum-scan" />
      </svg>
    </div>
  )
}
