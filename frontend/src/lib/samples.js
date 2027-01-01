// How samples are shown. Which types, fields, statuses and units exist comes from the API (GET /samples/options).
import { fmtDay, fmtNumber, labelOf, SAMPLE_TYPES } from './research.js'
import { humanize } from './access.js'

export const SAMPLES_HOME = '/dashboard/samples'
export const TYPES = [['water', 'Water, both kinds'], ['groundwater', 'Groundwater'], ['surface_water', 'Surface water'], ['soil', 'Soil'], ['sediment', 'Sediment']]
export const QC_KINDS = [['normal', 'Normal sample'], ['field_duplicate', 'Field duplicate'], ['field_blank', 'Field blank'], ['trip_blank', 'Trip blank'], ['equipment_blank', 'Equipment blank']]
export const HOLDING = [['ok', 'Enough time left'], ['soon', 'Ends soon'], ['over', 'Over'], ['none', 'Holding time not set']]
export const WAITING = 'collected,stored'
/** Everything that was really taken. */
export const TAKEN = 'collected,stored,sent_to_laboratory,received,in_analysis,completed,rejected,lost,damaged,disposed'
export const PROBLEMS = 'rejected,lost,damaged'
export const REFERENCES = [['ground', 'Below ground'], ['water', 'Below the water surface'], ['bed', 'Below the sediment surface']]
export const READINGS = [['ph', 'pH'], ['temperature', 'Temperature'], ['conductivity', 'Conductivity'], ['dissolved_oxygen', 'Dissolved oxygen'], ['redox', 'Redox potential'], ['turbidity', 'Turbidity']]
export const isBlank = (kind) => ['field_blank', 'trip_blank', 'equipment_blank'].includes(kind)

const NAMES = { hdpe_bottle: 'HDPE bottle', ldpe_bottle: 'LDPE bottle', pp_bottle: 'PP bottle', ptfe_bottle: 'PTFE bottle', air_dried: 'Air-dried', none: 'None' }
/** Text of a choice of the API, e.g. sandy_loam. */
export const nameOf = (value) => NAMES[value] ?? humanize(value)
export const choices = (values) => values.map((v) => [v, nameOf(v)])
export const typeName = (type) => labelOf(SAMPLE_TYPES, type)

/** pH has no unit to write. */
export const withUnit = (value, unit) => (unit === 'pH' ? String(value) : `${value} ${unit}`)

/** "10–30 cm below ground", in the unit it was typed in. */
export function depthOf(s, p) {
  if (s.depth_top === null || s.depth_top === undefined) return null
  const n = (v) => fmtNumber(v, p)
  const range = s.depth_bottom === null || Number(s.depth_bottom) === Number(s.depth_top) ? n(s.depth_top) : `${n(s.depth_top)}–${n(s.depth_bottom)}`
  return `${range} ${s.depth_unit}${s.depth_reference ? ` ${labelOf(REFERENCES, s.depth_reference).toLowerCase()}` : ''}`
}

/** The time at the place of sampling, never that of the reader. */
export function collectedOf(s, p) {
  if (!s.collection_date) return null
  return `${fmtDay(s.collection_date, p)}${s.collection_time ? `, ${s.collection_time}` : ', time unknown'}`
}
export const plannedOf = (s, p) => (s.planned_date ? `${fmtDay(s.planned_date, p)}${s.planned_time ? `, ${s.planned_time}` : ''}` : null)
export const zoneOf = (s) => (s.collected_timezone ? s.collected_timezone.replaceAll('_', ' ') : null)

/** Dissolved and total metal are different things, so a water sample always says which. */
export function fractionOf(s) {
  if (!['groundwater', 'surface_water', 'drinking_water', 'wastewater'].includes(s.sample_type)) return null
  return s.is_filtered === null ? 'Not said' : s.is_filtered ? 'Filtered (dissolved metal)' : 'Not filtered (total metal)'
}

const MINUTE = 60000
/** "3 d 4 h" */
export function spanOf(ms) {
  const minutes = Math.floor(Math.abs(ms) / MINUTE)
  const [days, hours, rest] = [Math.floor(minutes / 1440), Math.floor((minutes % 1440) / 60), minutes % 60]
  return days ? `${days} d ${hours} h` : hours ? `${hours} h ${rest} min` : `${rest} min`
}
/** What a preservation rule is for. A rule for all metals does not cover a form: chromium VI is kept in another way than total chromium. */
export const ruleMetal = (metal) => metal ?? 'All metals, without forms such as chromium VI'

/** What is left until a moment: { state: none, ok, soon or over, text } */
export function holdingOf(endsAt, now = Date.now(), warnHours = 48) {
  if (!endsAt) return { state: 'none', text: 'Holding time not set' }
  const left = new Date(endsAt) - now
  if (left <= 0) return { state: 'over', text: `Over since ${spanOf(left)}` }
  return { state: left <= warnHours * 60 * MINUTE ? 'soon' : 'ok', text: `${spanOf(left)} left` }
}

/** An ID for one save: pressing Save twice makes one sample. */
export const newKey = () => (crypto.randomUUID ? crypto.randomUUID() : Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('').replace(/(.{8})(.{4})(.{4})(.{4})/, '$1-$2-$3-$4-'))

const plural = (n) => `${n} ${n === 1 ? 'sample' : 'samples'}`
/** What "Prepare samples" did. created and existing are numbers. */
export function preparedText({ created, existing, without_site: noSite }) {
  return [
    created > 0 ? `${plural(created)} prepared.` : 'No new samples.', existing > 0 && `${plural(existing)} ${existing === 1 ? 'was' : 'were'} already there.`,
    noSite.length > 0 && `Without a sampling site, so left out: ${noSite.join(', ')}.`,
  ].filter(Boolean).join(' ')
}
