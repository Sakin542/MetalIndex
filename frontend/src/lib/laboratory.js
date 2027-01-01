// Words and links of the laboratories. What is allowed, the API decides: it sends `can` and `next` with every record.
import { SAMPLE_TYPES, labelOf } from './research.js'

export const LABS = '/dashboard/laboratories'
export const labPath = (id, tab) => `${LABS}/${id}${tab ? `?tab=${tab}` : ''}`
export const instrumentPath = (id) => `${LABS}/instruments/${id}`
/** The version of a laboratory, and the published document it can be based on. */
export const methodPath = (id) => `${LABS}/methods/${id}`
export const publishedPath = (id) => `${LABS}/catalogue/${id}`
export const reportPath = (id) => `${LABS}/reports/${id}`

export const LAB_TYPES = [['internal', 'Internal'], ['external', 'External'], ['university', 'University'], ['government', 'Government'], ['private', 'Private']]
export const LAB_STATES = [['draft', 'Draft'], ['active', 'Active'], ['suspended', 'Suspended'], ['archived', 'Archived']]
export const LAB_MOVES = { draft: 'Back to draft', active: 'Make active', suspended: 'Suspend', archived: 'Archive' }
export const LAB_ROLES = [['manager', 'Manager'], ['analyst', 'Analyst'], ['quality', 'Quality'], ['read_only', 'Read only']]
export const CONTACTS = [['samples', 'Samples'], ['reports', 'Reports'], ['quality', 'Quality']]
export const INSTRUMENT_STATES = [['available', 'Available'], ['in_use', 'In use'], ['maintenance', 'Maintenance'], ['out_of_service', 'Out of service'], ['retired', 'Retired']]
/** Suggestions. Any other type can be typed. */
export const INSTRUMENT_TYPES = ['ICP-MS', 'ICP-OES', 'Flame AAS', 'Graphite furnace AAS', 'Mercury analyzer', 'XRF', 'Ion chromatograph', 'UV-VIS spectrophotometer', 'Balance', 'pH meter']
export const LOG_KINDS = [['use', 'Use'], ['calibration', 'Calibration'], ['maintenance', 'Maintenance'], ['fault', 'Fault'], ['repair', 'Repair'], ['state', 'State']]
export const WRITTEN_KINDS = LOG_KINDS.filter(([kind]) => ['use', 'fault', 'repair'].includes(kind))
export const METHOD_KINDS = [['measurement', 'Measurement'], ['preparation', 'Preparation']]
export const FRACTIONS = [['total', 'Total'], ['dissolved', 'Dissolved']]
export const VERSION_STATES = [['draft', 'Draft'], ['in_review', 'In review'], ['approved', 'Approved'], ['replaced', 'Replaced']]
export const WORK = [['prepare', 'Prepare'], ['analyse', 'Analyse'], ['review', 'Review'], ['authorize', 'Authorize reports']]
export const AUTHORIZATION_STATES = [['valid', 'Valid'], ['later', 'Starts later'], ['ended', 'Ended']]
export const ACCREDITATION_STATES = [['valid', 'Valid'], ['ends_soon', 'Ends soon'], ['expired', 'Expired'], ['suspended', 'Suspended'], ['withdrawn', 'Withdrawn'], ['not_checked', 'Not checked']]
export const CHECK_RESULTS = [['valid', 'Valid'], ['suspended', 'Suspended'], ['withdrawn', 'Withdrawn'], ['not_found', 'Not found on the page']]
export const REPORT_STATES = [['draft', 'Draft'], ['received', 'Received'], ['in_review', 'In review'], ['accepted', 'Accepted'], ['questioned', 'Questioned'], ['replaced', 'Replaced'], ['withdrawn', 'Withdrawn']]
export const ANSWERS = [['present', 'Present'], ['missing', 'Missing'], ['not_applicable', 'Not applicable']]
export const OFFERED_TYPES = ['groundwater', 'surface_water', 'soil', 'sediment'].map((type) => [type, labelOf(SAMPLE_TYPES, type)])
export const isSolid = (type) => ['soil', 'sediment'].includes(type)
/** Units of a concentration by what is measured. */
export const unitsFor = (type) => (isSolid(type) ? ['mg/kg', 'ug/kg', 'ug/g'] : ['mg/L', 'ug/L', 'ng/L', 'umol/L'])
export const typesText = (types) => (types ?? []).map((type) => labelOf(SAMPLE_TYPES, type)).join(', ')

/** 'YYYY-MM-DD' + days. Only for showing; the server decides what is late. */
export const daysBetween = (from, to) => Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86400000)
export function dueText(day, today) {
  const left = daysBetween(today, day)
  if (left === 0) return 'today'
  return left < 0 ? `${-left} ${left === -1 ? 'day' : 'days'} late` : `in ${left} ${left === 1 ? 'day' : 'days'}`
}

const HEAD = ['name', 'name_bn', 'laboratory_code', 'type', 'registration_number', 'address', 'city', 'country', 'latitude', 'longitude', 'phone', 'email', 'website', 'timezone', 'opening_hours', 'delivery_instructions']
/** The profile as flat fields, so two versions of it can be compared field by field. */
export const profileForm = (l = {}) => ({
  ...Object.fromEntries(HEAD.map((key) => [key, l[key] ?? ''])), sample_types: l.sample_types ?? [],
  ...Object.fromEntries(CONTACTS.flatMap(([kind]) => ['name', 'email', 'phone'].map((key) => [`contact_${kind}_${key}`, l.contacts?.[kind]?.[key] ?? '']))),
})
const text = (value) => (typeof value === 'string' ? value.trim() || null : value)
export function profileBody(form) {
  const body = Object.fromEntries(HEAD.map((key) => [key, text(form[key])]))
  body.sample_types = form.sample_types
  body.contacts = {}
  for (const [kind] of CONTACTS) {
    const contact = Object.fromEntries(['name', 'email', 'phone'].map((key) => [key, text(form[`contact_${kind}_${key}`])]))
    body.contacts[kind] = Object.values(contact).some(Boolean) ? contact : null
  }
  if (!body.laboratory_code) delete body.laboratory_code // a new one gets a code from the API
  return body
}
export const PROFILE_LABELS = {
  name: 'Official name', name_bn: 'Bangla name', laboratory_code: 'Short code', type: 'Type', registration_number: 'Registration number', address: 'Address', city: 'City', country: 'Country', latitude: 'Latitude', longitude: 'Longitude', phone: 'Phone', email: 'Email',
  website: 'Website', timezone: 'Time zone', opening_hours: 'Opening hours', delivery_instructions: 'Delivery instructions', sample_types: 'Sample types accepted',
  ...Object.fromEntries(CONTACTS.flatMap(([kind, label]) => [['name', 'name'], ['email', 'email'], ['phone', 'phone']].map(([key, word]) => [`contact_${kind}_${key}`, `Contact for ${label.toLowerCase()}: ${word}`]))),
}

const NUMBERS = ['detection_limit', 'quantification_limit', 'range_min', 'range_max']
const PERCENT = ['recovery_percent', 'precision_percent', 'uncertainty_percent']
const ROW = ['heavy_metal_id', 'sample_type', 'instrument_id', 'unit', 'basis', ...NUMBERS, ...PERCENT, 'determined_on', 'determined_how', 'document']
export const newPerformance = (metal, type) => ({ ...Object.fromEntries(ROW.map((key) => [key, ''])), heavy_metal_id: metal ?? '', sample_type: type ?? '', unit: type ? unitsFor(type)[0] : '', basis: isSolid(type) ? 'dry' : '' })
/** basis is only known for soil and sediment. Numbers stay text until the API reads them, so no digit is lost. */
export const performanceBody = (rows) => rows.map((row) => Object.fromEntries(ROW.map((key) => [key, key === 'basis' && !isSolid(row.sample_type) ? null : row[key] === '' ? null : row[key]])))
export const performanceForm = (p) => ({ ...Object.fromEntries(ROW.map((key) => [key, p[key] ?? ''])), instrument_id: p.instrument?.id ?? '' })
export const NUMBER_FIELDS = [['detection_limit', 'Detection limit'], ['quantification_limit', 'Quantification limit'], ['range_min', 'Range from'], ['range_max', 'Range to']]
export const PERCENT_FIELDS = [['recovery_percent', 'Recovery (%)'], ['precision_percent', 'Precision (%)'], ['uncertainty_percent', 'Uncertainty (%)']]
