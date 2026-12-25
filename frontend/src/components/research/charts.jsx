import { fmtDay, fmtNumber } from '../../lib/research.js'

// Checked for colour-blind readers and for contrast on white.
const GREEN = '#4a862c'
const BLUE = '#1d6fa8'
const INK = '#0f3445'
const AXIS = { fontSize: 11, fill: INK, fillOpacity: 0.7 }

/** Round steps from 0 (or below) to the highest value. */
export function ticks(max, count = 4) {
  if (!(max > 0)) return [0, 1]
  const raw = max / count
  const power = 10 ** Math.floor(Math.log10(raw))
  const step = [1, 2, 2.5, 5, 10].map((n) => n * power).find((s) => s >= raw)
  return Array.from({ length: Math.ceil(max / step - 1e-9) + 1 }, (_, i) => Number((i * step).toPrecision(12)))
}

const day = (date) => new Date(`${date}T00:00:00Z`).getTime()

export function Legend({ items }) {
  return (
    <ul className="flex flex-wrap gap-x-5 gap-y-1 text-[12.5px] text-ink/80">
      {items.map(([label, mark]) => <li key={label} className="flex items-center gap-1.5">{mark}{label}</li>)}
    </ul>
  )
}
const Dot = () => <span className="h-2.5 w-2.5 rounded-full" style={{ background: GREEN }} aria-hidden="true" />
const Line = ({ color, dashed }) => <span className="w-5 border-t-2" style={{ borderColor: color, borderStyle: dashed ? 'dashed' : 'solid' }} aria-hidden="true" />

/** Daily means, the line through them, and how it goes on. points: [{date, value, n}], forecast: [{date, value, low, high}] */
export function TrendChart({ output, unit, factor = 1, p, label }) {
  const { points, forecast = [], intercept, slope_per_day: slope } = output
  const [W, H, L, R, T, B] = [1100, 320, 62, 18, 14, 34]
  const first = day(points[0].date)
  const last = day(forecast.at(-1)?.date ?? points.at(-1).date)
  const steps = ticks(Math.max(...points.map((q) => q.value), ...forecast.map((q) => q.high)) * factor)
  const x = (date) => L + ((day(date) - first) / Math.max(1, last - first)) * (W - L - R)
  const y = (value) => T + (H - T - B) * (1 - Math.min(steps.at(-1), Math.max(0, value * factor)) / steps.at(-1))
  const end = points.at(-1).date
  const lineAt = (date) => intercept + slope * ((day(date) - first) / 864e5)
  const dates = [points[0].date, end, ...(forecast.length ? [forecast.at(-1).date] : [])]
  const path = (rows) => rows.map(([date, value], i) => `${i ? 'L' : 'M'}${x(date).toFixed(1)} ${y(value).toFixed(1)}`).join(' ')
  return (
    <figure className="space-y-3">
      <div className="overflow-x-auto">
        <svg viewBox={`0 0 ${W} ${H}`} className="h-auto w-full min-w-240" role="img" aria-label={`${label} over time, ${unit}`}>
          {steps.map((t) => (
            <g key={t}>
              <line x1={L} x2={W - R} y1={y(t / factor)} y2={y(t / factor)} stroke={INK} strokeOpacity={t === 0 ? 0.35 : 0.1} />
              <text x={L - 8} y={y(t / factor) + 4} textAnchor="end" {...AXIS}>{fmtNumber(t, p)}</text>
            </g>
          ))}
          {forecast.length > 0 && <path d={`${path(forecast.map((q) => [q.date, q.high]))} ${forecast.toReversed().map((q) => `L${x(q.date).toFixed(1)} ${y(q.low).toFixed(1)}`).join(' ')} Z`} fill={BLUE} fillOpacity="0.13" />}
          <path d={path([[points[0].date, lineAt(points[0].date)], [end, lineAt(end)]])} fill="none" stroke={BLUE} strokeWidth="2" />
          {forecast.length > 0 && <path d={path([[end, lineAt(end)], ...forecast.map((q) => [q.date, q.value])])} fill="none" stroke={BLUE} strokeWidth="2" strokeDasharray="6 5" />}
          {points.map((q) => (
            <g key={q.date} className="group">
              <circle cx={x(q.date)} cy={y(q.value)} r="13" fill="transparent"><title>{`${fmtDay(q.date, p)}: ${fmtNumber(q.value * factor, p, 4)} ${unit} (${q.n} ${q.n === 1 ? 'result' : 'results'})`}</title></circle>
              <circle cx={x(q.date)} cy={y(q.value)} r="4.5" fill={GREEN} stroke="#fff" strokeWidth="2" pointerEvents="none" className="group-hover:stroke-ink" />
            </g>
          ))}
          {[...new Set(dates)].map((d, i, all) => <text key={d} x={x(d)} y={H - 10} textAnchor={i === 0 ? 'start' : i === all.length - 1 ? 'end' : 'middle'} {...AXIS}>{fmtDay(d, p)}</text>)}
        </svg>
      </div>
      <figcaption><Legend items={[['Mean of a day', <Dot key="d" />], ['Trend', <Line key="l" color={BLUE} />], ...(forecast.length ? [['Prediction with its 95 % range', <Line key="f" color={BLUE} dashed />]] : [])]} /></figcaption>
    </figure>
  )
}

/** Bars from zero. rows: [{ name, value, title }]; reference: { name, value } */
export function BarChart({ rows, unit, factor = 1, p, label, reference }) {
  const limit = reference?.value ?? null
  const max = Math.max(...rows.map((r) => r.value), limit ?? 0) || 1
  const width = (value) => `${(value / max) * 100}%`
  return (
    <figure className="space-y-3" aria-label={`${label}, ${unit}`}>
      <ul className="space-y-1.5">
        {rows.map((r) => (
          <li key={r.name} title={r.title} className="grid grid-cols-[minmax(6rem,11rem)_1fr_6.5rem] items-center gap-3 text-[13px] text-ink">
            <span className="truncate">{r.name}</span>
            <span className="relative h-5">
              <span className="absolute inset-y-0 left-0 rounded-r" style={{ width: width(r.value), background: GREEN }} />
              {limit !== null && <span className="absolute -inset-y-1 border-l-2 border-dashed border-ink" style={{ left: width(limit) }} />}
            </span>
            <span className="text-right tabular-nums">{fmtNumber(r.value * factor, p, 4)} {unit}</span>
          </li>
        ))}
      </ul>
      {limit !== null && <figcaption className="flex items-center gap-2 text-[12.5px] text-ink/80"><span className="h-4 border-l-2 border-dashed border-ink" aria-hidden="true" /> {reference.name}: {fmtNumber(limit * factor, p, 4)} {unit}</figcaption>}
    </figure>
  )
}

/** -1 blue, 0 grey, 1 orange; the number is always written in the cell. */
function shade(r) {
  const mix = (from, to, t) => from.map((c, i) => Math.round(c + (to[i] - c) * t))
  return `rgb(${mix([240, 239, 236], r < 0 ? [126, 178, 218] : [240, 160, 98], Math.abs(r)).join(' ')})`
}

export function CorrelationMatrix({ metals, pairs, p }) {
  const of = (a, b) => pairs.find((q) => (q.a === a && q.b === b) || (q.a === b && q.b === a))
  return (
    <figure className="space-y-3">
      <div className="overflow-x-auto">
        <table className="border-separate border-spacing-0.5 text-center text-[13px] text-ink">
          <caption className="sr-only">Correlation of the metals</caption>
          <thead><tr><td />{metals.map((m) => <th key={m} scope="col" className="px-2 py-1 font-semibold">{m}</th>)}</tr></thead>
          <tbody>
            {metals.map((a) => (
              <tr key={a}>
                <th scope="row" className="px-2 py-1 text-right font-semibold">{a}</th>
                {metals.map((b) => {
                  const pair = of(a, b)
                  if (a === b) return <td key={b} className="h-11 w-14 text-ink/45">1</td>
                  return <td key={b} title={pair ? `${a} and ${b}: r = ${fmtNumber(pair.r, p, 3)}, ${pair.n} samples` : 'Not enough common samples'} className="h-11 w-14 rounded tabular-nums" style={{ background: pair ? shade(pair.r) : 'transparent' }}>{pair ? fmtNumber(Number(pair.r.toFixed(2)), p) : '–'}</td>
                })}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <figcaption className="text-[12.5px] text-ink/75">1: both metals rise together. 0: no linear relation. −1: one rises while the other falls. A dash: fewer than three samples have both.</figcaption>
    </figure>
  )
}
