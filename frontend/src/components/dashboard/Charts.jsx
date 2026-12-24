// Lightweight SVG charts for the dashboard (no chart library needed).
// Values are ratios to a reference value, so water (mg/L) and soil (mg/kg) share one axis.
import { useState } from 'react'
import { fmt } from '../../data/reference.js'

const AXIS = '#0f3445'

/** Round axis from 0 to just above `max`, with 3 to 6 ticks. */
function scale(max) {
  const raw = Math.max(max, 1) / 4
  const pow = 10 ** Math.floor(Math.log10(raw))
  const step = [1, 2, 2.5, 5, 10].map((m) => m * pow).find((s) => s >= raw)
  const count = Math.ceil(Math.max(max, 1) / step)
  return { top: count * step, ticks: Array.from({ length: count + 1 }, (_, i) => +(i * step).toFixed(4)) }
}

function YAxis({ ticks, x0, x1, y }) {
  return ticks.map((t) => (
    <g key={t}>
      <line x1={x0} x2={x1} y1={y(t)} y2={y(t)} stroke={AXIS} strokeOpacity={t === 0 ? 0.25 : 0.08} />
      <text x={x0 - 8} y={y(t) + 3.5} textAnchor="end" fontSize="11" fill={AXIS} fillOpacity="0.65">
        {t}×
      </text>
    </g>
  ))
}

function ReferenceLine({ x0, x1, y }) {
  return <line x1={x0} x2={x1} y1={y(1)} y2={y(1)} stroke={AXIS} strokeOpacity="0.65" strokeWidth="1.5" strokeDasharray="6 4" />
}

/** Readout above the hovered or focused position. `x` is a fraction of the chart width. */
function Tooltip({ x, title, rows }) {
  const shift = x < 0.25 ? '0%' : x > 0.75 ? '-100%' : '-50%'
  return (
    <div
      className="pointer-events-none absolute top-0 z-10 whitespace-nowrap rounded-lg bg-white px-3 py-2 text-[12px] shadow-lg ring-1 ring-ink/12"
      style={{ left: `${x * 100}%`, transform: `translateX(${shift})` }}
    >
      <p className="font-semibold text-ink">{title}</p>
      {rows.map((r) => (
        <p key={r.label} className="mt-0.5 flex items-center gap-2 text-ink/70">
          <span className="h-0.5 w-3 rounded" style={{ background: r.color }} />
          <strong className="tabular-nums text-ink">{r.value == null ? 'No data' : `${fmt(r.value)}×`}</strong> {r.label}
        </p>
      ))}
    </div>
  )
}

function DataTable({ caption, head, rows }) {
  return (
    <table className="sr-only">
      <caption>{caption}</caption>
      <thead>
        <tr>
          {head.map((h) => (
            <th key={h} scope="col">
              {h}
            </th>
          ))}
        </tr>
      </thead>
      <tbody>
        {rows.map(([name, ...cells]) => (
          <tr key={name}>
            <th scope="row">{name}</th>
            {cells.map((c, i) => (
              <td key={i}>{c == null ? 'No data' : fmt(c)}</td>
            ))}
          </tr>
        ))}
      </tbody>
    </table>
  )
}

/** Column with rounded top corners, square on the baseline. */
const column = (x, y, w, h) => {
  const r = Math.min(4, h, w / 2)
  return `M${x} ${y + h}V${y + r}Q${x} ${y} ${x + r} ${y}H${x + w - r}Q${x + w} ${y} ${x + w} ${y + r}V${y + h}Z`
}

/** Grouped bar chart: one group per metal, one bar per series. */
export function GroupedBars({ data, series, label }) {
  const [hover, setHover] = useState(null)
  const W = 460
  const H = 210
  const L = 40
  const R = 8
  const T = 12
  const B = 26
  const { top, ticks } = scale(Math.max(...data.flatMap((d) => series.map((s) => d[s.key] ?? 0))))
  const y = (v) => T + (H - T - B) * (1 - v / top)
  const groupW = (W - L - R) / data.length
  const barW = Math.min(16, (groupW - 12) / series.length)

  return (
    <div className="relative h-full w-full" onMouseLeave={() => setHover(null)}>
      <svg viewBox={`0 0 ${W} ${H}`} className="h-full w-full" aria-hidden="true">
        <YAxis ticks={ticks} x0={L} x1={W - R} y={y} />
        {data.map((d, gi) => {
          const cx = L + groupW * (gi + 0.5)
          const present = series.filter((s) => d[s.key] != null)
          const start = cx - (barW * present.length + 2 * (present.length - 1)) / 2
          return (
            <g key={d.metal} onMouseEnter={() => setHover(gi)}>
              <rect x={L + groupW * gi} y={T} width={groupW} height={H - T} fill={AXIS} fillOpacity={hover === gi ? 0.05 : 0} />
              {present.map((s, si) => (
                <path key={s.key} d={column(start + si * (barW + 2), y(d[s.key]), barW, y(0) - y(d[s.key]))} fill={s.color} />
              ))}
              <text x={cx} y={H - 8} textAnchor="middle" fontSize="12" fontWeight="600" fill={AXIS}>
                {d.metal}
              </text>
            </g>
          )
        })}
        <ReferenceLine x0={L} x1={W - R} y={y} />
      </svg>
      {data[hover] && (
        <Tooltip x={(L + groupW * (hover + 0.5)) / W} title={data[hover].metal} rows={series.map((s) => ({ label: s.label, color: s.color, value: data[hover][s.key] }))} />
      )}
      <DataTable caption={label} head={['Metal', ...series.map((s) => s.label)]} rows={data.map((d) => [d.metal, ...series.map((s) => d[s.key])])} />
    </div>
  )
}

/** Consecutive months with data, so a line is never drawn across a month without any. */
function segments(values) {
  const out = []
  values.forEach((v, i) => {
    if (v == null) return
    if (i > 0 && values[i - 1] != null) out.at(-1).push(i)
    else out.push([i])
  })
  return out
}

/** Multi-series line chart over months; null values leave a gap. */
export function LineTrend({ months, series, label }) {
  const [hover, setHover] = useState(null)
  const W = 400
  const H = 190
  const L = 40
  const R = 24
  const T = 10
  const B = 26
  const { top, ticks } = scale(Math.max(...series.flatMap((s) => s.values.map((v) => v ?? 0))))
  const y = (v) => T + (H - T - B) * (1 - v / top)
  const stepX = (W - L - R) / (months.length - 1)
  const x = (i) => L + stepX * i

  return (
    <div className="relative h-full w-full" onMouseLeave={() => setHover(null)}>
      <svg viewBox={`0 0 ${W} ${H}`} className="h-full w-full" aria-hidden="true">
        <YAxis ticks={ticks} x0={L} x1={W - R} y={y} />
        <ReferenceLine x0={L} x1={W - R} y={y} />
        {hover != null && <line x1={x(hover)} x2={x(hover)} y1={T} y2={y(0)} stroke={AXIS} strokeOpacity="0.35" />}
        {months.map((m, i) => (
          <text key={m} x={x(i)} y={H - 6} textAnchor="middle" fontSize="11" fill={AXIS} fillOpacity="0.7">
            {m}
          </text>
        ))}
        {series.map((s) => (
          <g key={s.key}>
            {segments(s.values).map((seg) => (
              <polyline key={seg[0]} points={seg.map((i) => `${x(i)},${y(s.values[i])}`).join(' ')} fill="none" stroke={s.color} strokeWidth="2" strokeLinejoin="round" />
            ))}
            {s.values.map((v, i) => v != null && <circle key={i} cx={x(i)} cy={y(v)} r="4" fill={s.color} stroke="#fff" strokeWidth="2" />)}
          </g>
        ))}
        {months.map((m, i) => (
          <rect key={m} x={x(i) - stepX / 2} y={0} width={stepX} height={H} fill="transparent" onMouseEnter={() => setHover(i)} />
        ))}
      </svg>
      {months[hover] && <Tooltip x={x(hover) / W} title={months[hover]} rows={series.map((s) => ({ label: s.key, color: s.color, value: s.values[hover] }))} />}
      <DataTable caption={label} head={['Month', ...series.map((s) => s.key)]} rows={months.map((m, i) => [m, ...series.map((s) => s.values[i])])} />
    </div>
  )
}

export function Legend({ items, reference = false }) {
  return (
    <ul className="flex flex-wrap items-center gap-x-4 gap-y-1 text-[12px] font-medium text-ink/75">
      {items.map(({ label, color }) => (
        <li key={label} className="flex items-center gap-1.5">
          <span className="h-2.5 w-2.5 rounded-full" style={{ background: color }} />
          {label}
        </li>
      ))}
      {reference && (
        <li className="flex items-center gap-1.5">
          <span className="w-4 border-t-[1.5px] border-dashed border-ink/65" />
          Reference (1×)
        </li>
      )}
    </ul>
  )
}
