// What is wrong with a sample or a visit, without a connection. The server has the same rules in SampleRules,
// SampleChecks and FieldChecks, and decides in the end. Both are tested with backend/tests/Fixtures/field-rules.json.
import { parseCoordinate } from '../coordinates.js'
import { distanceKm } from '../geo.js'
import { fromZoned, toZoned } from '../zones.js'

/** Clocks of phones and servers are never exactly the same. */
const TOLERANCE_MS = 5 * 60000
const HOLDING = ['collected', 'stored', 'sent_to_laboratory', 'received']
const NUMBER = /^[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?$/i

const none = (value) => value === null || value === undefined || value === ''
const words = (value) => String(value).replaceAll('_', ' ')
const isNumber = (value) => (typeof value === 'number' ? Number.isFinite(value) : typeof value === 'string' && NUMBER.test(value.trim()))
const isDay = (value) => /^\d{4}-\d\d-\d\d$/.test(value) && !Number.isNaN(Date.parse(value)) && new Date(value).toISOString().startsWith(value)

export function isZone(zone) {
  try {
    return !!new Intl.DateTimeFormat('en', { timeZone: zone })
  } catch {
    return false
  }
}

const text = (max) => (value) => (String(value).length > max ? `Write ${max} characters at most.` : null)
const oneOf = (list) => (value) => (list.includes(value) ? null : 'Choose one of the list.')
const between = (min, max, decimals) => (value) => {
  if (!isNumber(value)) return 'This is not a number.'
  if (Number(value) < min || Number(value) > max) return `Enter a number between ${min} and ${max}.`
  return decimals !== undefined && !new RegExp(`^[+-]?\\d*(\\.\\d{0,${decimals}})?$`).test(String(value).trim()) ? `Write ${decimals} decimals at most.` : null
}
const moment = (now) => (value) => {
  const at = Date.parse(value)
  return Number.isNaN(at) ? 'This is not a date and time.' : at > now + TOLERANCE_MS ? 'This time is in the future.' : null
}

/** What may be written in each field. field => message */
function formatErrors(body, view, type, now) {
  const { options } = view
  const errors = {}
  const check = (key, value, rule) => { if (!none(value)) { const wrong = rule(value); if (wrong) errors[key] = wrong } }
  const day = (value) => (isDay(value) && value > '1950-01-01' && value < '2100-01-01' ? null : 'This is not a date.')
  const clock = (value) => (/^([01]\d|2[0-3]):[0-5]\d$/.test(value) ? null : 'Write the time like 14:05.')

  if (none(body.sampling_site_id)) errors.sampling_site_id = 'Choose the sampling site.'
  if (none(body.sample_type)) errors.sample_type = 'Choose the sample type. For water, choose Groundwater or Surface Water.'
  else if (!type) errors.sample_type = 'Choose one of the list.'
  for (const [key, max] of [['field_code', 50], ['collection_method', 255], ['weather', 255], ['notes', 5000], ['time_unknown_reason', 255], ['unplanned_reason', 500]]) check(key, body[key], text(max))
  check('collection_kind', body.collection_kind, oneOf(['grab', 'composite']))
  check('composite_count', body.composite_count, (v) => (/^\d+$/.test(v) && v >= 2 && v <= 1000 ? null : 'A composite sample has at least 2 sub-samples.'))
  if ((body.composite_parts ?? []).length > 50) errors.composite_parts = 'List 50 sub-samples at most.'
  else if ((body.composite_parts ?? []).some((part) => part.length > 100)) errors.composite_parts = 'Write 100 characters at most for each.'
  check('qc_kind', body.qc_kind, oneOf(options.qc_kinds.map((k) => k.value)))
  check('collection_date', body.collection_date, day)
  check('collection_time', body.collection_time, clock)
  check('collected_timezone', body.collected_timezone, (v) => (isZone(v) ? null : 'Choose a time zone.'))
  check('filtered_where', body.filtered_where, oneOf(options.filtered_where))
  check('filter_pore_um', body.filter_pore_um, between(0.001, 100))
  for (const key of ['depth_top', 'depth_bottom']) check(key, body[key], between(0, 1000000, 3))
  check('depth_unit', body.depth_unit, oneOf(['cm', 'm']))
  check('depth_reference', body.depth_reference, oneOf(options.depth_references.map((r) => r.value)))
  for (const [key, other, limit] of [['latitude', 'longitude', 90], ['longitude', 'latitude', 180]]) {
    if (none(body[key]) && !none(body[other])) errors[key] = `Enter the ${key} too.`
    check(key, body[key], () => (body.place[key] === null ? `This ${key} cannot be read.` : Math.abs(body.place[key]) > limit ? `The ${key} is between -${limit} and ${limit}.` : null))
  }
  check('gps_accuracy', body.gps_accuracy, between(0, 100000))
  check('gps_altitude', body.gps_altitude, between(-500, 9000))
  check('gps_captured_at', body.gps_captured_at, moment(now))

  for (const field of type?.fields ?? []) {
    check(`details.${field.key}`, body.details?.[field.key], { choice: oneOf(field.options), number: between(0, field.max), yes_no: (v) => (typeof v === 'boolean' ? null : 'Choose yes or no.'), text: text(255) }[field.kind])
  }

  const containers = body.containers ?? []
  if (containers.length > options.max_containers) errors.containers = `A sample can have ${options.max_containers} containers at most.`
  containers.forEach((c, i) => {
    const its = (key, rule) => check(`containers.${i}.${key}`, c[key], rule)
    if (none(c.type)) errors[`containers.${i}.type`] = 'Choose the type of the container.'
    its('type', oneOf(options.containers))
    its('amount', between(0, 1000000, 3))
    its('unit', oneOf(options.units))
    its('condition', oneOf(options.conditions))
    its('preservation_method', oneOf(options.preservations))
    for (const [key, max] of [['purpose', 255], ['storage_place', 255], ['preservation_chemical', 100], ['preservation_amount', 50], ['exception_reason', 500]]) its(key, text(max))
    its('preservation_ph', between(0, 14))
    its('storage_temperature', between(-200, 60))
    its('preserved_at', moment(now))
  })
  for (const r of body.readings ?? []) {
    const key = `readings.${r.parameter}`
    if (none(r.value)) errors[key] = 'Enter the value.'
    else if (!isNumber(r.value)) errors[key] = 'This is not a number.'
    else if (none(r.unit)) errors[key] = 'Choose the unit.'
    check(key, r.instrument, text(100))
    check(key, r.measured_at, moment(now))
  }
  return errors
}

const metres = (value, unit) => Number((Number(value) / (unit === 'cm' ? 100 : 1)).toFixed(4))

function timeErrors(body, zone, now) {
  if (none(body.collection_date)) return { collection_date: none(body.collection_time) ? null : 'Enter the sampling date too.' }
  if (none(body.collection_time)) return { collection_date: body.collection_date > toZoned(new Date(now).toISOString(), zone).slice(0, 10) ? 'The sampling date is in the future.' : null }
  const local = `${body.collection_date}T${body.collection_time}`
  const at = fromZoned(local, zone)
  return { collection_time: Date.parse(at) > now + TOLERANCE_MS ? 'The sampling time is in the future.' : toZoned(at, zone) !== local ? 'On this day the clock did not show this time in the time zone.' : null }
}

function depthErrors({ depth_top: top, depth_bottom: bottom, depth_unit: unit, depth_reference: reference }, type) {
  if (none(top) && none(bottom)) return {}
  return {
    depth_top: none(top) ? 'Enter the top depth too.' : metres(top, unit) > 12000 ? 'A depth can be 12,000 m at most.' : null,
    depth_unit: none(unit) ? 'Choose cm or m.' : null,
    depth_bottom: !none(top) && !none(bottom) && Number(bottom) < Number(top) ? 'The bottom cannot be above the top.' : null,
    depth_reference: none(reference) || type.depth_references.includes(reference) ? null : 'A depth of this sample type is not measured from there.',
  }
}

/** What does not fit together, and what a collected sample cannot be without. field => message */
function sampleErrors(body, view, type, { now, ref, planned }) {
  const { options } = view
  const blank = options.qc_kinds.find((k) => k.value === body.qc_kind)?.blank
  const zone = body.collected_timezone || view.settings.timezone
  const original = body.qc_kind === 'field_duplicate' ? view.samples.find((s) => s.ref === body.original_sample_id) : null
  const members = options.members.map((m) => m.id)
  const readings = body.readings ?? []
  const errors = {
    ...(planned ? {} : {
      collection_date: none(body.collection_date) ? 'Enter the sampling date.' : null,
      collection_time: !none(body.collection_date) && none(body.collection_time) && none(body.time_unknown_reason) ? 'Enter the sampling time, or say why it is unknown.' : null,
      collected_by: none(body.collected_by) ? 'Choose who took the sample.' : null,
      depth_top: none(body.depth_top) && !blank && type.needs_depth ? 'Enter the depth.' : null,
      containers: body.containers?.length ? null : 'Add at least one container.',
    }),
    sample_type: type.offered ? null : 'Choose Groundwater, Surface Water, Soil or Sediment.',
    sampling_site_id: view.sites.some((s) => s.ref === body.sampling_site_id) ? null : 'This site is not in the visit.',
    latitude: body.place.latitude === 0 && body.place.longitude === 0 ? '0, 0 is not the place of a sample. Capture the position again, or type it.' : null,
    'details.purge_minutes': body.details?.purged && none(body.details.purge_minutes) && none(body.details.purge_volume_l) ? 'Enter the purging time or the purged volume.' : null,
    composite_count: body.collection_kind === 'composite' && none(body.composite_count) && (body.composite_parts ?? []).length < 2 ? 'Say how many sub-samples it has, or list them.' : null,
    original_sample_id: body.qc_kind !== 'field_duplicate' ? null : !original ? 'Choose the sample this is a duplicate of.' : original.ref === ref ? 'A sample cannot be a duplicate of itself.'
      : original.qc_kind !== 'normal' ? 'The original must be a normal sample.' : original.sample_type !== body.sample_type ? 'A duplicate has the same type as its original.' : null,
  }
  if (!none(body.collected_by) && !members.includes(Number(body.collected_by)) && !body.saved) errors.collected_by = 'Choose members of this project.'
  if ((body.team ?? []).some((id) => !members.includes(Number(id))) && !body.saved) errors.team = 'Choose members of this project.'
  for (const [key, message] of Object.entries({ ...timeErrors(body, zone, now), ...depthErrors(body, type) })) if (message) errors[key] = message
  if (readings.length && !type.water) errors.readings = 'Field readings are only for water samples.'
  else for (const r of readings) {
    const { label, units } = options.readings.find((p) => p.value === r.parameter)
    const [low, high] = units[r.unit]?.possible ?? []
    if (low === undefined) errors[`readings.${r.parameter}`] = `Choose ${Object.keys(units).join(' or ')}.`
    else if (Number(r.value) < low || Number(r.value) > high) errors[`readings.${r.parameter}`] = `${label} is between ${low} and ${withUnit(high, r.unit)}.`
  }
  return Object.fromEntries(Object.entries(errors).filter(([, message]) => message))
}

const withUnit = (value, unit) => (unit === 'pH' ? `${value}` : `${value} ${unit}`)

/** Whether a depth is the planned one. */
function fits(body, planned, type) {
  const [top, bottom] = [metres(body.depth_top, body.depth_unit), none(body.depth_bottom) ? null : metres(body.depth_bottom, body.depth_unit)]
  if (planned.measured_from !== (body.depth_reference || type.depth_references[0])) return false
  return bottom === null ? top >= planned.min_m - 0.0005 && top <= planned.max_m + 0.0005 : Math.abs(top - planned.min_m) < 0.0005 && Math.abs(bottom - planned.max_m) < 0.0005
}

/** What does not fit any rule for this type, in words; null when it fits one or there is none. */
export function containerProblem(container, rules = []) {
  let first = null
  for (const rule of rules) {
    const problems = [
      rule.containers?.length && !rule.containers.includes(container.type) && `container: ${rule.containers.map(words).join(' or ')}`,
      rule.preservation_method && container.preservation_method !== rule.preservation_method && `preservation: ${words(rule.preservation_method)}`,
      !none(rule.max_ph) && !none(container.preservation_ph) && Number(container.preservation_ph) > rule.max_ph && `pH at most ${rule.max_ph}`,
      !none(rule.max_temperature) && !none(container.storage_temperature) && Number(container.storage_temperature) > rule.max_temperature && `storage at ${rule.max_temperature} °C at most`,
    ].filter(Boolean)
    if (!problems.length) return null
    first ??= `The rule for ${rule.metal ?? 'metals'} asks for ${problems.join(', ')} (${rule.source}).`
  }
  return first
}

// Up to 5,000 field IDs of the project: put in small letters once for each package.
const lowered = new WeakMap()
function codesOf(view) {
  if (!lowered.has(view.field_codes)) lowered.set(view.field_codes, new Map(Object.entries(view.field_codes).map(([code, sample]) => [code.toLowerCase(), sample])))
  return lowered.get(view.field_codes)
}

/** Metres between a position and the planned site. */
export const distanceM = (place, site) => Math.round(distanceKm([{ lat: place.latitude, lng: place.longitude }, { lat: site.latitude, lng: site.longitude }]) * 1000)

/**
 * One sample as it is sent. ref: what the phone calls it. planned: it was not collected yet.
 * partial: also the warnings of what is already right, while something else is still missing.
 * Returns [{ rule, level: 'error' | 'warning' | 'info', field, message, reason }].
 */
export function checkSample(values, view, { now = Date.now(), ref = null, planned = false, status = 'collected', partial = false } = {}) {
  const { options, settings, visit, project } = view
  const place = Object.fromEntries(['latitude', 'longitude'].map((axis) => [axis, none(values[axis]) ? null : typeof values[axis] === 'number' ? values[axis] : parseCoordinate(values[axis], axis)]))
  const body = { ...values, place }
  const type = options.types.find((t) => t.value === body.sample_type)
  const rows = []
  const add = (rule, level, field, message, reason) => rows.push({ rule, level, field, message, reason: reason ?? body.field_reasons?.[rule] ?? null })
  let errors = formatErrors(body, view, type, now)
  if (!Object.keys(errors).length) errors = sampleErrors(body, view, type, { now, ref, planned })
  for (const [field, message] of Object.entries(errors)) add('invalid', 'error', field, message)
  if (planned || (rows.length && (!partial || !type || !view.sites.some((s) => s.ref === body.sampling_site_id)))) return rows

  const site = view.sites.find((s) => s.ref === body.sampling_site_id)
  const { blank } = options.qc_kinds.find((k) => k.value === (body.qc_kind ?? 'normal'))
  const day = body.collection_date
  if (!none(body.field_code)) {
    const code = body.field_code.toLowerCase()
    const same = view.samples.find((s) => s.ref !== ref && s.field_code?.toLowerCase() === code)
    const other = same ? same.sample_code ?? 'another sample on this phone' : codesOf(view).get(code)
    if (other) add('duplicate_field_code', 'warning', 'field_code', `The field ID ${body.field_code} is already used by ${other}.`)
  }
  if (day < visit.start_date || day > visit.end_date) add('outside_visit', 'warning', 'collection_date', `The day of the sample is outside the visit (${visit.start_date} to ${visit.end_date}).`)
  if ((project.start_date && day < project.start_date) || (project.end_date && day > project.end_date)) add('outside_project', 'warning', 'collection_date', 'This day is outside the time of the project.')
  if (place.latitude !== null) {
    const distance = distanceM(place, site)
    if (distance > settings.gps_warning_m) add('far_from_site', 'warning', 'latitude', `This place is ${distance} m from the site. The site is not moved.`)
    if (settings.gps_accuracy_m && !none(body.gps_accuracy) && Number(body.gps_accuracy) > settings.gps_accuracy_m) add('poor_accuracy', 'warning', 'gps_accuracy', `The accuracy is ${Math.round(body.gps_accuracy)} m. Your organization asks for ${settings.gps_accuracy_m} m or better.`)
  }
  if (!none(body.depth_top) && site.depths.length && !site.depths.some((d) => fits(body, d, type))) add('other_depth', 'warning', 'depth_top', `The site plans another depth: ${site.planned_depths}.`)
  if (type.water && none(body.is_filtered)) add('filter_unknown', 'info', 'is_filtered', 'Say whether the water was filtered. Without it nobody knows if a result is dissolved or total metal.')
  for (const { parameter, value, unit } of body.readings ?? []) {
    const { label, units } = options.readings.find((p) => p.value === parameter)
    const [low, high] = settings.reading_limits?.[parameter]?.[unit] ?? units[unit]?.likely ?? []
    if (Number(value) < low || Number(value) > high) add(`unusual_${parameter}`, 'warning', `readings.${parameter}`, `${label} ${withUnit(Number(value), unit)} is unusual. Check it again.`)
  }
  body.containers.forEach((c, i) => {
    const problem = containerProblem(c, options.rules[body.sample_type])
    if (problem) add(`wrong_container_${i + 1}`, 'warning', `containers.${i}.exception_reason`, problem, c.exception_reason)
  })
  if (place.latitude === null) { if (!blank) add('no_position', 'warning', 'latitude', 'No position was captured.') }
  else if (['manual', 'map'].includes(body.gps_source)) add('position_not_gps', 'warning', 'latitude', body.gps_source === 'manual' ? 'The position was typed by hand, not measured by GPS.' : 'The position was set on the map, not measured by GPS.')
  if (!blank) {
    const metals = HOLDING.includes(status) ? options.holding_not_set[body.sample_type] ?? [] : []
    if (metals.length || !(options.rules[body.sample_type] ?? []).some((r) => r.holding_hours !== null)) add('holding_not_set', 'info', null, `Holding time not set${metals.length ? ` for ${metals.join(', ')}` : ''}.`)
  }
  return partial ? rows.filter((r) => r.level === 'error' || !errors[r.field]) : rows
}

/** A sample of the field record in the words in which it is sent. */
export const bodyOf = (s) => ({
  ...s, sampling_site_id: s.sampling_site?.ref, original_sample_id: s.related?.find((r) => r.relation === 'original')?.ref ?? null, collected_by: s.collector?.id ?? null, team: (s.team ?? []).map((m) => m.id),
  saved: true, // somebody may have left the project since
})

/** The next place of the plan at this site that has no sample yet; null when another one is not planned. */
export function freePoint(view, siteRef, ref = null) {
  const site = view.sites.find((s) => s.ref === siteRef)
  return view.points.find((p) => p.sampling_site_id === site?.id && !view.samples.some((s) => s.ref !== ref && s.point_id === p.id && s.status !== 'cancelled')) ?? null
}

/** The whole visit. ref: "visit", or what the phone calls the sample or site. */
export function checkVisit(view, { now = Date.now() } = {}) {
  const { visit, sites, photos } = view
  const samples = view.samples.filter((s) => s.status !== 'cancelled')
  const given = visit.field_reasons ?? {}
  const needed = visit.requirements.photos ?? []
  const rows = []
  const add = ({ rule, level, message, field = null, reason }, { sample, site } = {}) => {
    const ref = (sample ?? site)?.ref ?? 'visit'
    rows.push({ rule, level, field, message, reason: reason ?? given[`${rule}@${ref}`] ?? null, ref, sample_id: sample?.id ?? null, site_id: site?.id ?? null })
  }
  const label = (category) => view.photo_categories.find((c) => c.value === category).label.toLowerCase()
  const photo = (category, start) => ({ rule: `photo_missing_${category}`, level: 'warning', field: 'photos', message: `${start} asks for a photo of this kind: ${label(category)}.` })

  for (const site of sites) {
    const name = `${site.site_code} ${site.site_name}`
    if (!['done', 'skipped'].includes(site.progress.status)) add({ rule: 'site_open', level: 'error', message: `${name}: mark the site as done, or skip it with a reason.` }, { site })
    if (site.site_status === 'proposed') add({ rule: 'site_proposed', level: 'info', message: `${name} waits for the approval of a Project Manager.` }, { site })
    if (site.progress.status !== 'done') continue
    if (!samples.some((s) => s.sampling_site?.ref === site.ref)) add({ rule: 'site_without_sample', level: 'warning', message: `${name} has no sample.` }, { site })
    for (const category of needed.filter((c) => OF_SITE.includes(c))) if (!photos.some((p) => p.category === category && p.site_id === site.id)) add(photo(category, `${name}: the plan`), { site })
  }
  for (const sample of samples) {
    const planned = sample.status === 'planned'
    for (const row of checkSample(bodyOf(sample), view, { now, ref: sample.ref, planned, status: sample.status })) add(row, { sample })
    if (planned) {
      const site = sites.find((s) => s.ref === sample.sampling_site?.ref)
      if (site?.progress.status !== 'skipped') add({ rule: 'sample_not_collected', level: 'warning', message: 'This planned sample was not collected.', reason: sample.field_reasons?.sample_not_collected }, { sample })
      continue
    }
    for (const category of needed.filter((c) => OF_SAMPLE.includes(c))) if (!photos.some((p) => p.category === category && p.sample_id === sample.id)) add({ ...photo(category, 'The plan'), reason: sample.field_reasons?.[`photo_missing_${category}`] }, { sample })
  }
  for (const category of needed.filter((c) => !OF_SITE.includes(c) && !OF_SAMPLE.includes(c))) if (!photos.some((p) => p.category === category)) add(photo(category, 'The plan'))
  for (const [kind, count] of Object.entries(visit.requirements.qc ?? {})) {
    const found = samples.filter((s) => s.qc_kind === kind && s.status !== 'planned').length
    if (found < count) add({ rule: `qc_missing_${kind}`, level: 'warning', message: `${view.options.qc_kinds.find((k) => k.value === kind).label}: ${found} of ${count} collected.` })
  }
  // Only the server knows the clocks and the waiting records of the other phones.
  for (const p of view.problems) if (p.rule.startsWith('clock_wrong_') || (p.rule.startsWith('waiting_') && p.rule !== `waiting_${view.device_id}`)) add({ ...p, reason: undefined })
  if (visit.finished_at) {
    const signed = view.signatures.filter((s) => s.status === 'valid').map((s) => s.role)
    if (!signed.includes('collector')) add({ rule: 'signature_missing', level: 'info', message: 'The field record is not signed yet.' })
    if (view.settings.second_signature === 'required' && !signed.includes('leader') && !signed.includes('witness')) add({ rule: 'second_signature_missing', level: 'info', message: 'The second signature is missing.' })
  }
  return rows
}
const OF_SITE = ['site_overview', 'sampling_point']
const OF_SAMPLE = ['sample', 'label']

/** Every error, and every warning without a reason: they keep the visit from being finished. */
export const blocking = (rows) => rows.filter((r) => r.level === 'error' || (r.level === 'warning' && !r.reason?.trim()))
