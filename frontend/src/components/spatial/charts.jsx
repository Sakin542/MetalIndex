import { fmtDay, fmtNumber } from '../../lib/research.js'
import { ticks } from '../research/charts.jsx'

// Charts of a spatial result. A chosen bar or point shows the same sites on the map.
const INK = '#0f3445'
const BAR = '#e58a3c'
const POINT = '#b9530f'
const LINE = '#1d6fa8'
const AXIS = { fontSize: 11, fill: INK, fillOpacity: 0.75 }
const [W, H, L, R, T, B] = [560, 260, 62, 28, 14, 42]

/** Round marks from the lowest to the highest value; from zero when that is near. */
function marks(low, high, count = 5) {
  if (low >= 0) return ticks(high, count)
  const step = ticks(high - low, count)[1]
  const from = Math.floor(low / step)
  return Array.from({ length: Math.ceil(high / step) - from + 1 }, (_, i) => Number(((from + i) * step).toPrecision(12)))
}
const scaleTo = (steps, from, to) => (v) => from + ((v - steps[0]) / (steps.at(-1) - steps[0])) * (to - from)

function Frame({ label, xs, ys, x, y, xName, yName, p, children }) {
  return (
    <div className="overflow-x-auto">
      <svg viewBox={`0 0 ${W} ${H}`} className="h-auto w-full min-w-110 max-w-180" role="group" aria-label={label}>
        {ys.map((t) => <g key={t}><line x1={L} x2={W - R} y1={y(t)} y2={y(t)} stroke={INK} strokeOpacity={t === ys[0] ? 0.35 : 0.1} /><text x={L - 7} y={y(t) + 4} textAnchor="end" {...AXIS}>{fmtNumber(t, p, 4)}</text></g>)}
        {xs.map((t) => <text key={t} x={x(t)} y={H - B + 17} textAnchor="middle" {...AXIS}>{fmtNumber(t, p, 4)}</text>)}
        <text x={(L + W - R) / 2} y={H - 6} textAnchor="middle" {...AXIS}>{xName}</text>
        <text transform={`translate(13 ${(T + H - B) / 2}) rotate(-90)`} textAnchor="middle" {...AXIS}>{yName}</text>
        {children}
      </svg>
    </div>
  )
}

/** Enter and Space work like a click. */
const pressed = (fn) => ({ role: 'button', tabIndex: 0, onClick: fn, onKeyDown: (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fn() } } })

/** picked: number of the chosen bar or null; onPick(number or null). */
export function Histogram({ histogram, box, scale, p, picked, onPick }) {
  const { edges, counts } = histogram
  const f = scale.factor
  const xs = marks(edges[0] * f, edges.at(-1) * f)
  const ys = ticks(Math.max(...counts), 4).filter(Number.isInteger)
  const x = scaleTo([Math.min(xs[0], edges[0] * f), Math.max(xs.at(-1), edges.at(-1) * f)], L, W - R)
  const y = scaleTo([0, Math.max(ys.at(-1), ...counts)], H - B, T + 34)
  const [middle, h] = [T + 14, 9]
  return (
    <Frame label={`Histogram of the values${scale.unit ? `, ${scale.unit}` : ''}`} xs={xs} ys={ys} x={x} y={y} xName={`Value${scale.unit ? `, ${scale.unit}` : ''}`} yName="Sites" p={p}>
      <g aria-label={`Box plot: middle half from ${scale.text(box.q1)} to ${scale.text(box.q3)}, median ${scale.text(box.median)}`} role="img">
        <line x1={x(box.low * f)} x2={x(box.high * f)} y1={middle} y2={middle} stroke={INK} />
        {[box.low, box.high].map((v, i) => <line key={i} x1={x(v * f)} x2={x(v * f)} y1={middle - 5} y2={middle + 5} stroke={INK} />)}
        <rect x={x(box.q1 * f)} y={middle - h} width={Math.max(1, x(box.q3 * f) - x(box.q1 * f))} height={2 * h} fill="#fde3c0" stroke={INK} />
        <line x1={x(box.median * f)} x2={x(box.median * f)} y1={middle - h} y2={middle + h} stroke={INK} strokeWidth="2.5" />
        {box.values?.map((v, i) => <circle key={i} cx={x(v * f)} cy={middle} r="3.5" fill="#fff" stroke={INK} strokeWidth="1.5" />)}
      </g>
      {counts.map((n, i) => {
        const [left, right] = [x(edges[i] * f), x(edges[i + 1] * f)]
        const text = `${scale.number(edges[i])} to ${scale.text(edges[i + 1])}: ${n} ${n === 1 ? 'site' : 'sites'}`
        return (
          <g key={i} {...(n ? pressed(() => onPick(picked === i ? null : i)) : {})} aria-label={text} aria-pressed={n ? picked === i : undefined} className={n ? 'group cursor-pointer outline-none' : ''}>
            <title>{text}</title>
            <rect x={left} y={T + 34} width={right - left} height={H - B - T - 34} fill="transparent" />
            <rect x={left + 1} y={y(n)} width={Math.max(1, right - left - 2)} height={H - B - y(n)} fill={BAR} fillOpacity={picked === null || picked === i ? 1 : 0.35} stroke={picked === i ? INK : 'none'} strokeWidth="2" className="group-hover:stroke-ink group-focus-visible:stroke-ink" />
          </g>
        )
      })}
    </Frame>
  )
}

/** points: [{ x, y, title, id }]; diagonal: the line on which both are equal. */
export function Scatter({ points, label, xName, yName, p, diagonal = false, line = null, picked = null, onPick }) {
  const xs = marks(Math.min(...points.map((q) => q.x)), Math.max(...points.map((q) => q.x), ...(line ?? []).map(([a]) => a)))
  const ys = marks(Math.min(...points.map((q) => q.y)), Math.max(...points.map((q) => q.y), ...(line ?? []).map(([, b]) => b)))
  const [x, y] = [scaleTo(xs, L, W - R), scaleTo(ys, H - B, T)]
  const both = [Math.max(xs[0], ys[0]), Math.min(xs.at(-1), ys.at(-1))]
  // Thousands of points as buttons would make the page slow and useless for the keyboard; the table has them all.
  const buttons = onPick && points.length <= 300
  return (
    <Frame label={label} xs={xs} ys={ys} x={x} y={y} xName={xName} yName={yName} p={p}>
      {diagonal && both[1] > both[0] && <line x1={x(both[0])} y1={y(both[0])} x2={x(both[1])} y2={y(both[1])} stroke={INK} strokeOpacity="0.5" strokeDasharray="5 4" />}
      {points.map((q) => (
        <circle
          key={q.id} cx={x(q.x)} cy={y(q.y)} r={picked?.has(q.id) ? 6 : 4} fill={POINT} fillOpacity={picked && !picked.has(q.id) ? 0.25 : 0.8} stroke="#fff" strokeWidth="1"
          {...(buttons ? { ...pressed(() => onPick(q.id)), 'aria-label': q.title, className: 'cursor-pointer outline-none hover:stroke-ink focus-visible:stroke-ink' } : {})}
        ><title>{q.title}</title></circle>
      ))}
      {line && <path d={line.map(([a, b], i) => `${i ? 'L' : 'M'}${x(a).toFixed(1)} ${y(b).toFixed(1)}`).join('')} fill="none" stroke={LINE} strokeWidth="2" />}
    </Frame>
  )
}

/** The model of a variogram at a distance, as in spatial/engine/surface.py. */
export function variogramAt({ model, nugget, sill, range }, h) {
  const r = h / range
  const rise = model === 'spherical' ? (r >= 1 ? 1 : 1.5 * r - 0.5 * r ** 3) : 1 - Math.exp(model === 'exponential' ? -3 * r : -((r / (4 / 7)) ** 2))
  return nugget + (sill - nugget) * rise
}

export function Variogram({ variogram: v, p }) {
  const rows = v.lags.map((lag, i) => ({ id: i, x: lag, y: v.semivariance[i], title: `${fmtNumber(lag, p, 3)} m: ${fmtNumber(v.semivariance[i], p, 3)} (${v.pairs[i]} pairs)` })).filter((q) => q.y !== null && q.x !== null)
  const end = Math.max(...rows.map((q) => q.x))
  return <Scatter points={rows} label="Variogram" xName="Distance, m" yName="Semivariance" p={p} line={Array.from({ length: 61 }, (_, i) => [(end * i) / 60, variogramAt(v, (end * i) / 60)])} />
}

/** Only days on which samples were taken. day: one of them, or null for all together. */
export function TimeSlider({ days, day, onChange, p }) {
  if (days.length < 2) return null
  const at = day === null ? days.length : days.indexOf(day)
  const text = day === null ? 'All days together' : fmtDay(day, p)
  return (
    <label className="flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px] text-ink">
      <span className="font-semibold">Sampling day</span>
      <input type="range" min="0" max={days.length} value={at} aria-valuetext={text} onChange={(e) => onChange(days[Number(e.target.value)] ?? null)} className="h-6 min-w-40 flex-1 accent-leaf-600" />
      <output className="w-36 tabular-nums">{text}</output>
    </label>
  )
}
