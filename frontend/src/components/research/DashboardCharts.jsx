import { Link } from 'react-router-dom'
import { fmtNumber, STATUS } from '../../lib/research.js'
import CountUp from '../dashboard/CountUp.jsx'
import { StatusBadge } from '../access/ui.jsx'
import { Legend, ticks } from './charts.jsx'

// The bars grow when they appear (.grow-y, .grow-x and .draw-arc in index.css).
const GREEN = '#4a862c'
const BLUE = '#1d6fa8'
const RED = '#b3401c'
const Mark = ({ color }) => <span className="h-2.5 w-2.5 shrink-0 rounded-[3px]" style={{ background: color }} aria-hidden="true" />
const month = (value, style) => new Date(`${value}-01T00:00:00Z`).toLocaleDateString('en-GB', { timeZone: 'UTC', ...style })

/** Samples taken and results measured in the last twelve months. rows: [{ month, samples, results }], NULL: not allowed to see */
export function MonthsChart({ rows, p }) {
  const series = [['samples', 'Samples', GREEN], ['results', 'Results', BLUE]].filter(([key]) => rows[0][key] !== null)
  const steps = ticks(Math.max(4, ...rows.flatMap((r) => series.map(([key]) => r[key]))))
  const top = steps.at(-1)
  return (
    <figure className="flex flex-1 flex-col gap-3 p-4 sm:px-5">
      <div className="relative min-h-52 flex-1 pl-9" aria-hidden="true">
        <div className="absolute inset-x-0 bottom-6 top-2">
          {steps.map((t) => (
            <span key={t} className="absolute inset-x-0 flex items-center gap-2" style={{ bottom: `${(t / top) * 100}%`, transform: 'translateY(50%)' }}>
              <span className="w-7 text-right text-[11px] tabular-nums text-ink/70">{fmtNumber(t, p)}</span>
              <span className={`h-px flex-1 ${t === 0 ? 'bg-ink/30' : 'bg-ink/8'}`} />
            </span>
          ))}
        </div>
        <ul className="relative flex h-full pt-2">
          {rows.map((r, i) => (
            <li key={r.month} className="group relative flex min-w-0 flex-1 flex-col">
              <span className="absolute inset-x-0 bottom-6 top-0 rounded bg-ink/5 opacity-0 transition-opacity group-hover:opacity-100" />
              <span className="relative flex flex-1 items-end justify-center gap-0.5 px-[12%]">
                {series.map(([key, , color], k) => <span key={key} className="grow-y max-w-5 flex-1 rounded-t-[4px]" style={{ height: `${(r[key] / top) * 100}%`, background: color, animationDelay: `${i * 35 + k * 60}ms` }} />)}
              </span>
              <span className={`relative h-6 pt-1.5 text-center text-[11px] text-ink/70 ${i % 2 ? 'max-sm:invisible' : ''}`}>{month(r.month, { month: 'short' })}</span>
              <span className={`pointer-events-none absolute top-0 z-10 whitespace-nowrap rounded-lg bg-ink px-3 py-2 text-[12px] text-white opacity-0 transition-opacity group-hover:opacity-100 ${i < 6 ? 'left-full' : 'right-full'}`}>
                <strong className="block">{month(r.month, { month: 'long', year: 'numeric' })}</strong>
                {series.map(([key, label]) => <span key={key} className="block tabular-nums">{label}: {fmtNumber(r[key], p)}</span>)}
              </span>
            </li>
          ))}
        </ul>
      </div>
      <table className="sr-only">
        <caption>Samples and results of the last twelve months</caption>
        <thead><tr><th>Month</th>{series.map(([key, label]) => <th key={key}>{label}</th>)}</tr></thead>
        <tbody>{rows.map((r) => <tr key={r.month}><th scope="row">{month(r.month, { month: 'long', year: 'numeric' })}</th>{series.map(([key]) => <td key={key}>{r[key]}</td>)}</tr>)}</tbody>
      </table>
      {series.length > 1 && <figcaption><Legend items={series.map(([key, label, color]) => [label, <Mark key={key} color={color} />])} /></figcaption>}
    </figure>
  )
}

const STATES = [
  ['approved', 'Approved', GREEN, 'validation_status=approved'], ['review', 'In review', BLUE, 'validation_status=pending&measurement_status=completed'], ['sign_off', 'Not signed off', '#9aaab2', 'measurement_status=pending'],
  ['flagged', 'Flagged', '#d99a1c', 'validation_status=flagged'], ['rejected', 'Rejected', RED, 'validation_status=rejected'],
]

/** How far the results are: a ring, and the same numbers as a list with links. */
export function ResultStates({ counts }) {
  const total = STATES.reduce((sum, [key]) => sum + counts[key], 0)
  const parts = STATES.filter(([key]) => counts[key] > 0)
  const share = (key) => (counts[key] / total) * 100
  let start = 0
  return (
    <div className="flex flex-1 flex-col items-center justify-center gap-4 p-4 sm:flex-row sm:px-5 xl:flex-col">
      <div className="relative h-36 w-36 shrink-0">
        <svg viewBox="0 0 120 120" className="h-full w-full -rotate-90" aria-hidden="true">
          <circle cx="60" cy="60" r="50" fill="none" stroke="#0f3445" strokeOpacity="0.07" strokeWidth="13" />
          {parts.map(([key, label, color], i) => {
            const gap = parts.length > 1 ? 0.8 : 0
            const length = Math.max(0.6, share(key) - gap)
            const at = start
            start += share(key)
            return <circle key={key} cx="60" cy="60" r="50" fill="none" stroke={color} strokeWidth="13" pathLength="100" strokeDasharray={`${length} ${100 - length}`} strokeDashoffset={-at} className="draw-arc" style={{ '--length': length, animationDelay: `${i * 120}ms` }}><title>{`${label}: ${counts[key]}`}</title></circle>
          })}
        </svg>
        <p className="absolute inset-0 grid place-content-center text-center">
          <span className="font-display text-[28px] font-semibold leading-none tabular-nums text-ink"><CountUp value={total} /></span>
          <span className="mt-1 text-[12px] text-ink/70">results</span>
        </p>
      </div>
      <ul className="w-full min-w-0">
        {STATES.map(([key, label, color, query]) => (
          <li key={key}>
            <Link to={`/dashboard/measurements?${query}`} className="flex items-center gap-2 rounded-lg px-2 py-1 text-[13px] text-ink transition-colors hover:bg-mint">
              <Mark color={color} /> <span className="flex-1">{label}</span> <strong className="tabular-nums">{counts[key]}</strong>
            </Link>
          </li>
        ))}
      </ul>
    </div>
  )
}

/** The mean of every metal against its limit; the line is the limit. */
export function MetalsChart({ metals, p }) {
  const rows = metals.rows.slice(0, 8)
  const max = Math.max(1.25, ...rows.map((r) => r.ratio))
  return (
    <figure className="flex flex-1 flex-col justify-between gap-4 p-4 sm:px-5">
      <ul className="flex flex-1 flex-col justify-evenly gap-2.5">
        {rows.map((r, i) => (
          <li key={r.metal} title={`${r.metal}: mean ${fmtNumber(r.mean, p, 3)} ${metals.unit}, limit ${fmtNumber(r.limit, p)} ${metals.unit}, ${r.n} results`} className="grid grid-cols-[1.75rem_1fr_auto] items-center gap-x-3 text-[13px] text-ink">
            <strong className="font-display text-[15px] font-semibold">{r.metal}</strong>
            <span className="relative h-4 rounded-r bg-ink/5">
              <span className="grow-x absolute inset-y-0 left-0 rounded-r-[4px]" style={{ width: `${(r.ratio / max) * 100}%`, background: r.ratio > 1 ? RED : GREEN, animationDelay: `${i * 70}ms` }} />
              <span className="absolute -inset-y-1.5 border-l-2 border-dashed border-ink" style={{ left: `${100 / max}%` }} />
            </span>
            <span className="w-40 text-right tabular-nums max-sm:w-24"><strong>{fmtNumber(r.ratio, p, 2)} ×</strong> <span className="text-[12px] text-ink/70 max-sm:block">{r.above} of {r.n} above</span></span>
          </li>
        ))}
      </ul>
      <figcaption>
        <Legend items={[['Mean within the limit', <Mark key="g" color={GREEN} />], ['Mean above it', <Mark key="r" color={RED} />], [`Limit: ${metals.reference}`, <span key="l" className="h-3.5 border-l-2 border-dashed border-ink" aria-hidden="true" />]]} />
      </figcaption>
    </figure>
  )
}

const STEPS = ['collected', 'stored', 'sent_to_laboratory', 'received', 'in_analysis', 'completed']

/** Where the samples are on their way through the laboratory. */
export function SampleSteps({ counts }) {
  const max = Math.max(1, ...STEPS.map((key) => counts[key]))
  return (
    <ol className="grid flex-1 grid-cols-2 pb-4 sm:grid-cols-3 xl:grid-cols-6">
      {STEPS.map((key, i) => (
        <li key={key}>
          <Link to={`/dashboard/samples?status=${key}`} className="flex h-full flex-col px-4 pt-4 transition-colors hover:bg-mint">
            <span className="text-[13px] text-ink/75">{i + 1}. {STATUS[key][0]}</span>
            <span className="mt-1 font-display text-[28px] font-semibold leading-none tabular-nums text-ink"><CountUp value={counts[key]} /></span>
            <span className="mt-4 flex min-h-16 flex-1 items-end border-b border-ink/30 sm:min-h-36" aria-hidden="true"><span className="grow-y w-full rounded-t-[4px] bg-leaf-600" style={{ height: `${(counts[key] / max) * 100}%`, animationDelay: `${i * 90}ms` }} /></span>
          </Link>
        </li>
      ))}
    </ol>
  )
}

/** The newest projects, and how many of their results are approved. */
export function ProjectProgress({ rows, onlyApproved }) {
  return (
    <ul className="flex flex-1 flex-col divide-y divide-ink/8">
      {rows.map((r, i) => {
        const part = r.results ? Math.round((r.approved / r.results) * 100) : 0
        return (
          <li key={r.id} className="flex flex-1 flex-col">
            <Link to={`/dashboard/projects/${r.id}`} className="grid flex-1 content-center items-center gap-x-5 gap-y-2 px-4 py-3 text-[13.5px] text-ink transition-colors hover:bg-mint sm:grid-cols-[minmax(0,1fr)_7rem_12rem] sm:px-5">
              <span className="min-w-0"><strong className="block wrap-anywhere">{r.name}</strong>{r.samples !== null && <span className="text-[12.5px] text-ink/70">{r.samples} samples{r.results !== null && `, ${r.results} results`}</span>}</span>
              <span><StatusBadge map={STATUS} value={r.status} /></span>
              {r.results !== null && !onlyApproved && (
                <span className="text-[12.5px] text-ink/75">
                  <span className="flex justify-between"><span>Approved</span> <strong className="tabular-nums text-ink">{part} %</strong></span>
                  <span className="mt-1 block h-1.5 overflow-hidden rounded-full bg-ink/8" aria-hidden="true"><span className="grow-x block h-full rounded-full bg-leaf-600" style={{ width: `${part}%`, animationDelay: `${i * 90}ms` }} /></span>
                </span>
              )}
            </Link>
          </li>
        )
      })}
    </ul>
  )
}
