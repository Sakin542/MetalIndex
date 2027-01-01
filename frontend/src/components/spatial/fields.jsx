import { useEffect, useState } from 'react'
import { X } from 'lucide-react'
import { api, apiError } from '../../lib/api.js'
import { useMetalOptions } from '../../hooks/useMetals.js'
import { metalName, optionText } from '../../lib/metals.js'
import { fmtDay, fmtNumber, preferredUnit, showUnit } from '../../lib/research.js'
import { fmtLength } from '../../lib/sampling.js'
import { BELOW_LIMIT, KINDS, MONTHS, scaleOf, SITE_VALUES } from '../../lib/spatial.js'
import { Notice, Section } from '../access/ui.jsx'
import { BTN_GHOST, Field, INPUT } from '../dashboard/ui.jsx'
import { MetalGroups } from '../metals/select.jsx'
import { Options } from '../organization/parts.jsx'
import { useWorkspace } from '../research/context.js'
import DrawField from '../sampling/DrawField.jsx'

const GRID = 'grid gap-4 sm:grid-cols-2 xl:grid-cols-3'
const Check = ({ checked, onChange, children, disabled }) => <label className="flex cursor-pointer items-start gap-2 text-[13px] text-ink"><input type="checkbox" className="mt-0.5 h-4 w-4 shrink-0 accent-leaf-600" checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} /> <span>{children}</span></label>
const Choice = ({ label, value, onChange, list, first, error, hint, required }) => <Field label={label} error={error} hint={hint} required={required}><select value={value ?? ''} onChange={(e) => onChange(e.target.value || null)} className={INPUT} aria-invalid={!!error}>{first && <option value="">{first}</option>}<Options list={list} /></select></Field>
const Num = ({ label, value, onChange, error, hint, required, ...props }) => <Field label={label} error={error} hint={hint} required={required}><input type="number" step="any" value={value ?? ''} onChange={(e) => onChange(e.target.value === '' ? null : e.target.value)} className={INPUT} aria-invalid={!!error} {...props} /></Field>
/** "500, 1000" -> [500, 1000] */
const numbersOf = (text) => text.split(/[\s,;]+/).filter(Boolean)

/** A list of numbers in one input. */
function NumberList({ label, value, onChange, error, hint, required }) {
  const [text, setText] = useState((value ?? []).join(', '))
  return <Field label={label} error={error} hint={hint} required={required}><input value={text} onChange={(e) => { setText(e.target.value); onChange(numbersOf(e.target.value)) }} className={INPUT} aria-invalid={!!error} /></Field>
}

/** What the analysis is about. set(patch) changes the filters. */
export function DataFields({ filters: f, set, options, errors }) {
  const { p } = useWorkspace()
  const e = (key) => errors[`filters.${key}`]
  // The shared list of metals, with what this project has of each. An archived metal is offered only for its old results.
  const shared = useMetalOptions().data?.metals
  const found = Object.fromEntries(options.metals.map((m) => [m.id, `${m.approved} approved${m.pending ? `, ${m.pending} not approved` : ''}`]))
  const metals = shared?.filter((m) => m.state === 'active' || found[m.id] || m.id === f.metal_id)
  const none = options.may_preview ? 'no results' : 'no approved results'
  const indices = options.indices.map((x) => [`i${x.id}:${x.metal ?? ''}`, x.name])
  const subject = f.metal_id ? `m${f.metal_id}` : f.index_id ? `i${f.index_id}:${f.index_metal ?? ''}` : ''
  const choose = (value) => {
    const [, kind, id, metal] = /^([mi])(\d+):?(.*)$/.exec(value ?? '') ?? []
    set({ metal_id: kind === 'm' ? Number(id) : null, index_id: kind === 'i' ? Number(id) : null, index_metal: kind === 'i' ? metal || null : null, method_id: null, excluded: [], accepted: [] })
  }
  return (
    <div className="space-y-5">
      <div className={GRID}>
        <Choice label="Environment" required first="Choose" value={f.environment} onChange={(environment) => set({ environment, method_id: null, excluded: [], accepted: [] })} list={options.environments.map((x) => [x.value, x.label])} error={e('environment')} hint="Water, soil and sediment are never mixed." />
        <Field label="Metal or index" required error={e('metal_id') ?? e('index_id')}>
          <select value={subject} onChange={(ev) => choose(ev.target.value)} className={INPUT} aria-invalid={!!e('metal_id')}>
            <option value="">Choose</option>
            {metals
              ? <MetalGroups metals={metals} valueOf={(m) => `m${m.id}`} textOf={(m) => `${optionText(m)}, ${found[m.id] ?? none}`} closed={(m) => !found[m.id]} />
              : options.metals.length > 0 && <optgroup label="Metals"><Options list={options.metals.map((m) => [`m${m.id}`, `${metalName(m)}, ${found[m.id]}`])} /></optgroup>}
            {indices.length > 0 && <optgroup label="Pollution indices"><Options list={indices} /></optgroup>}
          </select>
        </Field>
        <Choice label="Results" value={f.status} onChange={(status) => set({ status: status ?? 'approved' })} list={[['approved', 'Approved only'], ...(options.may_preview ? [['preliminary', 'Also not yet approved (preliminary)']] : [])]} error={e('status')} hint={f.status === 'preliminary' ? 'The map and all exports are marked as preliminary. Viewers cannot see them.' : undefined} />
        <Field label="From" error={e('from')} hint={options.dates ? `Samples from ${fmtDay(options.dates[0], p)} to ${fmtDay(options.dates[1], p)}.` : undefined}><input type="date" value={f.from ?? ''} onChange={(ev) => set({ from: ev.target.value || null })} className={INPUT} /></Field>
        <Field label="To" error={e('to')} hint="Empty: also samples that come later."><input type="date" value={f.to ?? ''} onChange={(ev) => set({ to: ev.target.value || null })} className={INPUT} /></Field>
        <Choice label="Sampling plan" first="All sites" value={f.plan_id} onChange={(id) => set({ plan_id: id && Number(id) })} list={options.plans.map((x) => [x.id, `${x.name}, version ${x.version_number}`])} error={e('plan_id')} hint={f.plan_id ? 'Uses the sites made from the points of this plan.' : undefined} />
        <Num label="Depth from, m" min="0" value={f.depth_from} onChange={(v) => set({ depth_from: v })} error={e('depth_from')} />
        <Num label="Depth to, m" min="0" value={f.depth_to} onChange={(v) => set({ depth_to: v })} error={e('depth_to')} />
        <Choice label="Analytical method" first="All methods" value={f.method_id} onChange={(id) => set({ method_id: id && Number(id) })} list={options.methods.map((x) => [x.id, x.name])} error={e('method_id')} />
      </div>
      <fieldset>
        <legend className="mb-1.5 text-[12.5px] font-semibold text-ink">Season</legend>
        <div className="mb-2.5 flex flex-wrap gap-2">
          {Object.entries(options.seasons).map(([name, months]) => <button key={name} type="button" className={BTN_GHOST} onClick={() => set({ months: [...months].sort((a, b) => a - b) })}>{name}</button>)}
          <button type="button" className={BTN_GHOST} onClick={() => set({ months: [] })}>All months</button>
        </div>
        <div className="grid grid-cols-3 gap-2 sm:grid-cols-6 xl:grid-cols-12">{MONTHS.map((name, i) => <Check key={name} checked={f.months.includes(i + 1)} onChange={(on) => set({ months: on ? [...f.months, i + 1].sort((a, b) => a - b) : f.months.filter((m) => m !== i + 1) })}>{name.slice(0, 3)}</Check>)}</div>
        <p className="mt-1.5 text-[11.5px] text-ink/65">None chosen: the whole year.</p>
      </fieldset>
      <div className={GRID}>
        <Choice label="Several samples at one site" value={f.site_value} onChange={(v) => set({ site_value: v })} list={SITE_VALUES} hint="Repeated laboratory measurements of one sample are averaged first." />
        <Choice label="Results below the detection limit count as" value={f.below_limit} onChange={(v) => set({ below_limit: v })} list={BELOW_LIMIT} hint="They stay marked on the map and are never counted as zero." />
      </div>
    </div>
  )
}

/** Which analysis. In an environment like a river nothing is estimated between the sites. */
export function KindFields({ kind, onChange, surface, fixed }) {
  return (
    <fieldset disabled={fixed}>
      <legend className="sr-only">Method</legend>
      {fixed && <p className="mb-3 text-[13px] text-ink">The method of a saved analysis stays. Make a new analysis for another one.</p>}
      <div className="grid gap-3 md:grid-cols-2">
        {Object.entries(KINDS).map(([key, [label, what, when, not]]) => {
          const closed = !surface && ['interpolation', 'contours'].includes(key)
          return (
            <label key={key} className={`flex gap-3 rounded-xl border p-4 has-focus-visible:ring-4 has-focus-visible:ring-leaf-500/30 ${kind === key ? 'border-leaf-600 bg-mint' : 'border-ink/12 bg-white'} ${closed || fixed ? 'opacity-65' : 'cursor-pointer hover:bg-mint/50'}`}>
              <input type="radio" name="kind" className="mt-1 h-4 w-4 shrink-0 accent-leaf-600" checked={kind === key} disabled={closed} onChange={() => onChange(key)} />
              <span className="space-y-1 text-[13px] text-ink"><strong className="block text-[14px]">{label}</strong><span className="block">{what}</span><span className="block text-ink/75">{closed ? 'Not for rivers, canals and sediment: the estimate would spread over land.' : `${when} ${not}`}</span></span>
            </label>
          )
        })}
      </div>
    </fieldset>
  )
}

function LimitFields({ value, onChange, options, filters, needed, errors }) {
  const { p } = useWorkspace()
  const e = (key) => errors[`settings.limit${key}`]
  const index = options.indices.find((x) => x.id === filters.index_id)
  const unit = filters.index_id ? '' : showUnit(['soil', 'sediment'].includes(filters.environment) ? 'mg/kg' : 'mg/L')
  const from = value?.from ?? ''
  const start = { standard: { from: 'standard', ids: [] }, index: { from: 'index' }, custom: { from: 'custom', values: [], reason: '', source: '' } }
  const list = [...(filters.metal_id ? [['standard', 'A standard in the library']] : []), ...(index?.has_classes ? [['index', 'The published classes of the index']] : []), ['custom', 'My own, with a reason']]
  const toggle = (id, on) => onChange({ ...value, ids: on ? [...value.ids, id] : value.ids.filter((x) => x !== id) })
  return (
    <fieldset className="space-y-3 rounded-xl border border-ink/12 p-4">
      <legend className="px-1 text-[12.5px] font-semibold text-ink">Limits</legend>
      <Choice label="Compare with" first={needed ? 'Choose' : 'No limit'} required={needed} value={from} onChange={(key) => onChange(key && start[key])} list={list} error={e('')} />
      {from === 'standard' && (options.limits.length === 0
        ? <p className="text-[13px] text-ink">No standard in the library has a limit for this metal in this environment. Limits for something else are not offered.</p>
        : (
          <ul className="space-y-2">
            {options.limits.map((x) => { const [factor, shown] = preferredUnit(x.unit, p); return <li key={x.id}><Check checked={value.ids.includes(x.id)} onChange={(on) => toggle(x.id, on)}><strong>{fmtNumber(x.value * factor, p, 4)} {shown}</strong>, {x.standard}{x.version && `, ${x.version}`}, {x.environment}. Published as {x.published}.{x.notes && ` ${x.notes}`}</Check></li> })}
          </ul>
        ))}
      {e('.ids') && <p role="alert" className="text-[12.5px] text-red-600">Choose at least one limit.</p>}
      {from === 'custom' && (
        <div className={GRID}>
          <NumberList label={`Limits${unit && `, ${unit}`}`} required value={value.values} onChange={(values) => onChange({ ...value, values })} error={e('.values') ?? e('.values.0')} hint="One or more, with commas between them." />
          <Field label="Reason" required error={e('.reason')}><input maxLength={500} value={value.reason} onChange={(ev) => onChange({ ...value, reason: ev.target.value })} className={INPUT} /></Field>
          <Field label="Source" required error={e('.source')} hint="Where the numbers come from."><input maxLength={500} value={value.source} onChange={(ev) => onChange({ ...value, source: ev.target.value })} className={INPUT} /></Field>
        </div>
      )}
    </fieldset>
  )
}

const Suggestion = ({ text, onUse }) => <p className="text-[13px] text-ink">{text} <button type="button" className="font-semibold text-[#0b7a86] underline" onClick={onUse}>Use it</button></p>

function Neighbours({ value: w, onChange, suggested, errors, needed }) {
  const { p } = useWorkspace()
  const e = (key) => errors[`settings.weights.${key}`]
  return (
    <div className="space-y-3">
      <div className={GRID}>
        <Choice label="Neighbours are" value={w.type} onChange={(type) => onChange({ ...w, type })} list={[['distance', 'All sites within a distance'], ['neighbours', 'The nearest sites']]} />
        {w.type === 'distance' ? <Num label="Distance, m" min="1" required={needed} value={w.distance} onChange={(distance) => onChange({ ...w, distance })} error={e('distance')} hint={needed ? undefined : 'Empty: the shortest one with which every site has a neighbour.'} /> : <Num label="Number of neighbours" min="1" max="50" step="1" value={w.neighbours} onChange={(neighbours) => onChange({ ...w, neighbours })} error={e('neighbours')} />}
      </div>
      {w.type === 'distance' && suggested && <Suggestion text={`Suggested: ${fmtLength(suggested.distance, p)}, the shortest distance with which every site has at least one neighbour. The nearest other site is usually ${fmtLength(suggested.nearest_median, p)} away.`} onUse={() => onChange({ ...w, distance: suggested.distance })} />}
    </div>
  )
}

function SurfaceFields({ s, set, suggested, errors }) {
  const { p } = useWorkspace()
  const e = (key) => errors[`settings.${key}`]
  const idw = (patch) => set({ idw: { ...s.idw, ...patch } })
  const kriging = (patch) => set({ kriging: { ...s.kriging, ...patch } })
  return (
    <>
      <div className={GRID}>
        <Choice label="Estimate with" value={s.method} onChange={(method) => set({ method })} list={[['idw', 'Inverse distance weighting (IDW)'], ['kriging', 'Ordinary kriging']]} hint={s.method === 'idw' ? 'Near sites count more. Simple, but without an uncertainty.' : 'Uses how similar values are at each distance. Gives a standard error. Needs more sites.'} />
        {s.method === 'idw' ? (
          <>
            <Num label="Power" min="0.5" max="6" value={s.idw.power} onChange={(power) => idw({ power })} error={e('idw.power')} hint="Higher: near sites count even more." />
            <Num label="Sites used for a cell" min="1" max="100" step="1" value={s.idw.neighbours} onChange={(neighbours) => idw({ neighbours })} error={e('idw.neighbours')} />
            <Num label="Search radius, m" min="1" value={s.idw.radius} onChange={(radius) => idw({ radius })} error={e('idw.radius')} hint="Empty: no radius." />
          </>
        ) : (
          <>
            <Choice label="Variogram model" value={s.kriging.model} onChange={(model) => kriging({ model })} list={[['spherical', 'Spherical'], ['exponential', 'Exponential'], ['gaussian', 'Gaussian']]} />
            <Num label="Sites used for a cell" min="4" max="40" step="1" value={s.kriging.neighbours} onChange={(neighbours) => kriging({ neighbours })} error={e('kriging.neighbours')} />
            <Num label="Distance classes of the variogram" min="4" max="30" step="1" value={s.kriging.lags} onChange={(lags) => kriging({ lags })} error={e('kriging.lags')} />
            <Choice label="Nugget, sill and range" value={s.kriging.auto ? 'auto' : 'own'} onChange={(v) => kriging({ auto: v === 'auto' })} list={[['auto', 'Fitted to the data'], ['own', 'Set by hand']]} hint="The result shows the variogram, so you can change them after the first run." />
            {!s.kriging.auto && <><Num label="Nugget" min="0" required value={s.kriging.nugget} onChange={(nugget) => kriging({ nugget })} error={e('kriging.nugget')} /><Num label="Sill" required value={s.kriging.sill} onChange={(sill) => kriging({ sill })} error={e('kriging.sill')} hint="With the nugget included." /><Num label="Range, m" min="1" required value={s.kriging.range} onChange={(range) => kriging({ range })} error={e('kriging.range')} /></>}
          </>
        )}
        <Num label="Cell size, m" min="0.1" value={s.cell} onChange={(cell) => set({ cell })} error={e('cell')} hint={suggested?.cell ? `Empty: chosen by itself, about ${fmtLength(suggested.cell, p)} here.` : 'Empty: chosen by itself.'} />
        <Num label="Farthest distance from a sample, m" min="1" value={s.max_distance} onChange={(max) => set({ max_distance: max })} error={e('max_distance')} hint={suggested?.max_distance ? `Empty: ${fmtLength(suggested.max_distance, p)} here. Cells farther away stay empty.` : 'Cells farther away stay empty.'} />
      </div>
      <Check checked={s.log} onChange={(log) => set({ log })}>Estimate with the logarithm of the values. Helps when a few values are much higher than the rest; all values must be above 0.</Check>
      <Check checked={s.extrapolate} onChange={(extrapolate) => set({ extrapolate })}>Also estimate outside of the area between the samples. These values are very uncertain.</Check>
    </>
  )
}

/** Settings of one kind. set(patch) changes them. */
export function SettingsFields({ kind, settings: s, set, options, filters, suggested, errors, names }) {
  const e = (key) => errors[`settings.${key}`]
  const layers = options.layers.map((x) => [x.key, x.label])
  const surface = ['interpolation', 'contours', 'zones'].includes(kind) && s.surface !== false
  const allowed = options.environments.find((x) => x.value === filters.environment)?.surface
  const limits = kind === 'zones' || s.classes === 'limits' || s.contours?.levels === 'limits'
  return (
    <div className="space-y-5">
      {e('') && <Notice>{e('')}</Notice>}
      {errors.settings && <Notice>{errors.settings}</Notice>}
      {kind === 'distribution' && (
        <>
          <div className={GRID}>
            <Choice label="Classes" value={s.classes} onChange={(classes) => set({ classes })} list={[['quantile', 'Quantiles: about the same number of sites in each'], ['equal', 'Equal intervals'], ['natural', 'Natural breaks'], ['limits', 'At the limits below']]} />
            {s.classes !== 'limits' && <Num label="Number of classes" min="2" max="9" step="1" value={s.class_count} onChange={(v) => set({ class_count: v })} error={e('class_count')} />}
          </div>
          <h3 className="text-[13px] font-semibold text-ink">Test for clustering (Moran's I)</h3>
          <Neighbours value={s.weights} onChange={(weights) => set({ weights })} suggested={suggested} errors={errors} />
        </>
      )}
      {kind === 'heatmap' && (
        <div className={GRID}>
          <Choice label="Count" value={s.weight} onChange={(weight) => set({ weight })} list={[['none', 'Sites: where samples were taken'], ['value', 'Values: where high values add up']]} hint={s.weight === 'value' ? 'Only to explore. Many samples close together look like high pollution.' : 'Shows sample density, not pollution.'} />
          <Num label="Radius, m" min="10" value={s.radius} onChange={(radius) => set({ radius })} error={e('radius')} hint="How far a site counts on the ground. It does not change with the zoom." />
          <Num label="Cell size, m" min="0.1" value={s.cell} onChange={(cell) => set({ cell })} error={e('cell')} hint="Empty: chosen by itself." />
        </div>
      )}
      {kind === 'hotspots' && (
        <>
          <Choice label="Statistic" value={s.statistic} onChange={(statistic) => set({ statistic })} list={[['gi', 'Getis-Ord Gi*: groups of high or low values'], ['local_moran', "Local Moran's I: also single sites that differ from their neighbours"]]} />
          <Neighbours value={s.weights} onChange={(weights) => set({ weights })} suggested={suggested} errors={errors} needed />
          <div className={GRID}>
            <Choice label="Random rearrangements" value={s.permutations} onChange={(v) => set({ permutations: Number(v) })} list={[99, 199, 499, 999, 4999, 9999].map((n) => [n, n.toLocaleString('en-US')])} />
            <Choice label="Significance level" value={s.significance} onChange={(v) => set({ significance: Number(v) })} list={[0.1, 0.05, 0.01, 0.001].map((n) => [n, String(n)])} />
          </div>
          <Check checked={s.fdr} onChange={(fdr) => set({ fdr })}>Correct for many tests (false discovery rate). Recommended: without it, some sites look significant by chance.</Check>
        </>
      )}
      {kind === 'buffers' && (
        <>
          <div className={GRID}>
            <Choice label="Around" value={s.around} onChange={(around) => set({ around })} list={[...layers, ['sites', 'Chosen sampling sites'], ['drawn', 'A drawn area']]} error={e('around')} />
            <NumberList label="Rings, m" value={s.rings} onChange={(rings) => set({ rings })} error={e('rings') ?? e('rings.0')} hint="Up to 6 distances, for example 500, 1000, 2000." />
            <Choice label="Overlapping buffers" value={s.merged ? 'merged' : 'separate'} onChange={(v) => set({ merged: v === 'merged' })} list={[['merged', 'Merged: each site counts once'], ['separate', 'Also each one alone']]} />
          </div>
          {s.around === 'sites' && (
            <fieldset>
              <legend className="mb-1.5 text-[12.5px] font-semibold text-ink">Sites in the middle</legend>
              <div className="grid max-h-60 gap-2 overflow-y-auto rounded-lg border border-ink/12 p-3 sm:grid-cols-2 xl:grid-cols-3">{Object.entries(names).map(([id, name]) => <Check key={id} checked={s.site_ids.includes(Number(id))} onChange={(on) => set({ site_ids: on ? [...s.site_ids, Number(id)] : s.site_ids.filter((x) => x !== Number(id)) })}>{name}</Check>)}</div>
              {e('site_ids') && <p role="alert" className="mt-1 text-[12.5px] text-red-600">Choose at least one site.</p>}
            </fieldset>
          )}
          {s.around === 'drawn' && <DrawField legend="Area" value={s.shape} onChange={(shape) => set({ shape })} error={e('shape') && 'Draw the area first.'} />}
          <Check checked={s.land_use} onChange={(v) => set({ land_use: v })}>Also show the land use of each ring</Check>
        </>
      )}
      {kind === 'distance' && (
        <>
          <fieldset>
            <legend className="mb-1.5 text-[12.5px] font-semibold text-ink">Distance to</legend>
            <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">{options.layers.map((x) => <Check key={x.key} checked={s.targets.includes(x.key)} onChange={(on) => set({ targets: on ? [...s.targets, x.key] : s.targets.filter((t) => t !== x.key) })}>{x.label}<span className="block text-[12px] text-ink/65">{[x.source.source, x.source.data_date].filter(Boolean).join(', ')}</span></Check>)}</div>
            {options.layers.length === 0 && <p className="text-[13px] text-ink">There are no map layers yet.</p>}
            {e('targets') && <p role="alert" className="mt-1 text-[12.5px] text-red-600">{e('targets')}</p>}
          </fieldset>
          <div className={GRID}><Num label="Search up to, m" min="100" max="50000" value={s.search} onChange={(search) => set({ search })} error={e('search')} /></div>
        </>
      )}
      {kind === 'zones' && <Choice label="Zones from" value={s.surface ? 'surface' : 'sites'} onChange={(v) => set({ surface: v === 'surface' })} list={[...(allowed ? [['surface', 'An estimated surface between the sites']] : []), ['sites', 'The measured sites only']]} hint={allowed ? undefined : 'In this environment nothing is estimated between the sites.'} />}
      {surface && <SurfaceFields s={s} set={set} suggested={suggested} errors={errors} />}
      {kind === 'contours' && (
        <div className={GRID}>
          <Choice label="Lines at" value={s.contours.levels} onChange={(levels) => set({ contours: { ...s.contours, levels } })} list={[['auto', 'Round values, chosen by themselves'], ['fixed', 'A fixed interval'], ['limits', 'The limits below']]} />
          {s.contours.levels === 'fixed' && <Num label="Interval" required value={s.contours.interval} onChange={(interval) => set({ contours: { ...s.contours, interval } })} error={e('contours.interval')} hint={filters.index_id ? undefined : `In ${showUnit(['soil', 'sediment'].includes(filters.environment) ? 'mg/kg' : 'mg/L')}.`} />}
          <Num label="Smoothing, cells" min="0" max="5" value={s.contours.smoothing} onChange={(smoothing) => set({ contours: { ...s.contours, smoothing } })} error={e('contours.smoothing')} hint="0: none. It is saved with the result." />
          <Choice label="Between the lines" value={s.contours.filled ? 'filled' : 'lines'} onChange={(v) => set({ contours: { ...s.contours, filled: v === 'filled' } })} list={[['lines', 'Show the surface'], ['filled', 'Fill each class with one colour']]} />
        </div>
      )}
      {'limit' in s && <LimitFields value={s.limit} onChange={(limit) => set({ limit })} options={options} filters={filters} needed={limits} errors={errors} />}
    </div>
  )
}

/** Asks the API what the choice contains, half a second after the last change. */
export function useCheck(projectId, kind, filters, wanted) {
  const [state, setState] = useState({ result: null, error: null, busy: false })
  const body = wanted && projectId && filters.environment && (filters.metal_id || filters.index_id) ? JSON.stringify({ kind: kind ?? 'distribution', filters }) : null
  useEffect(() => {
    if (!body) return undefined
    const controller = new AbortController()
    setState((s) => ({ ...s, busy: true }))
    const timer = setTimeout(() => {
      api.post(`/projects/${projectId}/spatial-analyses/check`, JSON.parse(body), { signal: controller.signal, timeout: 60000 })
        .then(({ data }) => setState({ result: data.data, error: null, busy: false }), (err) => controller.signal.aborted || setState({ result: null, error: apiError(err).message, busy: false }))
    }, 500)
    return () => { clearTimeout(timer); controller.abort() }
  }, [body, projectId])
  return state
}

function ExcludeForm({ site, onDone, onClose }) {
  const [reason, setReason] = useState('')
  return (
    <div className="flex flex-wrap items-end gap-2">
      <Field label={`Why is ${site.name} left out?`} className="min-w-60 flex-1"><input autoFocus maxLength={500} value={reason} onChange={(e) => setReason(e.target.value)} className={INPUT} /></Field>
      <button type="button" className={BTN_GHOST} disabled={reason.trim().length < 3} onClick={() => onDone(reason.trim())}>Leave out</button>
      <button type="button" className={BTN_GHOST} onClick={onClose}>Cancel</button>
    </div>
  )
}

/** What will be used, before anything is calculated. */
export function CheckPanel({ check, filters, set, names }) {
  const { p } = useWorkspace()
  const [leaving, setLeaving] = useState(null)
  const { result, error, busy } = check
  if (error) return <Notice>{error}</Notice>
  if (!result) return <p role="status" className="text-[13px] text-ink">{busy ? 'Checking the data…' : 'Choose the environment and the metal first.'}</p>
  const { counts: c, mixes, notes, outliers } = result
  const scale = scaleOf(result, p)
  const agree = (code, on) => set({ accepted: on ? [...filters.accepted, code] : filters.accepted.filter((x) => x !== code) })
  const facts = [['Sites', c.sites], ['Samples', c.samples], ['Results', c.results], ['Below the detection limit', c.below_limit], ['Sites left out', c.excluded_sites], ['Unit not usable', c.other_unit]]
  return (
    <div className={`space-y-5 ${busy ? 'opacity-60' : ''}`} aria-busy={busy}>
      <dl className="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-ink/12 bg-ink/12 sm:grid-cols-3 xl:grid-cols-6">
        {facts.map(([label, value]) => <div key={label} className="bg-white px-4 py-3"><dt className="text-[12px] text-ink/70">{label}</dt><dd className="font-display text-[22px] font-semibold tabular-nums text-ink">{fmtNumber(value, p)}</dd></div>)}
      </dl>
      {!result.enough && <Notice>{c.sites === 0 ? 'No result fits this choice.' : `This method needs at least ${result.needs} sites, and there are ${c.sites}.`} Go back to the data and choose more.</Notice>}
      {result.few && result.enough && <p className="rounded-lg border border-ink/12 bg-[#fdf6d8] px-3.5 py-2.5 text-[13px] text-ink">There are fewer than 30 sites. The result is uncertain.</p>}
      {notes.length > 0 && <ul className="list-disc space-y-1 rounded-xl bg-mint/70 py-3 pl-8 pr-4 text-[13px] text-ink">{notes.map((text) => <li key={text}>{text}</li>)}</ul>}
      {mixes.length > 0 && (
        <fieldset className="space-y-3 rounded-xl border border-ink/12 bg-[#fdf6d8] p-4">
          <legend className="sr-only">Results that differ</legend>
          <p className="text-[13.5px] font-semibold text-ink">These results differ. Decide whether they can be used together.</p>
          {mixes.map((m) => <Check key={m.code} checked={filters.accepted.includes(m.code)} onChange={(on) => agree(m.code, on)}>{m.message} <strong>Use them together.</strong></Check>)}
        </fieldset>
      )}
      {(outliers.length > 0 || filters.excluded.length > 0) && (
        <Section title="Unusual values">
          <div className="space-y-3 p-4">
            <p className="text-[13px] text-ink">Unusual values stay in the analysis. Leave one out only when you know that it is wrong.</p>
            {leaving && <ExcludeForm key={leaving.site_id} site={leaving} onClose={() => setLeaving(null)} onDone={(reason) => { set({ excluded: [...filters.excluded, { site_id: leaving.site_id, reason }] }); setLeaving(null) }} />}
            <ul className="divide-y divide-ink/8 text-[13px] text-ink">
              {outliers.map((o) => <li key={o.site_id} className="flex flex-wrap items-center gap-3 py-2"><span className="mr-auto">{o.name}: {scale.text(o.value)}</span><button type="button" className={BTN_GHOST} onClick={() => setLeaving(o)}>Leave out…</button></li>)}
              {filters.excluded.map((x) => <li key={x.site_id} className="flex flex-wrap items-center gap-3 py-2"><span className="mr-auto"><s>{names[x.site_id] ?? `Site ${x.site_id}`}</s> Left out: {x.reason}</span><button type="button" className={BTN_GHOST} onClick={() => set({ excluded: filters.excluded.filter((y) => y.site_id !== x.site_id) })}><X className="h-4 w-4" aria-hidden="true" /> Use again</button></li>)}
            </ul>
          </div>
        </Section>
      )}
    </div>
  )
}
