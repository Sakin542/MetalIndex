import { useEffect, useMemo, useState } from 'react'
import { api, apiError } from '../../lib/api.js'
import { parseCoordinate } from '../../lib/coordinates.js'
import { fmtNumber } from '../../lib/research.js'
import { fmtKm2, fmtLength, PATTERNS, SHARES } from '../../lib/sampling.js'
import { Field } from '../dashboard/ui.jsx'
import { Notice } from '../access/ui.jsx'
import { Options } from '../organization/parts.jsx'
import { BoundaryMap } from '../project/StudyArea.jsx'
import SavedForm from '../project/SavedForm.jsx'
import { useWorkspace } from '../research/context.js'
import { Warnings } from '../site/SiteLocation.jsx'
import { SampleSizeHelper, StrataTable } from './Density.jsx'
import DrawField from './DrawField.jsx'
import { shapesOf } from './PlanMap.jsx'

const DEFAULTS = {
  grid: { by: 'spacing', pattern: 'square', rotation: 0, start: 'random' }, random: { min_distance: 0 }, stratified: { share: 'area', minimum: 1, placement: 'random', pattern: 'square', rotation: 0, min_distance: 0 }, line: { by: 'spacing', offset: 0 }, manual: {},
}
const number = (value) => (value === '' || value == null ? null : value)
const toSettings = (settings) => ({
  ...Object.fromEntries(Object.entries(settings).map(([key, value]) => [key, number(value)])),
  start_point: settings.start === 'fixed' && settings.start_point ? [parseCoordinate(settings.start_point[0], 'longitude'), parseCoordinate(settings.start_point[1], 'latitude')] : null,
})

/** What the API says about these settings before anything is saved: sizes, strata, and how many points a grid gives. */
function useCheck(plan, settings) {
  const [state, setState] = useState({ result: null, error: null })
  const ready = plan.area || plan.line
  const wanted = ready && JSON.stringify([toSettings(settings), plan.version])
  useEffect(() => {
    if (!wanted) return undefined
    const controller = new AbortController()
    const timer = setTimeout(() => {
      api.post(`/sampling-plans/${plan.id}/check`, { settings: JSON.parse(wanted)[0] }, { signal: controller.signal, timeout: 60000 })
        .then(({ data }) => setState({ result: data.data, error: null }), (err) => controller.signal.aborted || setState({ result: null, error: apiError(err).message }))
    }, 500)
    return () => { clearTimeout(timer); controller.abort() }
  }, [wanted, plan.id])
  return state
}

function CheckResult({ plan, result, error }) {
  const { p } = useWorkspace()
  const shapes = useMemo(() => (result ? shapesOf({ ...plan, line: null, overlap: result.overlap, uncovered: result.uncovered }) : []), [plan, result])
  if (error) return <Notice>{error}</Notice>
  if (!result) return null
  const { area, line_km: length, preview, strata, overlap_km2: overlap, uncovered_km2: uncovered, warnings } = result
  return (
    <div className="space-y-3" role="status">
      <p className="text-[13px] text-ink">
        {area && `Usable area: ${fmtKm2(area.usable_km2, p)}${area.excluded_km2 ? `, after leaving out ${fmtKm2(area.excluded_km2, p)}` : ''}. `}{length && `Length of the line: ${fmtNumber(length, p, 4)} km. `}
        {preview && <strong>These settings give {fmtNumber(preview.points, p)} {preview.points === 1 ? 'point' : 'points'}, {fmtLength(preview.spacing, p)} apart.</strong>}
      </p>
      {preview?.notes?.map((note) => <p key={note} className="text-[13px] text-ink/75">{note}</p>)}
      <Warnings rows={[...warnings, overlap > 0 && `Some strata overlap: ${fmtKm2(overlap, p)}. A place in two strata counts for the one that comes first.`, uncovered > 0 && `${fmtKm2(uncovered, p)} of the area has no stratum and gets no points.`].filter(Boolean)} />
      {plan.method === 'stratified' && strata.length > 0 && (
        <>
          <BoundaryMap shapes={shapes} label="Strata, overlaps and parts without a stratum" className="h-72 sm:h-96" />
          <div className="rounded-xl border border-ink/12"><StrataTable strata={strata} /></div>
        </>
      )}
    </div>
  )
}

/** The settings of the method. form: buttons, onSaved, … of SavedForm. */
export default function SettingsForm({ plan, ...form }) {
  const { method } = plan
  const initial = { settings: { ...DEFAULTS[method], ...plan.settings }, target_density: plan.target_density ?? '', target_density_source: plan.target_density_source ?? '', ...(method === 'line' ? { line: plan.line } : {}) }
  return (
    <SavedForm initial={initial} send={(values) => api.put(`/sampling-plans/${plan.id}`, { ...values, target_density: number(values.target_density), settings: toSettings(values.settings), version: plan.version })} {...form}>
      {(state) => <Fields plan={plan} form={state} />}
    </SavedForm>
  )
}

function Fields({ plan, form: { values, errors, bind, set } }) {
  const { method } = plan
  const { settings: s } = values
  const check = useCheck(plan, s)
  const change = (patch) => set('settings', { ...s, ...patch })
  const input = (key) => ({ ...bind('settings'), value: s[key] ?? '', onChange: (e) => change({ [key]: e.target.value }), 'aria-invalid': !!errors[`settings.${key}`] })
  const numeric = (key, label, hint, more = {}) => <Field key={key} label={label} hint={hint} required={more.required} error={errors[`settings.${key}`]}><input type="number" step="any" min="0" {...more} {...input(key)} /></Field>
  const choose = (key, label, list, hint) => <Field key={key} label={label} hint={hint} error={errors[`settings.${key}`]}><select {...input(key)}><Options list={list} /></select></Field>
  const by = ['grid', 'line'].includes(method)
  const grid = method === 'grid' || (method === 'stratified' && s.placement === 'grid')
  const chance = method === 'random' || (method === 'stratified' && s.placement === 'random')
  const around = useMemo(() => shapesOf({ ...plan, line: null }), [plan])
  const start = s.start_point ?? ['', '']
  return (
    <div className="space-y-5">
      {method === 'line' && <DrawField line legend="Line" value={values.line} onChange={(line) => set('line', line)} around={around} error={errors.line} />}
      {method === 'manual' ? <p className="text-[13.5px] text-ink">This method has no settings. You add the points in the step Review points.</p> : (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {by && choose('by', 'Set by', [['spacing', 'Distance between points'], ['count', 'Number of points']])}
          {by && s.by === 'spacing' && numeric('spacing', 'Spacing in metres', null, { required: true })}
          {(!by || s.by === 'count') && numeric('count', 'Number of points', plan.target_points ? `Empty: the target of the plan, ${plan.target_points}.` : 'At most 5,000.', { required: !plan.target_points, step: 1, min: 1 })}
          {method === 'line' && numeric('offset', 'Start after (metres)', 'Distance from the beginning of the line to the first point.')}
          {method === 'stratified' && choose('share', 'Share the points', SHARES, s.share === 'custom' ? 'Set the weight of each stratum in the table above.' : null)}
          {method === 'stratified' && numeric('minimum', 'Fewest points in each stratum', null, { step: 1 })}
          {method === 'stratified' && choose('placement', 'Inside each stratum', [['random', 'Random'], ['grid', 'Grid']])}
          {grid && choose('pattern', 'Pattern', PATTERNS, 'Triangular covers an area more evenly with the same number of points.')}
          {grid && numeric('rotation', 'Rotation in degrees', 'Turn the grid when fields or streets run in the same direction as its lines.', { max: 360 })}
          {method === 'grid' && choose('start', 'Start point', [['random', 'Random'], ['fixed', 'Fixed']], 'A random start avoids choosing places unknowingly.')}
          {chance && numeric('min_distance', 'Smallest distance between points (metres)', '0: no smallest distance.')}
          {chance && numeric('max_attempts', 'Largest number of attempts', 'Empty: 1,000,000. If the points do not fit by then, nothing is saved and you see how many fitted.', { step: 1, min: 1 })}
          {method !== 'line' && !(method === 'grid' && s.start === 'fixed') && numeric('seed', 'Seed', 'The same seed and settings give the same points. Empty: one is chosen and saved.', { step: 1 })}
        </div>
      )}
      {method === 'grid' && s.start === 'fixed' && (
        <div className="space-y-3">
          <div className="grid gap-4 sm:grid-cols-2">
            {[['Latitude of the start', 1], ['Longitude of the start', 0]].map(([label, i]) => (
              <Field key={label} label={label} required error={errors[`settings.start_point.${i}`] ?? (i ? errors['settings.start_point'] : undefined)}>
                <input {...bind('settings')} value={start[i]} onChange={(e) => change({ start_point: start.map((v, j) => (j === i ? e.target.value : v)) })} />
              </Field>
            ))}
          </div>
          <BoundaryMap
            className="h-72" shapes={around} label="Start point of the grid. Click to choose it." onPick={({ lat, lng }) => change({ start_point: [lng.toFixed(6), lat.toFixed(6)] })}
            picked={start[0] !== '' && start[1] !== '' ? { lat: Number(start[1]), lng: Number(start[0]) } : null}
          />
        </div>
      )}
      {method !== 'manual' && <CheckResult plan={plan} {...check} />}
      {method !== 'line' && (
        <div className="grid gap-4 border-t border-ink/8 pt-4 sm:grid-cols-[14rem_1fr]">
          <Field label="Target density (points per km²)" hint="Optional. The plan is compared with it." error={errors.target_density}><input type="number" min="0" step="any" {...bind('target_density')} /></Field>
          <Field label="Source of the target" required={!!values.target_density} error={errors.target_density_source} hint="A guideline, a law or a paper."><input maxLength={500} {...bind('target_density_source')} /></Field>
        </div>
      )}
      {!['manual', 'line'].includes(method) && <SampleSizeHelper onUse={(count) => change({ count, ...(by ? { by: 'count' } : {}) })} />}
    </div>
  )
}
