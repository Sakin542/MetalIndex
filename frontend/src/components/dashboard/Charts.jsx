// Lightweight SVG charts for the dashboard (no chart library needed).

const AXIS = '#0f3445'

function YAxis({ ticks, x0, x1, y, fmt }) {
  return ticks.map((t) => (
    <g key={t}>
      <line x1={x0} x2={x1} y1={y(t)} y2={y(t)} stroke={AXIS} strokeOpacity="0.08" />
      <text x={x0 - 8} y={y(t) + 3.5} textAnchor="end" fontSize="10" fill={AXIS} fillOpacity="0.6">
        {fmt(t)}
      </text>
    </g>
  ))
}

/** Grouped bar chart: one group per metal, one bar per medium. */
export function GroupedBars({ data, series, max = 0.2, step = 0.05, unit = 'mg/L' }) {
  const W = 460
  const H = 210
  const L = 52
  const R = 10
  const T = 12
  const B = 28
  const y = (v) => T + (H - T - B) * (1 - v / max)
  const ticks = Array.from({ length: Math.round(max / step) + 1 }, (_, i) => +(i * step).toFixed(2))
  const groupW = (W - L - R) / data.length
  const barW = Math.min(14, (groupW - 18) / series.length)

  return (
    <svg viewBox={`0 0 ${W} ${H}`} className="h-full w-full" role="img" aria-label={`Heavy metal concentration by medium, ${unit}`}>
      <YAxis ticks={ticks} x0={L} x1={W - R} y={y} fmt={(t) => t.toFixed(2)} />
      <text x="12" y={H / 2} transform={`rotate(-90 12 ${H / 2})`} textAnchor="middle" fontSize="10.5" fontWeight="600" fill={AXIS} fillOpacity="0.75">
        Concentration ({unit})
      </text>
      {data.map((d, gi) => {
        const cx = L + groupW * gi + groupW / 2
        const start = cx - (barW * series.length + 3 * (series.length - 1)) / 2
        return (
          <g key={d.metal}>
            {series.map((s, si) => {
              const v = d[s.key]
              const x = start + si * (barW + 3)
              return (
                <rect
                  key={s.key}
                  x={x}
                  y={y(v)}
                  width={barW}
                  height={y(0) - y(v)}
                  rx="2"
                  fill={s.color}
                  className="origin-bottom transition-opacity hover:opacity-80"
                >
                  <title>{`${d.metal} · ${s.label}: ${v} ${unit}`}</title>
                </rect>
              )
            })}
            <text x={cx} y={H - 8} textAnchor="middle" fontSize="11" fontWeight="600" fill={AXIS}>
              {d.metal}
            </text>
          </g>
        )
      })}
      <line x1={L} x2={W - R} y1={y(0)} y2={y(0)} stroke={AXIS} strokeOpacity="0.25" />
    </svg>
  )
}

/** Multi-series line chart over months. */
export function LineTrend({ months, series, max = 0.2, step = 0.05 }) {
  const W = 400
  const H = 190
  const L = 40
  const R = 14
  const T = 10
  const B = 26
  const y = (v) => T + (H - T - B) * (1 - v / max)
  const x = (i) => L + ((W - L - R) / (months.length - 1)) * i
  const ticks = Array.from({ length: Math.round(max / step) + 1 }, (_, i) => +(i * step).toFixed(2))

  return (
    <svg viewBox={`0 0 ${W} ${H}`} className="h-full w-full" role="img" aria-label="Average heavy metal concentration trend">
      <YAxis ticks={ticks} x0={L} x1={W - R} y={y} fmt={(t) => t.toFixed(2)} />
      {months.map((m, i) => (
        <text key={m} x={x(i)} y={H - 6} textAnchor="middle" fontSize="10" fill={AXIS} fillOpacity="0.7">
          {m}
        </text>
      ))}
      {series.map((s) => (
        <g key={s.key}>
          <polyline
            points={s.values.map((v, i) => `${x(i)},${y(v)}`).join(' ')}
            fill="none"
            stroke={s.color}
            strokeWidth="2"
            strokeLinejoin="round"
            className="draw-line"
          />
          {s.values.map((v, i) => (
            <circle key={i} cx={x(i)} cy={y(v)} r="3.2" fill="#fff" stroke={s.color} strokeWidth="1.8">
              <title>{`${s.key} · ${months[i]}: ${v} mg/L`}</title>
            </circle>
          ))}
        </g>
      ))}
    </svg>
  )
}

export function Legend({ items }) {
  return (
    <ul className="flex flex-wrap items-center gap-x-4 gap-y-1">
      {items.map(({ label, color }) => (
        <li key={label} className="flex items-center gap-1.5 text-[11px] font-medium text-ink/75">
          <span className="h-2.5 w-2.5 rounded-full" style={{ background: color }} />
          {label}
        </li>
      ))}
    </ul>
  )
}
