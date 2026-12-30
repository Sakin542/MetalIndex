// Values of the sample form: from a sample, for the API, copied, and put together with what somebody else saved meanwhile.
import { isBlank, READINGS } from './samples.js'
import { fromZoned, toZoned } from './zones.js'

const TEXTS = [
  'sampling_site_id', 'sampling_visit_id', 'sample_type', 'field_code', 'collection_kind', 'composite_count', 'qc_kind', 'original_sample_id', 'collection_method', 'weather', 'notes',
  'planned_date', 'planned_time', 'collection_date', 'collection_time', 'time_unknown_reason', 'collected_timezone', 'collected_by', 'filtered_where', 'filter_pore_um',
  'depth_top', 'depth_bottom', 'depth_unit', 'depth_reference', 'latitude', 'longitude', 'gps_accuracy',
]
/** After the collection a change to one of these needs a reason. The API decides again. */
const PROTECTED = ['sampling_site_id', 'sample_type', 'collection_date', 'collection_time', 'collected_timezone', 'time_unknown_reason', 'depth_top', 'depth_bottom', 'depth_unit', 'depth_reference']
export const EMPTY_CONTAINER = { type: '', amount: '', unit: 'mL', purpose: '', condition: 'good', storage_place: '', preservation_method: '', preservation_chemical: '', preservation_amount: '', preservation_ph: '', storage_temperature: '', preserved_at: '', preserved_by: '', exception_reason: '' }
const EMPTY_READING = { value: '', unit: '', instrument: '', measured_at: '' }
const text = (value) => (value === null || value === undefined ? '' : String(value))
const nothing = (value) => (value === '' || value === undefined ? null : value)

const readingsOf = (rows, zone) => Object.fromEntries(READINGS.map(([key]) => {
  const row = rows?.find((r) => r.parameter === key)
  return [key, row ? { value: text(row.value), unit: row.unit, instrument: text(row.instrument), measured_at: toZoned(row.measured_at, zone) } : EMPTY_READING]
}))

export const blankSample = (zone, userId) => ({
  ...Object.fromEntries(TEXTS.map((key) => [key, ''])),
  status: 'collected', collection_kind: 'grab', qc_kind: 'normal', collected_timezone: zone, collected_by: text(userId), depth_unit: '',
  time_unknown: false, composite_parts: '', is_filtered: '', team: [], details: {}, containers: [], readings: readingsOf([], zone), reason: '',
})

export function sampleValues(sample) {
  return {
    ...Object.fromEntries(TEXTS.map((key) => [key, text(sample[key])])),
    sampling_site_id: text(sample.sampling_site?.id), sampling_visit_id: text(sample.sampling_visit?.id), collected_by: text(sample.collector?.id), original_sample_id: text(sample.related?.find((r) => r.relation === 'original')?.id),
    status: sample.status === 'planned' ? 'planned' : 'collected', time_unknown: !sample.collection_time && !!sample.time_unknown_reason,
    composite_parts: (sample.composite_parts ?? []).join('\n'), is_filtered: sample.is_filtered === null || sample.is_filtered === undefined ? '' : sample.is_filtered ? 'yes' : 'no',
    team: (sample.team ?? []).map((m) => m.id), details: Object.fromEntries(Object.entries(sample.details ?? {}).map(([key, value]) => [key, value === true ? 'yes' : value === false ? 'no' : text(value)])),
    containers: [], // new ones only; the others are changed on the page of the sample
    readings: readingsOf(sample.readings, sample.collected_timezone), reason: '',
  }
}

/** A new sample like another one. What is only true for one bottle and one moment is not copied. */
export function copyOf(sample, zone) {
  const values = sampleValues(sample)
  const empty = blankSample(values.collected_timezone || zone, '')
  const own = ['field_code', 'planned_date', 'planned_time', 'collection_date', 'collection_time', 'time_unknown', 'time_unknown_reason', 'latitude', 'longitude', 'gps_accuracy', 'readings', 'reason', 'status', 'collected_timezone']
  return {
    ...values, ...Object.fromEntries(own.map((key) => [key, empty[key]])),
    containers: (sample.containers ?? []).map((c) => ({ ...EMPTY_CONTAINER, ...Object.fromEntries(['type', 'amount', 'unit', 'purpose', 'storage_place', 'preservation_method', 'preservation_chemical', 'preservation_amount'].map((key) => [key, text(c[key])])) })),
  }
}

/** For the next sample of the same visit. */
export const nextOf = (values) => ({ ...blankSample(values.collected_timezone), ...Object.fromEntries(['status', 'sampling_visit_id', 'sampling_site_id', 'sample_type', 'collected_by', 'team', 'weather', 'collection_method'].map((key) => [key, values[key]])) })

export const containerBody = ({ preserved_at: at, ...container }, zone) => ({ ...Object.fromEntries(Object.entries(container).map(([key, value]) => [key, nothing(value)])), unit: nothing(container.amount) && container.unit, preserved_at: fromZoned(at, zone) })
export const containerValues = (container, zone) => ({ ...Object.fromEntries(Object.keys(EMPTY_CONTAINER).map((key) => [key, text(container[key])])), preserved_at: toZoned(container.preserved_at, zone) })
export const filledReadings = (readings) => READINGS.map(([key]) => key).filter((key) => readings[key]?.value !== '')
export const readingBody = (readings, zone) => filledReadings(readings).map((key) => ({ parameter: key, value: readings[key].value, unit: readings[key].unit, instrument: nothing(readings[key].instrument), measured_at: fromZoned(readings[key].measured_at, zone) }))

/** What the API gets. type: of the options; base: what the form of a saved sample started from. */
export function sampleBody(values, type, base = null) {
  const planned = values.status === 'planned'
  const { time_unknown: unknown, collected_timezone: zone } = values
  const fields = (type?.fields ?? []).filter((f) => !f.needs || values.details[f.needs] === 'yes')
  const same = base && JSON.stringify(base.readings) === JSON.stringify(values.readings)
  return {
    ...Object.fromEntries(TEXTS.map((key) => [key, nothing(values[key])])),
    status: values.status, team: values.team,
    details: Object.fromEntries(fields.filter((f) => nothing(values.details[f.key]) !== null).map((f) => [f.key, f.kind === 'yes_no' ? values.details[f.key] === 'yes' : values.details[f.key]])),
    composite_parts: values.collection_kind === 'composite' ? values.composite_parts.split('\n').map((line) => line.trim()).filter(Boolean) : [], composite_count: values.collection_kind === 'composite' ? nothing(values.composite_count) : null,
    is_filtered: !type?.water || values.is_filtered === '' ? null : values.is_filtered === 'yes',
    original_sample_id: values.qc_kind === 'field_duplicate' ? nothing(values.original_sample_id) : null,
    depth_unit: values.depth_top === '' && values.depth_bottom === '' ? null : nothing(values.depth_unit), depth_reference: values.depth_top === '' && values.depth_bottom === '' ? null : nothing(values.depth_reference),
    ...(planned ? { collection_date: null, collection_time: null, time_unknown_reason: null } : { collection_time: unknown ? null : nothing(values.collection_time), time_unknown_reason: unknown ? nothing(values.time_unknown_reason) : null }),
    containers: planned ? [] : values.containers.map((c) => containerBody(c, zone)),
    ...(same || !type?.water || planned ? {} : { readings: readingBody(values.readings, zone) }),
    ...(base ? { reason: nothing(values.reason.trim()) } : {}),
  }
}

/** What a collected sample still needs: field => message. */
export function missingOf(values, type, savedContainers = 0) {
  const missing = {}
  if (!values.sampling_site_id) missing.sampling_site_id = 'Choose the sampling site.'
  if (!values.sample_type) missing.sample_type = 'Choose the sample type. For water, choose Groundwater or Surface Water.'
  if (values.status === 'planned') return missing
  if (!values.collection_date) missing.collection_date = 'Enter the sampling date.'
  if (values.time_unknown ? !values.time_unknown_reason.trim() : !values.collection_time) missing[values.time_unknown ? 'time_unknown_reason' : 'collection_time'] = values.time_unknown ? 'Say why the time is unknown.' : 'Enter the sampling time, or say why it is unknown.'
  if (!values.collected_by) missing.collected_by = 'Choose who took the sample.'
  if (type?.needs_depth && !isBlank(values.qc_kind) && values.depth_top === '') missing.depth_top = 'Enter the depth.'
  if (values.depth_top !== '' && !values.depth_unit) missing.depth_unit = 'Choose cm or m.'
  if (!values.containers.length && !savedContainers) missing.containers = 'Add at least one container.'
  values.containers.forEach((c, i) => { if (!c.type) missing[`containers.${i}.type`] = 'Choose the type of the container.' })
  return missing
}

export const needsReason = (values, base) => !!base && base.status !== 'planned' && PROTECTED.some((key) => values[key] !== base[key])

const NESTED = ['details', 'readings', 'field_reasons']
const flat = (values) => Object.fromEntries(Object.entries(values).flatMap(([key, value]) => (['containers', 'reason'].includes(key) ? [] : NESTED.includes(key) ? Object.entries(value).map(([name, v]) => [`${key}.${name}`, v]) : [[key, value]])))
export const read = (values, path) => {
  const [key, name] = path.split('.')
  return name ? values[key][name] : values[key]
}
export function write(values, path, value) {
  const [key, name] = path.split('.')
  return { ...values, [key]: name ? { ...values[key], [name]: value } : value }
}
const equal = (a, b) => JSON.stringify(a ?? '') === JSON.stringify(b ?? '')

/**
 * Somebody else saved the sample while the form was open. Fields nobody touched here take the new value;
 * a field changed on both sides keeps what was typed, and is a conflict until the person chooses.
 * Returns { values, taken: [path], conflicts: [{ path, mine, theirs }] }.
 */
export function mergeSample(base, mine, theirs) {
  let values = mine
  const taken = []
  const conflicts = []
  for (const path of new Set([...Object.keys(flat(base)), ...Object.keys(flat(theirs))])) {
    const [before, here, there] = [base, mine, theirs].map((v) => read(v, path))
    if (equal(before, there) || equal(here, there)) continue
    if (equal(before, here)) {
      values = write(values, path, there)
      taken.push(path)
    } else conflicts.push({ path, mine: here, theirs: there })
  }
  return { values, taken, conflicts }
}
