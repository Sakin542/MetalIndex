import { useEffect, useMemo, useRef, useState } from 'react'
import { useNavigate, useOutletContext, useParams, useSearchParams } from 'react-router-dom'
import { ChevronLeft, Save, Trash2 } from 'lucide-react'
import { sampleTitle, sitePath, store, useSync, visitPath } from '../../lib/field/app.js'
import { blankField, fieldBody } from '../../lib/field/form.js'
import { checkSample, freePoint } from '../../lib/field/rules.js'
import { at, planOf, useVisit } from '../../lib/field/screens.js'
import { labelOf } from '../../lib/research.js'
import { isBlank, newKey, spanOf } from '../../lib/samples.js'
import { filledReadings, needsReason } from '../../lib/sampleForm.js'
import { BTN_GHOST, Field, INPUT } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Notice } from '../../components/access/ui.jsx'
import { Collector, ContainerList, DepthFields, DetailFields, Grab, ReadingFields, SiteTypeFields, TakenAt, Team } from '../../components/samples/fields.jsx'
import Labels from '../../components/field/Labels.jsx'
import Notes from '../../components/field/Notes.jsx'
import Photos from '../../components/field/Photos.jsx'
import Position from '../../components/field/Position.jsx'
import { Block, Level, MAIN, Missing, RecordState, Row, Rows, Saved, Screen, SIDE } from '../../components/field/ui.jsx'

const NAMES = { what: 'What it is', details: 'Details', time: 'Time', people: 'Who and how', position: 'Position', depth: 'Depth', containers: 'Containers', labels: 'Labels and custody', readings: 'Field readings', photos: 'Photos', notes: 'Notes', check: 'Check and save' }
const HOLDS = {
  what: /^(sampling_site_id|sample_type|field_code|qc_kind|original_sample_id|unplanned_reason)$/, details: /^(details|is_filtered|filter)/, time: /^(collection_(date|time)|collected_timezone|time_unknown)/, people: /^(collected_by|collection_(method|kind)|weather|team|composite)/,
  position: /^(latitude|longitude|gps_)/, depth: /^depth_/, containers: /^containers/, readings: /^readings/, photos: /^photos$/, notes: /^notes$/,
}
export const stepOf = (field) => Object.keys(HOLDS).find((step) => HOLDS[step].test(field ?? '')) ?? 'check'

/** Errors of the server name the container as the phone does, and the reading by its place in what was sent. */
function fromServer(errors, form) {
  return Object.fromEntries(Object.entries(errors ?? {}).map(([path, message]) => {
    const [list, which, field] = path.split('.')
    if (list === 'containers' && which) return [`containers.${form.containers.findIndex((c) => c.ref === which)}.${field ?? 'type'}`, message]
    return list === 'readings' && which ? [`readings.${filledReadings(form.readings)[which] ?? which}`, message] : [path, message]
  }))
}

function Reasons({ rows, form }) {
  const { values, set } = form
  return rows.map((r) => (
    <div key={r.rule} className="space-y-2 rounded-xl border border-ink/20 bg-white p-4 text-ink">
      <p><Level value={r.level} /></p><p>{r.message}</p>
      {r.level === 'warning' && !r.rule.startsWith('wrong_container') && <Field label="Why you continue" required><input name={`reason.${r.rule}`} maxLength={500} className={INPUT} value={values.field_reasons[r.rule] ?? ''} onChange={(e) => set('field_reasons', { ...store.sampleForm(form.visitId, form.ref)?.field_reasons, [r.rule]: e.target.value })} /></Field>}
    </div>
  ))
}

/** Opens at one field: from the review, or from the list of problems. */
function useFocus(field, ready) {
  useEffect(() => {
    if (!field || !ready) return
    const css = CSS.escape(field)
    const found = document.querySelector(`[name="${css}"], [data-field="${css}"], [name^="${css}"]`)
    const input = found?.matches('input, select, textarea') ? found : found?.querySelector('input, select, textarea, button')
    input?.scrollIntoView?.({ block: 'center' })
    input?.focus({ preventScroll: true })
  }, [field, ready])
}

export default function Sample() {
  const { ref } = useParams()
  const { visitId, view, locked, closed, writable } = useVisit()
  const { person } = useOutletContext()
  const { sending } = useSync()
  const [params, setParams] = useSearchParams()
  const navigate = useNavigate()
  const [left, setLeft] = useState([])
  const [remove, setRemove] = useState(false)
  const [change, setChange] = useState(null)
  const blank = useRef(null)
  const step = params.get('step') ?? 'what'
  const field = params.get('field')
  useFocus(field, !!view)

  const options = useMemo(() => {
    if (!view) return null
    const limits = view.settings.reading_limits ?? {}
    return {
      ...view.options, visits: undefined, sites: view.sites.map((s) => ({ ...s, id: s.ref })),
      originals: view.samples.filter((s) => s.qc_kind === 'normal' && s.sample_type && !['planned', 'cancelled'].includes(s.status)).map((s) => ({ id: s.ref, sample_code: sampleTitle(s), field_code: s.field_code, sample_type: s.sample_type })),
      readings: view.options.readings.map((r) => ({ ...r, units: Object.fromEntries(Object.entries(r.units).map(([unit, u]) => [unit, { ...u, likely: limits[r.value]?.[unit] ?? u.likely }])) })),
    }
  }, [view])
  if (!view) return <Missing />

  const row = view.samples.find((s) => s.ref === ref)
  const record = store.sampleRecord(visitId, ref)
  const refused = store.record(ref)?.state === 'refused' ? store.record(ref) : null
  if (!row && ref[0] === '#') return <Missing>This sample is not in the visit any more.</Missing>
  blank.current ??= { ...blankField(view.settings.timezone, person.id), sampling_site_id: params.get('site') ?? '' }
  const read = () => store.sampleForm(visitId, ref) ?? blank.current
  const values = read()
  const type = view.options.types.find((t) => t.value === values.sample_type)
  const server = record?.version !== null && record?.version !== undefined ? record : row?.version ? row : null // it is on the server
  const wasPlanned = store.pack(visitId).data.samples.find((s) => s.ref === ref)?.status === 'planned'
  const site = view.sites.find((s) => s.ref === values.sampling_site_id)

  const set = (key, value) => {
    const old = read()
    if (key === 'containers') {
      const gone = old.containers.map((c) => c.ref).filter((r) => !value.some((c) => c.ref === r))
      const lost = store.records(visitId).filter((r) => ['code', 'custody'].includes(r.kind) && gone.includes(r.values.container) && r.state !== 'saved' && !r.sent)
      if (lost.length) store.drop(lost).catch(() => {})
    }
    store.saveSample(visitId, ref, { ...old, [key]: value }, { draft: true }).catch(() => {})
  }
  const rows = checkSample(fieldBody(values, type), view, { ref, partial: true })
  // A normal sample at a place where the plan has no free sample
  const unplanned = !row?.version && values.qc_kind === 'normal' && !!site && !(row?.point_id) && !freePoint(view, site.ref, ref)
  const base = record?.base ?? null
  const why = !!server && !wasPlanned && needsReason(values, base ? { ...base, status: 'collected' } : null)
  const all = {
    ...fromServer(record?.problem?.errors, values), ...Object.fromEntries(rows.filter((r) => r.level === 'error').map((r) => [r.field, r.message])),
    ...(unplanned && !values.unplanned_reason.trim() ? { unplanned_reason: 'Say why this sample is not in the plan.' } : {}), ...(why && !values.reason.trim() ? { reason: 'Say why the sample is corrected.' } : {}),
  }
  const steps = ['what', ...(type && (type.fields.length || type.water) ? ['details'] : []), 'time', 'people', 'position', ...(isBlank(values.qc_kind) ? [] : ['depth']), 'containers', 'labels', ...(type?.water ? ['readings'] : []), 'photos', 'notes', 'check']
  const here = steps.includes(step) ? step : 'what'
  const number = steps.indexOf(here)
  const show = field || record?.problem || here === 'check' || left.includes(here)
  const errors = show ? all : {}
  const form = {
    values, errors, set, visitId, ref,
    bind: (key) => ({ value: values[key] ?? '', onChange: (e) => set(key, e.target.value), className: INPUT, 'aria-invalid': !!errors[key], name: key }),
  }
  const open = rows.filter((r) => r.level !== 'error')
  const mine = (name) => open.filter((r) => stepOf(r.field) === name && (r.level === 'warning' || name === 'details'))
  const unanswered = open.filter((r) => r.level === 'warning' && !r.reason?.trim())
  const go = (to, at_) => { setLeft([...new Set([...left, here])]); const next = new URLSearchParams(params); next.set('step', to); next.delete('field'); if (at_) next.set('field', at_); setParams(next) }
  const back = site ? sitePath(visitId, site.ref) : visitPath(visitId)
  const wrong = Object.keys(all).length
  const count = (name) => Object.keys(all).filter((key) => stepOf(key) === name).length

  const save = async () => {
    await store.saveSample(visitId, ref, read(), { draft: false })
    navigate(back)
  }
  const discard = async () => {
    const refs = [ref, ...values.containers.map((c) => c.ref)]
    await store.drop(store.records(visitId).filter((r) => refs.includes(r.ref) || refs.includes(r.values?.sample) || refs.includes(r.values?.container)))
    navigate(back, { replace: true })
  }

  if (!writable || (row && !row.can_update)) return <ReadOnly {...{ visitId, view, row, back, closed: closed || 'You cannot change this sample.', locked, sending, record }} />

  const bodies = {
    what: () => (
      <>
        <SiteTypeFields form={form} options={options} sample={row ? { id: ref } : undefined} original={values.sample_type} details={false} />
        {unplanned && <Field label="Why it is not in the plan" required error={errors.unplanned_reason}><input maxLength={500} {...form.bind('unplanned_reason')} /></Field>}
      </>
    ),
    details: () => <DetailFields form={form} type={type} />,
    time: () => <TakenAt form={form} />,
    people: () => (
      <>
        <Collector form={form} options={options} /><Team form={form} options={options} />
        <Field label="Collection method" error={errors.collection_method}><input maxLength={255} {...form.bind('collection_method')} /></Field>
        <Field label="Weather" error={errors.weather}><input maxLength={255} {...form.bind('weather')} /></Field>
        <Grab form={form} />
      </>
    ),
    position: () => (
      <Position value={values.place} onChange={(place) => set('place', place)} site={site} sites={view.sites} area={view.project.study_area} wanted={view.settings.gps_accuracy_m}>
        {errors.latitude && <Notice>{errors.latitude}</Notice>}
        {!view.settings.gps_accuracy_m && <p className="text-ink">Required accuracy: not set by the organization.</p>}
      </Position>
    ),
    depth: () => <DepthFields form={form} options={options} />,
    containers: () => <ContainerList form={form} options={options} warnings={open.filter((r) => r.rule.startsWith('wrong_container'))} extra={() => ({ ref: newKey() })} />,
    labels: () => <Labels visitId={visitId} view={view} sample={row} writable />,
    readings: () => <ReadingFields values={values.readings} onChange={(next) => set('readings', next)} errors={Object.fromEntries(Object.entries(errors).filter(([key]) => key.startsWith('readings.')).map(([key, message]) => [key.split('.')[1], { value: message }]))} options={options} />,
    photos: () => (row ? <Photos visitId={visitId} view={view} about={{ sample: row }} writable first="sample" /> : <p className="text-ink">Choose the site and the type first.</p>),
    notes: () => (
      <>
        <Field label="Remarks about the sample" error={errors.notes} hint="Viewers of the project do not see them."><textarea rows={3} maxLength={5000} {...form.bind('notes')} /></Field>
        {row && <Notes visitId={visitId} view={view} about={{ sample: row }} writable locked={false} />}
      </>
    ),
    check: () => (
      <>
        {record?.conflicts?.length > 0 && <Rows><Row to="/field/sync" title="Somebody else changed the same field">Choose which value is right</Row></Rows>}
        {wrong > 0 && <Block title="This is still missing or wrong"><Rows>{Object.entries(all).filter(([key]) => key !== 'reason').map(([key, message]) => <Row key={key} onClick={() => go(stepOf(key), key)} title={NAMES[stepOf(key)]}><span>{message}</span></Row>)}</Rows></Block>}
        {why && <Field label="Why the sample is corrected" required error={errors.reason}><input maxLength={500} {...form.bind('reason')} /></Field>}
        {open.length > 0 && <Block title="Look at this once more"><Reasons rows={open} form={form} />{open.some((r) => r.rule.startsWith('wrong_container') && !r.reason?.trim()) && <button type="button" className={SIDE} onClick={() => go('containers')}>Open the containers</button>}</Block>}
        {!wrong && !open.length && <p className="text-ink">Everything that is needed is filled in.</p>}
        <p className="text-ink">{row?.holding_ends_at ? `The holding time ends ${at(row.holding_ends_at)} (${spanOf(Date.parse(row.holding_ends_at) - Date.now())}).` : 'The holding time is worked out by the server from the rules of your organization.'}</p>
        {server && !wasPlanned && row && <StatusButtons row={row} view={view} onPick={setChange} />}
        {record && !record.sent && !server && <button type="button" className={`${BTN_GHOST} w-full`} onClick={() => setRemove(true)}><Trash2 className="h-5 w-5" aria-hidden="true" /> Delete this sample from the phone</button>}
      </>
    ),
  }
  const plan = site && planOf(view, site)
  const place = plan && row?.point_id ? plan.points.findIndex((p) => p.id === row.point_id) + 1 : 0
  const last = here === 'check'
  return (
    <Screen
      back={back} title={NAMES[here]} progress={`${row ? sampleTitle(row) : 'New sample'}${place ? `, sample ${place} of ${plan.points.length}` : ''}. Step ${number + 1} of ${steps.length}`}
      action={<div className="grid grid-cols-[auto_1fr] gap-2">
        <button type="button" className={`${BTN_GHOST} field-main-btn`} style={{ minWidth: '3.5rem' }} disabled={number === 0} aria-label="Previous step" onClick={() => go(steps[number - 1])}><ChevronLeft className="h-6 w-6" aria-hidden="true" /></button>
        {last ? <button type="button" className={MAIN} disabled={wrong > 0 || unanswered.length > 0 || record?.conflicts?.length > 0} onClick={save}><Save className="h-5 w-5" aria-hidden="true" /> Save sample</button> : <button type="button" className={MAIN} onClick={() => go(steps[number + 1])}>Next: {NAMES[steps[number + 1]]}</button>}
      </div>}
    >
      <Field label="Go to"><select className={INPUT} value={here} onChange={(e) => go(e.target.value)}>{steps.map((name, i) => <option key={name} value={name}>{i + 1}. {NAMES[name]}{left.includes(name) && count(name) ? ` (${count(name)} open)` : ''}</option>)}</select></Field>
      {refused && <Notice>{refused.problem?.message}</Notice>}
      {record?.problem && <Notice>{record.problem.message}</Notice>}
      {bodies[here]()}
      {!last && here !== 'containers' && <Reasons rows={mine(here)} form={form} />}
      {last && wrong === 0 && unanswered.length > 0 && <p className="text-ink">Write a reason for each warning, then save.</p>}
      {row && !row.sample_code && <p className="text-ink">{sampleTitle(row)} is not the official ID. Write the field ID on the bottle, or use a pre-printed code.</p>}
      {record ? <p className="text-ink"><RecordState record={record} sending={sending} /></p> : null}
      <Saved />
      {remove && <ConfirmDialog title="Delete this sample?" consequences={['The sample, its photos and its notes are only on this phone. They cannot be brought back.']} confirmLabel="Delete" danger onConfirm={discard} onClose={() => setRemove(false)} />}
      {change && <ConfirmDialog title={`Change to ${change.label.toLowerCase()}?`} consequences={['The server checks it again when it is sent.']} confirmLabel="Change the status" reason={change.needs_reason ? 'required' : 'optional'} onConfirm={async ({ reason }) => { await store.add(visitId, 'status', { sample: ref, from: row.status, to: change.value, reason: reason ?? null }); setChange(null) }} onClose={() => setChange(null)} />}
    </Screen>
  )
}

function StatusButtons({ row, view, onPick }) {
  const statuses = view.options.statuses
  const next = (statuses.find((s) => s.value === row.status)?.next ?? []).map((value) => statuses.find((s) => s.value === value)).filter((s) => s.by_hand)
  return (
    <Block title={`Status: ${labelOf(statuses.map((s) => [s.value, s.label]), row.status)}`}>
      {store.records(view.visit.id).filter((r) => r.kind === 'status' && r.values.sample === row.ref && r.problem).map((r) => <Notice key={r.uuid}>{r.problem.message}</Notice>)}
      <div className="grid grid-cols-2 gap-2">{next.map((s) => <button key={s.value} type="button" className={BTN_GHOST} style={{ minWidth: 0 }} onClick={() => onPick(s)}>{s.label}</button>)}</div>
    </Block>
  )
}

function ReadOnly({ visitId, view, row, back, closed, locked, sending, record }) {
  if (!row) return <Missing>{closed}</Missing>
  const facts = [
    ['Site', row.sampling_site?.site_name], ['Type', labelOf(view.options.types.map((t) => [t.value, t.label]), row.sample_type)], ['Field ID', row.field_code], ['Taken', row.collection_date && `${row.collection_date} ${row.collection_time ?? '(time unknown)'}`], ['Received by the server', at(row.received_at)], ['Collector', row.collector?.name],
    ['Position', row.latitude !== null && `${Number(row.latitude).toFixed(5)}, ${Number(row.longitude).toFixed(5)}${row.gps_accuracy ? ` (${Math.round(row.gps_accuracy)} m)` : ''}`], ['Depth', row.depth_top !== null && `${row.depth_top}${row.depth_bottom !== null ? ` to ${row.depth_bottom}` : ''} ${row.depth_unit}`],
    ['Readings', row.readings.map((r) => `${labelOf(view.options.readings.map((o) => [o.value, o.label]), r.parameter)} ${r.value} ${r.unit === 'pH' ? '' : r.unit}`.trim()).join(', ')],
  ].filter(([, value]) => value)
  return (
    <Screen back={back} title={sampleTitle(row)}>
      <Notice>{closed}</Notice>
      <RecordState record={record} sending={sending} />
      <dl className="grid gap-3 text-ink sm:grid-cols-2">{facts.map(([label, value]) => <div key={label}><dt>{label}</dt><dd className="font-semibold wrap-anywhere">{value}</dd></div>)}</dl>
      <Block title="Containers"><Labels visitId={visitId} view={view} sample={row} writable={false} /></Block>
      <Block title="Photos"><Photos visitId={visitId} view={view} about={{ sample: row }} writable={false} /></Block>
      <Block title="Notes"><Notes visitId={visitId} view={view} about={{ sample: row }} writable={false} locked={locked} /></Block>
    </Screen>
  )
}
