import { useState } from 'react'
import { Calculator, Ruler } from 'lucide-react'
import { api, apiError } from '../../lib/api.js'
import { fmtNumber } from '../../lib/research.js'
import { fmtKm2, fmtLength } from '../../lib/sampling.js'
import { BTN_GHOST, DataTable, Field, INPUT, TD, TH } from '../dashboard/ui.jsx'
import { Notice, Section } from '../access/ui.jsx'
import { Details } from '../research/fields.jsx'
import { useWorkspace } from '../research/context.js'
import { Warnings } from '../site/SiteLocation.jsx'

/** Rows [stratum, area, share of the area, points, density] with a total. */
export function StrataTable({ strata }) {
  const { p } = useWorkspace()
  const sum = (key) => strata.reduce((total, s) => total + (s[key] ?? 0), 0)
  const density = (s) => (s.points === null || !s.area_km2 ? '–' : `${fmtNumber(s.points / s.area_km2, p, 3)} per km²`)
  const known = strata.every((s) => s.points !== null)
  const total = { name: 'Total', area_km2: sum('area_km2'), share: sum('share'), points: known ? sum('points') : null }
  return (
    <div className="overflow-x-auto">
      <DataTable>
        <thead className="border-b border-ink/8"><tr>{['Stratum', 'Area', 'Share', 'Points', 'Density'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
        <tbody className="divide-y divide-ink/6">
          {[...strata, total].map((s, i) => (
            <tr key={i} className={s === total ? 'font-semibold' : ''}><td className={`${TD} wrap-anywhere`}>{s.name}</td><td className={TD}>{fmtKm2(s.area_km2, p)}</td><td className={TD}>{fmtNumber(100 * s.share, p, 3)}%</td><td className={TD}>{s.points ?? '–'}</td><td className={TD}>{density(s)}</td></tr>
          ))}
        </tbody>
      </DataTable>
    </div>
  )
}

/** The rows of the density of a plan: [label, value]. */
export function densityRows(d, p) {
  const n = (value, digits = 3) => fmtNumber(value, p, digits)
  return [
    ['Points', String(d.points)],
    ...(d.area ? [['Total area', fmtKm2(d.area.total_km2, p)], ['Excluded area', fmtKm2(d.area.excluded_km2, p)], ['Usable area', fmtKm2(d.area.usable_km2, p)]] : []),
    ...(d.line_km ? [['Length of the line', `${n(d.line_km, 4)} km`], ['Density', `${n(d.per_km)} points per km`]] : [['Density', d.per_km2 === null ? null : `${n(d.per_km2)} points per km²`], ['Area per point', d.km2_per_point === null ? null : fmtKm2(d.km2_per_point, p)]]),
    ['Nearest point, average', fmtLength(d.nearest?.average_m, p)], ['Nearest point, closest', fmtLength(d.nearest?.min_m, p)], ['Nearest point, farthest', fmtLength(d.nearest?.max_m, p)],
  ]
}

function Target({ plan, density }) {
  const { p } = useWorkspace()
  if (plan.target_density === null || density.per_km2 === null) return null
  const target = Number(plan.target_density)
  const difference = Math.round(100 * (density.per_km2 / target - 1))
  return (
    <p className="rounded-xl bg-mint/70 px-4 py-3 text-[13px] text-ink">
      Target: {fmtNumber(target, p)} points per km² ({plan.target_density_source}). The plan has {fmtNumber(density.per_km2, p, 3)}, {difference === 0 ? 'the same' : `${Math.abs(difference)}% ${difference < 0 ? 'less' : 'more'}`}.
    </p>
  )
}

/** Numbers of the plan as it is now. d: density of /map */
export default function DensityPanel({ plan, density: d }) {
  const { p } = useWorkspace()
  const large = d.gaps.filter((g) => g.large)
  return (
    <Section icon={Ruler} title="Density and spacing">
      <div className="space-y-4 px-4 pb-4 pt-2 sm:px-5">
        <Details rows={densityRows(d, p)} />
        <Target plan={plan} density={d} />
        <Warnings rows={d.warnings} />
        {large.length > 0 && (
          <div className="text-[13px] text-ink">
            <h3 className="font-semibold">Large gaps</h3>
            <ul className="mt-1 list-disc space-y-0.5 pl-5">{large.map((g, i) => <li key={i}>{g.latitude.toFixed(5)}, {g.longitude.toFixed(5)}: the nearest point is {fmtLength(g.distance_m, p)} away</li>)}</ul>
          </div>
        )}
        {d.projection && <p className="text-[12px] text-ink/65">Measured with: {d.projection.name}. A gap is large when its nearest point is farther away than the side of a square with the average area per point.</p>}
      </div>
      {d.strata.length > 0 && <div className="border-t border-ink/8"><StrataTable strata={d.strata} /></div>}
    </Section>
  )
}

/** Guidance for the number of samples, never a rule. onUse(points) */
export function SampleSizeHelper({ onUse }) {
  const { p } = useWorkspace()
  const [values, setValues] = useState({ deviation: '', margin: '', confidence: '95' })
  const [state, setState] = useState({})
  const set = (key) => (e) => { setValues({ ...values, [key]: e.target.value }); setState({}) }
  const ask = () => api.get('/sampling-plans/sample-size', { params: values }).then(({ data }) => setState({ result: data.data }), (err) => setState(apiError(err)))
  const { result, errors = {}, message } = state
  return (
    <details className="rounded-xl border border-ink/12 px-4 py-3">
      <summary className="flex cursor-pointer items-center gap-2 text-[13px] font-semibold text-ink"><Calculator className="h-4 w-4" aria-hidden="true" /> How many samples to estimate an average? (guidance)</summary>
      <div className="mt-3 space-y-3">
        <div className="grid gap-3 sm:grid-cols-3">
          <Field label="Expected standard deviation (s)" error={errors.deviation} hint="From a pilot study or a paper."><input type="number" min="0" step="any" value={values.deviation} onChange={set('deviation')} className={INPUT} /></Field>
          <Field label="Margin of error (E)" error={errors.margin} hint="In the same unit."><input type="number" min="0" step="any" value={values.margin} onChange={set('margin')} className={INPUT} /></Field>
          <Field label="Confidence level"><select value={values.confidence} onChange={set('confidence')} className={INPUT}>{[80, 90, 95, 98, 99].map((c) => <option key={c} value={c}>{c}%</option>)}</select></Field>
        </div>
        <button type="button" className={BTN_GHOST} disabled={!values.deviation || !values.margin} onClick={ask}>Calculate</button>
        {!Object.keys(errors).length && <Notice>{message}</Notice>}
        {result && (
          <div role="status" className="space-y-2 text-[13px] text-ink">
            <p><strong>{fmtNumber(result.points, p)} samples</strong>: {result.formula}, with z = {result.z}, s = {values.deviation}, E = {values.margin}.</p>
            <p>This is guidance, not a rule. It assumes:</p>
            <ul className="list-disc space-y-0.5 pl-5">{result.assumptions.map((text) => <li key={text}>{text}</li>)}</ul>
            {onUse && result.points <= 5000 && <button type="button" className={BTN_GHOST} onClick={() => onUse(result.points)}>Use {result.points} points</button>}
          </div>
        )}
      </div>
    </details>
  )
}
