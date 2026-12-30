import { useId, useState } from 'react'
import { Clock, ExternalLink, Plus, Trash2 } from 'lucide-react'
import { labelOf, SAMPLE_TYPES } from '../../lib/research.js'
import { choices, isBlank, nameOf, QC_KINDS, READINGS, REFERENCES, ruleMetal } from '../../lib/samples.js'
import { EMPTY_CONTAINER, filledReadings } from '../../lib/sampleForm.js'
import { toZoned } from '../../lib/zones.js'
import { TIMEZONES } from '../../lib/organizations.js'
import { BTN_GHOST, Field, INPUT } from '../dashboard/ui.jsx'
import { Options } from '../organization/parts.jsx'
import { NotSet } from './parts.jsx'
import { DeviceGps } from '../site/SiteLocation.jsx'

const GRID = 'grid gap-4 sm:grid-cols-2'
const Refused = ({ children }) => (children ? <p role="alert" className="text-[13px] text-red-700">{children}</p> : null)

/** Large buttons for a few choices. */
export function Choice({ legend, hint, value, options, onChange, error, required, field }) {
  const name = useId()
  return (
    <fieldset aria-invalid={!!error} data-field={field}>
      <legend className="mb-1 text-[12.5px] font-semibold text-ink">{legend}{required && <span className="text-red-500"> *</span>}</legend>
      <div className="grid gap-2 [grid-template-columns:repeat(auto-fit,minmax(min(100%,10rem),1fr))]">
        {options.map(([key, label]) => (
          <label key={key} className={`flex min-h-12 cursor-pointer items-center gap-2.5 rounded-lg border px-3 py-2 text-[13.5px] font-semibold text-ink has-focus-visible:ring-4 has-focus-visible:ring-leaf-500/30 ${value === key ? 'border-leaf-600 bg-mint' : 'border-ink/15 bg-white hover:bg-mint/50'}`}>
            <input type="radio" name={name} className="h-4 w-4 shrink-0 accent-leaf-600" checked={value === key} onChange={() => onChange(key)} /> {label}
          </label>
        ))}
      </div>
      {error ? <span className="mt-1 block text-[11.5px] text-red-600">{error}</span> : hint && <span className="mt-1 block text-[11.5px] text-ink/65">{hint}</span>}
    </fieldset>
  )
}

const NumberInput = (props) => <input type="number" step="any" min={0} inputMode="decimal" {...props} />

/** A list that gets a search box when it is long. rows: [[value, label]] */
function LongSelect({ rows, empty, label, ...props }) {
  const [term, setTerm] = useState('')
  const found = rows.filter(([value, name]) => value === props.value || name.toLowerCase().includes(term.trim().toLowerCase()))
  return (
    <>
      {rows.length > 25 && <input type="search" value={term} onChange={(e) => setTerm(e.target.value)} placeholder="Search" aria-label={`Search: ${label}`} className={`${INPUT} mb-1.5`} />}
      <select {...props} aria-label={label}><option value="">{empty}</option><Options list={found} /></select>
    </>
  )
}

/** options.visits is missing in Field Mode: the visit is known there. */
export function SiteTypeFields({ form, options, sample, original, details = true }) {
  const { values, errors, bind, set } = form
  const type = options.types.find((t) => t.value === values.sample_type)
  const offered = options.types.filter((t) => t.offered || t.value === original)
  const waters = offered.filter((t) => t.water)
  const [water, setWater] = useState(!!type?.water)
  const isWater = type ? type.water : water
  const chooseGroup = (group) => {
    setWater(group === 'water')
    if (group === 'water') { if (!type?.water) set('sample_type', '') } else set('sample_type', group)
  }
  const originals = options.originals.filter((o) => o.sample_type === values.sample_type && o.id !== sample?.id)
  const site = options.sites.find((s) => String(s.id) === values.sampling_site_id)
  return (
    <div className="space-y-5">
      <div className={GRID}>
        <Field label="Sampling site" required error={errors.sampling_site_id} hint={options.sites.length === 0 ? 'This project has no sites yet. Register one first.' : site?.planned_depths ? `Planned depth at this site: ${site.planned_depths}` : undefined}>
          <LongSelect label="Sampling site" rows={options.sites.map((s) => [String(s.id), `${s.site_name} (${s.site_code})`])} empty="Choose" {...bind('sampling_site_id')} />
        </Field>
        {options.visits && <Field label="Planned visit" error={errors.sampling_visit_id}><LongSelect label="Planned visit" rows={options.visits.map((v) => [String(v.id), `${v.start_date}${v.end_date !== v.start_date ? ` to ${v.end_date}` : ''}, ${v.plan}`])} empty="No visit" {...bind('sampling_visit_id')} /></Field>}
      </div>
      <Choice legend="What was sampled" required value={isWater ? 'water' : values.sample_type} options={[['water', 'Water'], ...offered.filter((t) => !t.water).map((t) => [t.value, t.label])]} onChange={chooseGroup} field="sample_type" error={!isWater && errors.sample_type} hint={sample ? undefined : 'The sample ID is made when you save, from the project and this type. It never changes and is never used again, even if the type is corrected or the sample is cancelled.'} />
      {isWater && <Choice legend="Kind of water" required value={values.sample_type} options={waters.map((t) => [t.value, t.label])} onChange={(value) => set('sample_type', value)} error={errors.sample_type} />}
      <div className={GRID}>
        <Field label="Field ID" error={errors.field_code} hint="The number on the bottle, if it has one."><input maxLength={50} autoComplete="off" {...bind('field_code')} /></Field>
        <Field label="QC kind" error={errors.qc_kind} hint={isBlank(values.qc_kind) ? 'A blank is not counted as a sample of the environment.' : undefined}><select {...bind('qc_kind')}><Options list={QC_KINDS} /></select></Field>
        {values.qc_kind === 'field_duplicate' && (
          <Field label="Duplicate of" required error={errors.original_sample_id} hint={values.sample_type ? originals.length ? undefined : `There is no normal ${labelOf(SAMPLE_TYPES, values.sample_type).toLowerCase()} sample in this project yet.` : 'Choose the type first.'}>
            <LongSelect label="Duplicate of" rows={originals.map((o) => [String(o.id), `${o.sample_code}${o.field_code ? `, field ID ${o.field_code}` : ''}`])} empty="Choose" {...bind('original_sample_id')} />
          </Field>
        )}
      </div>
      {details && <DetailFields form={form} type={type} />}
    </div>
  )
}

/** What only this type has, and how the water was treated. */
export function DetailFields({ form, type }) {
  const { values, errors, bind, set } = form
  const detail = (field) => {
    if (field.needs && values.details[field.needs] !== 'yes') return null
    const key = `details.${field.key}`
    const props = { value: values.details[field.key] ?? '', onChange: (e) => set('details', { ...values.details, [field.key]: e.target.value }), className: INPUT, 'aria-invalid': !!errors[key], name: key }
    return (
      <Field key={field.key} label={field.unit ? `${field.label} (${field.unit})` : field.label} error={errors[key]}>
        {field.kind === 'number' ? <NumberInput max={field.max} {...props} /> : field.kind === 'text' ? <input maxLength={255} {...props} /> : <select {...props}><option value="">Not said</option><Options list={field.kind === 'yes_no' ? [['yes', 'Yes'], ['no', 'No']] : choices(field.options)} /></select>}
      </Field>
    )
  }
  return (
    <>
      {type?.fields.length > 0 && <div className={`${GRID} border-t border-ink/10 pt-4`}>{type.fields.map(detail)}</div>}
      {errors.details && <Refused>{errors.details}</Refused>}
      {type?.water && (
        <div className={`${GRID} border-t border-ink/10 pt-4`}>
          <div className="sm:col-span-2"><Choice field="is_filtered" legend="Was the water filtered?" value={values.is_filtered} options={[['yes', 'Yes: dissolved metal'], ['no', 'No: total metal']]} onChange={(value) => set('is_filtered', value)} error={errors.is_filtered} hint="Dissolved and total metal are never mixed in the results." /></div>
          {values.is_filtered === 'yes' && (
            <>
              <Field label="Filtered where" error={errors.filtered_where}><select {...bind('filtered_where')}><option value="">Not said</option><Options list={[['field', 'In the field'], ['laboratory', 'In the laboratory']]} /></select></Field>
              <Field label="Pore size (µm)" error={errors.filter_pore_um}><NumberInput {...bind('filter_pore_um')} /></Field>
            </>
          )}
        </div>
      )}
    </>
  )
}

export function TakenAt({ form }) {
  const { values, errors, bind, set } = form
  const zone = values.collected_timezone
  const now = () => {
    const [day, time] = toZoned(new Date().toISOString(), zone).split('T')
    set('collection_date', day)
    set('collection_time', time)
    set('time_unknown', false)
  }
  return (
    <fieldset className="space-y-4 rounded-xl border border-ink/12 p-4">
      <legend className="px-1 text-[12.5px] font-semibold text-ink">When it was taken</legend>
      <button type="button" className={`${BTN_GHOST} max-sm:w-full`} onClick={now}><Clock className="h-4 w-4" aria-hidden="true" /> Now</button>
      <div className="grid gap-4 sm:grid-cols-3">
        <Field label="Date" required error={errors.collection_date}><input type="date" {...bind('collection_date')} /></Field>
        {values.time_unknown
          ? <Field label="Why the time is unknown" required error={errors.time_unknown_reason}><input maxLength={255} {...bind('time_unknown_reason')} /></Field>
          : <Field label="Time" required error={errors.collection_time}><input type="time" {...bind('collection_time')} /></Field>}
        <Field label="Time zone of the place" error={errors.collected_timezone}><select {...bind('collected_timezone')}>{!zone && <option value="">Not known</option>}<Options list={TIMEZONES} /></select></Field>
      </div>
      <label className="flex items-center gap-2 text-[13px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={values.time_unknown} onChange={(e) => set('time_unknown', e.target.checked)} /> The exact time is not known</label>
    </fieldset>
  )
}

export function Collector({ form: { values, errors, bind }, options }) {
  const planned = values.status === 'planned'
  return <Field label={planned ? 'Who takes it' : 'Collector'} required={!planned} error={errors.collected_by}><LongSelect label="Collector" rows={options.members.map((m) => [String(m.id), m.name])} empty={planned ? 'Not decided' : 'Choose'} {...bind('collected_by')} /></Field>
}

export function Team({ form: { values, errors, set }, options }) {
  if (options.members.length < 2) return null
  return (
    <fieldset>
      <legend className="mb-1 text-[12.5px] font-semibold text-ink">Other people of the team</legend>
      <div className="grid max-h-48 gap-1 overflow-y-auto sm:grid-cols-2 xl:grid-cols-3">
        {options.members.filter((m) => String(m.id) !== values.collected_by).map((m) => (
          <label key={m.id} className="flex min-h-9 items-center gap-2 text-[13px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={values.team.includes(m.id)} onChange={(e) => set('team', e.target.checked ? [...values.team, m.id] : values.team.filter((id) => id !== m.id))} /> {m.name}</label>
        ))}
      </div>
      <Refused>{errors.team}</Refused>
    </fieldset>
  )
}

/** Taken once, or mixed from several places. */
export function Grab({ form: { values, errors, bind, set } }) {
  return (
    <>
      <Choice legend="How it was collected" value={values.collection_kind} options={[['grab', 'Grab: once, at one place'], ['composite', 'Composite: mixed from several']]} onChange={(value) => set('collection_kind', value)} error={errors.collection_kind} />
      {values.collection_kind === 'composite' && (
        <div className={GRID}>
          <Field label="Number of sub-samples" error={errors.composite_count}><input type="number" min={2} max={1000} step={1} inputMode="numeric" {...bind('composite_count')} /></Field>
          <Field label="Or list them, one in each line" error={errors.composite_parts}><textarea rows={3} {...bind('composite_parts')} /></Field>
        </div>
      )}
    </>
  )
}

export function CollectionFields({ form, options, choosesStatus }) {
  const { values, errors, bind, set } = form
  const planned = values.status === 'planned'
  const place = (found) => { set('latitude', found.latitude); set('longitude', found.longitude); set('gps_accuracy', found.coordinate_accuracy) }
  return (
    <div className="space-y-5">
      {choosesStatus && <Choice legend="Is the sample already taken?" value={values.status} options={[['collected', 'Yes, it is collected'], ['planned', 'No, it is only planned']]} onChange={(value) => set('status', value)} />}
      <div className={GRID}>
        <Field label="Planned day" error={errors.planned_date}><input type="date" {...bind('planned_date')} /></Field>
        <Field label="Planned time" error={errors.planned_time}><input type="time" {...bind('planned_time')} /></Field>
      </div>
      {!planned && <TakenAt form={form} />}
      <div className={GRID}>
        <Collector form={form} options={options} />
        <Field label="Collection method" error={errors.collection_method}><input maxLength={255} {...bind('collection_method')} /></Field>
        <Field label="Weather" error={errors.weather}><input maxLength={255} {...bind('weather')} /></Field>
      </div>
      <Team form={form} options={options} />
      <Grab form={form} />
      {!planned && (
        <fieldset className="space-y-3 rounded-xl border border-ink/12 p-4">
          <legend className="px-1 text-[12.5px] font-semibold text-ink">Where it was really taken (optional)</legend>
          <DeviceGps onFound={place} />
          <div className="grid gap-4 sm:grid-cols-3">
            <Field label="Latitude" error={errors.latitude}><input autoComplete="off" maxLength={40} {...bind('latitude')} /></Field>
            <Field label="Longitude" error={errors.longitude}><input autoComplete="off" maxLength={40} {...bind('longitude')} /></Field>
            <Field label="Accuracy (m)" error={errors.gps_accuracy}><NumberInput {...bind('gps_accuracy')} /></Field>
          </div>
          <p className="text-[12.5px] text-ink/70">This does not move the site.</p>
        </fieldset>
      )}
      <Field label="Notes" error={errors.notes} hint="Viewers of the project do not see them."><textarea rows={3} maxLength={5000} {...bind('notes')} /></Field>
    </div>
  )
}

export function DepthFields({ form, options }) {
  const { values, errors, bind, set } = form
  const type = options.types.find((t) => t.value === values.sample_type)
  const site = options.sites.find((s) => String(s.id) === values.sampling_site_id)
  const needed = type?.needs_depth && !isBlank(values.qc_kind) && values.status === 'collected'
  const references = REFERENCES.filter(([key]) => type?.depth_references.includes(key))
  const change = (key) => (e) => {
    set(key, e.target.value)
    if (e.target.value !== '' && !values.depth_reference && references.length) set('depth_reference', references[0][0])
  }
  const inMetres = (value) => (value === '' ? '' : `${parseFloat((parseFloat(value) / 100).toFixed(5))}`)
  return (
    <div className="space-y-4">
      {!type && <p className="text-[13px] text-ink">Choose the sample type first.</p>}
      {isBlank(values.qc_kind) && <p className="text-[13px] text-ink">A blank needs no depth.</p>}
      {type && !type.needs_depth && !isBlank(values.qc_kind) && <p className="text-[13px] text-ink">Optional for {type.label.toLowerCase()}: enter it when you know from which depth the water comes.</p>}
      {site && <p className="text-[13px] text-ink">{site.planned_depths ? <>Planned depth at this site: <strong>{site.planned_depths}</strong>. Enter the depth where the sample was really taken.</> : 'No depth is planned at this site.'}</p>}
      <div className="grid gap-4 sm:grid-cols-4">
        <Field label="Top" required={needed} error={errors.depth_top}><NumberInput {...bind('depth_top')} onChange={change('depth_top')} /></Field>
        <Field label="Bottom" error={errors.depth_bottom} hint="Empty for a single depth."><NumberInput {...bind('depth_bottom')} onChange={change('depth_bottom')} /></Field>
        <Field label="Unit" required={values.depth_top !== ''} error={errors.depth_unit}><select {...bind('depth_unit')}><option value="">Choose</option><option>cm</option><option>m</option></select></Field>
        <Field label="Measured from" error={errors.depth_reference}><select {...bind('depth_reference')}><option value="">Choose</option><Options list={references} /></select></Field>
      </div>
      {values.depth_unit === 'cm' && values.depth_top !== '' && <p className="text-[13px] text-ink">= {inMetres(values.depth_top)}{values.depth_bottom !== '' && `–${inMetres(values.depth_bottom)}`} m</p>}
      <p className="text-[12.5px] text-ink/70">Another depth at the same place and time is a sample of its own. The page of the sample shows them together as a profile.</p>
    </div>
  )
}

/** One container. errors: of its fields; differs: it does not follow the preservation rule. */
export function ContainerFields({ value, onChange, errors, options, differs = false, name = '' }) {
  const set = (key) => (e) => onChange({ ...value, [key]: e.target.value })
  const props = (key) => ({ value: value[key], onChange: set(key), className: INPUT, 'aria-invalid': !!errors[key], name: `${name}${key}` })
  const treated = value.preservation_method && value.preservation_method !== 'none'
  return (
    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
      <Field label="Container" required error={errors.type}><select {...props('type')}><option value="">Choose</option><Options list={choices(options.containers)} /></select></Field>
      <Field label="Volume or mass" error={errors.amount ?? errors.unit}>
        <span className="grid grid-cols-[1fr_5.5rem] gap-2"><NumberInput {...props('amount')} aria-label="Volume or mass" /><select {...props('unit')} aria-label="Unit">{options.units.map((u) => <option key={u}>{u}</option>)}</select></span>
      </Field>
      <Field label="Purpose" error={errors.purpose} hint="For example: dissolved metals."><input maxLength={255} {...props('purpose')} /></Field>
      <Field label="Condition" error={errors.condition}><select {...props('condition')}><option value="">Not said</option><Options list={choices(options.conditions)} /></select></Field>
      <Field label="Preservation" error={errors.preservation_method}><select {...props('preservation_method')}><option value="">Not said</option><Options list={choices(options.preservations)} /></select></Field>
      <Field label="Storage place" error={errors.storage_place}><input maxLength={255} {...props('storage_place')} /></Field>
      {treated && (
        <>
          {['acidified', 'other'].includes(value.preservation_method) && (
            <>
              <Field label="Chemical" error={errors.preservation_chemical}><input maxLength={100} {...props('preservation_chemical')} /></Field>
              <Field label="Amount of the chemical" error={errors.preservation_amount}><input maxLength={50} {...props('preservation_amount')} /></Field>
              <Field label="pH after preservation" error={errors.preservation_ph}><NumberInput max={14} {...props('preservation_ph')} /></Field>
            </>
          )}
          <Field label="Storage temperature (°C)" error={errors.storage_temperature}><input type="number" step="any" {...props('storage_temperature')} /></Field>
          <Field label="Preserved at" error={errors.preserved_at}><input type="datetime-local" {...props('preserved_at')} /></Field>
          <Field label="Preserved by" error={errors.preserved_by}><select {...props('preserved_by')}><option value="">Not said</option><Options list={(options.members ?? []).map((m) => [String(m.id), m.name])} /></select></Field>
        </>
      )}
      {value.preservation_method === 'acidified' && (
        <p className="self-center text-[13px] text-ink sm:col-span-2">
          {options.safety_procedure_url ? <a href={options.safety_procedure_url} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 font-semibold text-leaf-700 underline"><ExternalLink className="h-4 w-4" aria-hidden="true" /> Acid is dangerous: open the safety procedure</a> : 'Acid is dangerous. No safety procedure is linked in the settings of the organization.'}
        </p>
      )}
      {(differs || errors.exception_reason || value.exception_reason) && <Field label="Why it differs from the preservation rule" required error={errors.exception_reason} className="sm:col-span-2 xl:col-span-4"><textarea rows={2} maxLength={500} {...props('exception_reason')} /></Field>}
    </div>
  )
}

const ruleText = (rule) => [
  rule.containers?.length ? rule.containers.map(nameOf).join(' or ') : null, rule.preservation_method && `${nameOf(rule.preservation_method).toLowerCase()}${rule.preservation_chemical ? ` with ${rule.preservation_chemical}` : ''}`,
  rule.max_ph !== null && `pH ${rule.max_ph} at most`, rule.max_temperature !== null && `${rule.max_temperature} °C at most`, rule.holding_hours && `${rule.holding_hours % 24 ? `${rule.holding_hours} hours` : `${rule.holding_hours / 24} days`} at most`,
].filter(Boolean).join(', ')

/** The rules the organization set for a type. */
export function RuleList({ rules, notSet }) {
  const missing = notSet?.length > 0 && <p><NotSet metals={notSet.join(', ')} /></p>
  if (!rules?.length) return missing || <p className="text-[13px] text-ink/75">Your organization has no preservation rule for this type, so there is no holding time.</p>
  return <>{missing}<ul className="space-y-1 rounded-xl bg-mint/60 px-4 py-3 text-[13px] text-ink">{rules.map((rule) => <li key={rule.id}><strong>{ruleMetal(rule.metal)}</strong>: {ruleText(rule)} ({rule.source}, version {rule.version})</li>)}</ul></>
}

/** extra(): what every new container gets, e.g. the name a phone gives it. */
export function ContainerList({ form, options, saved = 0, warnings = [], extra = () => ({}) }) {
  const { values: { containers, sample_type: type }, errors, set } = form
  const change = (i, next) => set('containers', containers.map((c, n) => (n === i ? next : c)))
  const errorsOf = (i) => Object.fromEntries(Object.entries(errors).filter(([key]) => key.startsWith(`containers.${i}.`)).map(([key, message]) => [key.split('.')[2], message]))
  const nested = Object.keys(errors).some((key) => key.startsWith('containers.'))
  const add = () => set('containers', [...containers, { ...(containers.length ? { ...containers.at(-1), exception_reason: '' } : { ...EMPTY_CONTAINER, unit: ['soil', 'sediment'].includes(type) ? 'g' : 'mL' }), ...extra() }])
  return (
    <div className="space-y-4">
      <RuleList rules={options.rules[type]} notSet={options.holding_not_set?.[type]} />
      {saved > 0 && <p className="text-[13px] text-ink">This sample has {saved} {saved === 1 ? 'container' : 'containers'}. They are changed on the page of the sample. Here you can add more.</p>}
      {containers.map((container, i) => (
        <fieldset key={container.ref ?? i} className="rounded-xl border border-ink/12 p-4">
          <legend className="px-1 text-[12.5px] font-semibold text-ink">Container {saved + i + 1}</legend>
          <ContainerFields value={container} onChange={(next) => change(i, next)} errors={errorsOf(i)} options={options} name={`containers.${i}.`} differs={warnings.some((w) => w.field === `containers.${i}.exception_reason`)} />
          <button type="button" className={`${BTN_GHOST} mt-3`} aria-label={`Remove container ${saved + i + 1}`} onClick={() => set('containers', containers.filter((_, n) => n !== i))}><Trash2 className="h-4 w-4" aria-hidden="true" /> Remove</button>
        </fieldset>
      ))}
      {!nested && <Refused>{errors.containers}</Refused>}
      <button type="button" className={`${BTN_GHOST} max-sm:w-full`} disabled={saved + containers.length >= options.max_containers} onClick={add}><Plus className="h-4 w-4" aria-hidden="true" /> Add a container</button>
    </div>
  )
}

/** Errors of the API name the place in the list that was sent. */
export const readingErrors = (readings, errors) => Object.fromEntries(filledReadings(readings).map((key, i) => [key, Object.fromEntries(Object.entries(errors).filter(([path]) => path.startsWith(`readings.${i}.`)).map(([path, message]) => [path.split('.')[2], message]))]))

/** values: { ph: { value, unit, instrument, measured_at } }; errors: { ph: { value: message } } */
export function ReadingFields({ values, onChange, errors, options }) {
  const set = (key, patch) => onChange({ ...values, [key]: { ...values[key], ...patch } })
  return (
    <div className="space-y-3">
      <p className="text-[13px] text-ink/75">All optional. Leave the time empty when it is the sampling time.</p>
      {READINGS.map(([key, label]) => {
        const units = Object.entries(options.readings.find((r) => r.value === key)?.units ?? {})
        const row = values[key]
        const unit = row.unit || units[0]?.[0] || ''
        const limits = units.find(([name]) => name === unit)?.[1].likely
        const of = errors[key] ?? {}
        const props = (name) => ({ value: row[name], onChange: (e) => set(key, { unit, [name]: e.target.value }), className: INPUT, 'aria-invalid': !!of[name] })
        return (
          <fieldset key={key} className="grid gap-3 rounded-xl border border-ink/12 p-4 sm:grid-cols-4">
            <legend className="px-1 text-[12.5px] font-semibold text-ink">{label}</legend>
            <Field label="Value" error={of.value} hint={limits && `Usually ${limits[0]} to ${limits[1]}`}><input type="number" step="any" inputMode="decimal" {...props('value')} name={`readings.${key}`} aria-label={`${label}: value`} /></Field>
            <Field label="Unit" error={of.unit}><select {...props('unit')} value={unit} disabled={units.length < 2} aria-label={`${label}: unit`}>{units.map(([name]) => <option key={name}>{name}</option>)}</select></Field>
            <Field label="Instrument" error={of.instrument}><input maxLength={100} {...props('instrument')} aria-label={`${label}: instrument`} /></Field>
            <Field label="Time" error={of.measured_at}><input type="datetime-local" {...props('measured_at')} aria-label={`${label}: time`} /></Field>
          </fieldset>
        )
      })}
    </div>
  )
}
