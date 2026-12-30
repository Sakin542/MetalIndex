import { useEffect, useId, useRef, useState } from 'react'
import { ClipboardCheck, ClipboardList, Layers, Map as MapIcon, MapPin, NotebookPen, Plus, Trash2, Camera } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api } from '../../lib/api.js'
import { can } from '../../lib/access.js'
import { pointOf, toDms } from '../../lib/coordinates.js'
import { labelOf } from '../../lib/research.js'
import { DETAIL_FIELDS, detailsOf, ENVIRONMENTS, LAND_USE, lostFields, NOTE_CATEGORIES, PURPOSES, SITE_STATUS, SITE_TYPES, SURFACES, surfaceOf } from '../../lib/sites.js'
import { useCountries } from '../../data/countries.js'
import { BTN_GHOST, Field, INPUT } from '../dashboard/ui.jsx'
import { ConfirmDialog, Section } from '../access/ui.jsx'
import { Options } from '../organization/parts.jsx'
import SavedForm from '../project/SavedForm.jsx'
import { useWorkspace } from '../research/context.js'
import { Details, RecordSelect, toBody } from '../research/fields.jsx'
import { TypeCards } from './ExamplePhoto.jsx'
import { PhotoQueue } from './PhotoQueue.jsx'
import { AreaFields, LocationFields, toIso, toLocalTime } from './SiteLocation.jsx'

const MAX_DEPTHS = 20
const TEXTS = ['site_name', 'field_code', 'site_type', 'type_description', 'sampling_environment', 'purpose', 'site_status', 'description', 'access_directions', 'pollution_sources', 'land_use', 'elevation', 'coordinate_source', 'coordinate_accuracy', 'country', 'division', 'district', 'subdistrict', 'union_ward', 'village', 'postal_code', 'address']

/** Values of the form. site = null: a new one. */
export function startOf(site, org) {
  const text = (key) => String(site?.[key] ?? '')
  return {
    ...Object.fromEntries(TEXTS.map((key) => [key, text(key)])),
    ...(site ? {} : { project_id: null, site_status: 'planned', coordinate_source: 'manual', country: org.country ?? '', note_category: 'general', note_body: '' }),
    latitude: site ? site.latitude.toFixed(7) : '', longitude: site ? site.longitude.toFixed(7) : '', coordinates_captured_at: toLocalTime(site?.coordinates_captured_at),
    details: Object.fromEntries(DETAIL_FIELDS.map(({ key }) => [key, String(site?.details[key] ?? '')])),
    depths: (site?.depths ?? []).map((d) => ({ measured_from: d.measured_from, min_depth: String(d.min_depth), max_depth: String(d.max_depth), unit: d.unit })),
    confirm_zero: site?.latitude === 0 && site?.longitude === 0, confirm_details: false, reason: '',
  }
}

/** What the API gets. A new site has no reason and no version; its first note is sent afterwards. */
export function bodyOf({ project_id: _project, note_category: _category, note_body: _note, reason, confirm_details: confirmed, ...values }, site) {
  const fields = detailsOf(values.site_type).map((f) => f.key)
  return {
    ...toBody(values),
    ...(site?.site_status === 'proposed' ? { site_status: undefined } : {}), // decided on the page of the visit
    details: Object.fromEntries(fields.filter((key) => values.details[key] !== '').map((key) => [key, values.details[key]])),
    type_description: values.site_type === 'other' ? values.type_description || null : null,
    sampling_environment: values.site_type === 'other' ? values.sampling_environment || null : null,
    coordinates_captured_at: toIso(values.coordinates_captured_at),
    ...(site ? { version: site.version, reason: reason || null, confirm_details: confirmed } : {}),
  }
}

function Basics({ form, site, project, onProject }) {
  const { values, errors, bind, set } = form
  const { user } = useWorkspace()
  const [next, setNext] = useState(null) // a type that would remove values
  const list = useId()
  const extra = detailsOf(values.site_type)
  const lost = next === null ? [] : lostFields(values, next)
  const change = (type) => (lostFields(values, type).length ? setNext(type) : set('site_type', type))
  const confirm = async () => {
    const keep = detailsOf(next).map((f) => f.key)
    set('details', Object.fromEntries(Object.entries(values.details).map(([key, value]) => [key, keep.includes(key) ? value : ''])))
    if (next !== 'other') set('type_description', '')
    set('confirm_details', true)
    set('site_type', next)
    setNext(null)
  }
  const detail = ({ key, label, hint, unit, options, whole }) => {
    const props = { value: values.details[key], onChange: (e) => set('details', { ...values.details, [key]: e.target.value }), className: INPUT, 'aria-invalid': !!errors[`details.${key}`] }
    return (
      <Field key={key} label={unit ? `${label} (${unit})` : label} error={errors[`details.${key}`]} hint={hint}>
        {options ? <select {...props}><option value="">Not said</option><Options list={options} /></select> : unit || whole ? <input type="number" step={whole ? 1 : 'any'} min={0} inputMode="decimal" {...props} /> : <input maxLength={255} {...props} />}
      </Field>
    )
  }
  return (
    <div className="grid gap-4 sm:grid-cols-2">
      {site ? <Field label="Site ID" hint="Never changes."><input value={site.site_code} disabled className={INPUT} /></Field> : (
        <RecordSelect label="Project" required path={can(user, 'projects.view') ? '/projects' : null} name={(p) => `${p.name} (${p.project_code})`} only={(p) => p.can.add_sites} value={values.project_id} current={project} error={errors.project_id} hint="The site ID follows from the project, for example MI-2026-001-S001." empty="You can add sites to projects where you are a Project Manager or Researcher, while they are a draft or active." onChange={(id, row) => { set('project_id', id); onProject(row) }} />
      )}
      <Field label="Name" required error={errors.site_name} hint="So that others know which place it is."><input maxLength={255} {...bind('site_name')} /></Field>
      <TypeCards name={`${list}type`} value={values.site_type} error={errors.site_type} onChange={change} />
      <Field label="Purpose" error={errors.purpose} hint="Background or control sites are compared with the others later."><select {...bind('purpose')}><option value="">Not said</option><Options list={PURPOSES} /></select></Field>
      {values.site_type === 'other' && (
        <>
          <Field label="What kind of place is it?" required error={errors.type_description}><input maxLength={255} {...bind('type_description')} /></Field>
          <Field label="What is sampled" error={errors.sampling_environment}><select {...bind('sampling_environment')}><option value="">Other</option><Options list={ENVIRONMENTS.filter(([v]) => v !== 'other')} /></select></Field>
        </>
      )}
      {extra.map(detail)}
      <Field label="Status" error={errors.site_status} hint={values.site_status === 'proposed' ? 'A Project Manager decides about it in the field record of the visit.' : undefined}><select {...bind('site_status')} disabled={values.site_status === 'proposed'}><Options list={SITE_STATUS.filter(([v]) => v !== 'archived' && (v !== 'proposed' || values.site_status === v))} /></select></Field>
      <Field label="Field code" error={errors.field_code} hint="The label your team uses, if it has one."><input maxLength={50} {...bind('field_code')} /></Field>
      <Field label="Land use" error={errors.land_use}><input list={list} maxLength={100} {...bind('land_use')} /></Field>
      <datalist id={list}>{LAND_USE.map((use) => <option key={use} value={use} />)}</datalist>
      <Field label="Nearby pollution sources" error={errors.pollution_sources} hint="For example: a tannery 200 m upstream."><input maxLength={5000} {...bind('pollution_sources')} /></Field>
      <Field label="Description" error={errors.description} className="sm:col-span-2"><textarea rows={3} maxLength={5000} {...bind('description')} /></Field>
      <Field label="How to get there" error={errors.access_directions} hint="Paths, gates, whom to ask. Viewers of the project do not see this." className="sm:col-span-2"><textarea rows={3} maxLength={5000} {...bind('access_directions')} /></Field>
      {errors.details && !Object.keys(errors).some((k) => k.startsWith('details.')) && <p role="alert" className="text-[13px] text-red-700 sm:col-span-2">{errors.details}</p>}
      {next !== null && (
        <ConfirmDialog title="Change the type?" confirmLabel="Change type" danger consequences={['These values do not belong to the new type and are removed:', ...lost.map((key) => (key === 'type_description' ? `Kind of place: ${values.type_description}` : `${DETAIL_FIELDS.find((f) => f.key === key).label}: ${values.details[key]}`))]} onConfirm={confirm} onClose={() => setNext(null)} />
      )}
    </div>
  )
}

const metres = ({ min_depth: min, max_depth: max, unit }) => (min === '' || max === '' || unit === 'm' ? null : `= ${Number(min) / 100}–${Number(max) / 100} m`)

function Depths({ form }) {
  const { values: { depths, site_type: type }, errors, set } = form
  const change = (i, patch) => set('depths', depths.map((d, n) => (n === i ? { ...d, ...patch } : d)))
  const last = depths.at(-1)
  const add = () => set('depths', [...depths, { measured_from: last?.measured_from ?? surfaceOf(type), min_depth: last?.max_depth ?? '0', max_depth: '', unit: last?.unit ?? (surfaceOf(type) === 'ground' ? 'cm' : 'm') }])
  const field = (i, key, label, input) => <Field label={label} error={errors[`depths.${i}.${key}`]}>{input({ value: depths[i][key], onChange: (e) => change(i, { [key]: e.target.value }), className: INPUT, 'aria-invalid': !!errors[`depths.${i}.${key}`] })}</Field>
  const nested = Object.keys(errors).some((k) => k.startsWith('depths.'))
  return (
    <div className="space-y-3">
      <p className="text-[13px] text-ink/75">The depths you plan to sample. The real depth of each sample is written down with the sample.</p>
      {depths.map((depth, i) => (
        <fieldset key={i} className="rounded-xl border border-ink/12 p-3">
          <legend className="px-1 text-[12.5px] font-semibold text-ink">Interval {i + 1} <span className="font-normal text-ink/70">{metres(depth)}</span></legend>
          <div className="grid grid-cols-2 items-start gap-3 sm:grid-cols-[1fr_1fr_6rem_1.4fr_auto]">
            {field(i, 'min_depth', 'From', (p) => <input type="number" step="0.01" min={0} inputMode="decimal" {...p} />)}
            {field(i, 'max_depth', 'To', (p) => <input type="number" step="0.01" min={0} inputMode="decimal" {...p} />)}
            {field(i, 'unit', 'Unit', (p) => <select {...p}><option>cm</option><option>m</option></select>)}
            {field(i, 'measured_from', 'Measured from', (p) => <select {...p}><Options list={SURFACES} /></select>)}
            <button type="button" className={`${BTN_GHOST} max-sm:col-span-2 sm:mt-6`} aria-label={`Remove interval ${i + 1}`} onClick={() => set('depths', depths.filter((_, n) => n !== i))}><Trash2 className="h-4 w-4" aria-hidden="true" /> <span className="sm:sr-only">Remove</span></button>
          </div>
        </fieldset>
      ))}
      {errors.depths && !nested && <p role="alert" className="text-[13px] text-red-700">{errors.depths}</p>}
      <button type="button" className={`${BTN_GHOST} max-sm:w-full`} onClick={add} disabled={depths.length >= MAX_DEPTHS}><Plus className="h-4 w-4" aria-hidden="true" /> Add a depth interval</button>
    </div>
  )
}

function Review({ form, site, project, queue }) {
  const { values } = form
  const countries = useCountries()
  const point = pointOf(values.latitude, values.longitude)
  const missing = [
    !site && !values.project_id && 'the project', !values.site_name.trim() && 'the name', !values.site_type && 'the site type', values.site_type === 'other' && !values.type_description.trim() && 'the kind of place', !point && 'the coordinates',
  ].filter(Boolean)
  const place = [values.village, values.union_ward, values.subdistrict, values.district, values.division, countries.find(([code]) => code === values.country)?.[1]].filter(Boolean).join(', ')
  const problems = Object.entries(form.errors).filter(([key]) => !(key in { depths: 0, details: 0 }) || !Object.keys(form.errors).some((k) => k.startsWith(`${key}.`)))
  return (
    <div className="space-y-3">
      {missing.length > 0 && <p role="status" className="rounded-xl bg-[#fdf6d8] px-4 py-3 text-[13px] text-ink">Still needed: {missing.join(', ')}.</p>}
      {problems.length > 0 && <ul role="alert" className="list-disc space-y-1 rounded-xl bg-red-50 py-3 pl-8 pr-4 text-[13px] text-red-700">{problems.map(([key, text]) => <li key={key}>{text}</li>)}</ul>}
      <Details
        rows={[
          ['Project', site?.project.name ?? project?.name], ['Name', values.site_name], ['Type', labelOf(SITE_TYPES, values.site_type)], ['Status', labelOf(SITE_STATUS, values.site_status)],
          ['Coordinates', point && `${point.lat.toFixed(7)}, ${point.lng.toFixed(7)}\n${toDms(point.lat, 'latitude')} ${toDms(point.lng, 'longitude')}`, true], ['Area', place, true],
          ['Depths', values.depths.filter((d) => d.max_depth !== '').map((d) => `${d.min_depth}–${d.max_depth} ${d.unit}, ${labelOf(SURFACES, d.measured_from).toLowerCase()}`).join('\n'), true],
          ...(queue ? [['Photos', String(queue.items.length)], ['Note', values.note_body.trim() ? 'One note' : 'None']] : []),
        ]}
      />
    </div>
  )
}

function Body({ form, site, project, onProject, queue }) {
  const el = useRef(null)
  const { errors, bind, values, busy } = form
  const details = useApi(values.project_id || site ? `/projects/${site?.project.id ?? values.project_id}` : null, {}, null, { live: false })
  // The form is long: go to the first field that was refused.
  useEffect(() => {
    if (Object.keys(errors).length && !busy) el.current.querySelector('[aria-invalid="true"]:not(fieldset), fieldset[aria-invalid="true"] input')?.focus()
  }, [busy]) // eslint-disable-line react-hooks/exhaustive-deps

  const parts = [
    ['Basic details', ClipboardList, <Basics key="b" form={form} site={site} project={project} onProject={onProject} />],
    ['Location', MapPin, <LocationFields key="l" form={form} site={site} projectId={site?.project.id ?? values.project_id} outline={details.data?.study_area?.boundary} />],
    ['Administrative area', MapIcon, <AreaFields key="a" form={form} />],
    ['Depth', Layers, <Depths key="d" form={form} />],
    ...(queue ? [
      ['Photos', Camera, <PhotoQueue key="p" queue={queue} busy={busy} />],
      ['Notes', NotebookPen, (
        <div key="n" className="grid gap-4 sm:grid-cols-[14rem_1fr]">
          <Field label="Category" hint="Viewers do not see access and safety notes."><select {...bind('note_category')}><Options list={NOTE_CATEGORIES} /></select></Field>
          <Field label="First note" hint="Optional. More notes can be added on the page of the site."><textarea rows={3} maxLength={5000} {...bind('note_body')} /></Field>
        </div>
      )],
    ] : []),
    ['Review', ClipboardCheck, <Review key="r" form={form} site={site} project={project} queue={queue} />],
  ]
  const show = (i) => {
    const section = el.current.children[i + 1]
    section.scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })
    section.focus({ preventScroll: true })
  }
  return (
    <div ref={el} className="field-form space-y-5">
      <nav aria-label="Sections of the form" className="flex flex-wrap gap-2">
        {parts.map(([title], i) => <button key={title} type="button" className={BTN_GHOST} onClick={() => show(i)}>{title}</button>)}
      </nav>
      {parts.map(([title, icon, content]) => (
        <div key={title} tabIndex={-1} className="scroll-mt-20 outline-none"><Section icon={icon} title={title}><div className="p-4 sm:px-5">{content}</div></Section></div>
      ))}
    </div>
  )
}

/**
 * Registers a site, or edits one. A new site gets its photos (queue) and first note after it was saved: see NewSite.
 * onProject(row): the project that was chosen for a new site.
 */
export default function SiteForm({ site = null, project = null, onProject, queue, onSaved, ...form }) {
  const { org } = useWorkspace()
  const [initial] = useState(() => ({ ...startOf(site, org), ...(site ? {} : { project_id: project?.id ?? null }) }))
  const values = useRef(initial)
  const send = async (current) => {
    values.current = current
    if (!site && !current.project_id) throw { response: { status: 422, data: { message: 'Choose a project.', errors: { project_id: ['Choose a project.'] } } } }
    return site ? api.put(`/sites/${site.id}`, bodyOf(current, site)) : api.post(`/projects/${current.project_id}/sites`, bodyOf(current))
  }
  return (
    <SavedForm initial={initial} send={send} extra={!!queue?.items.length} onSaved={(body, button) => onSaved(body, button, values.current)} {...form}>
      {(state) => <Body form={state} site={site} project={project} onProject={onProject} queue={queue} />}
    </SavedForm>
  )
}
