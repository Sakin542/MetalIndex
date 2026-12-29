// The field record of a sample in words: the same on its page and on paper.
import { fmtNumber, fmtTime, labelOf } from '../../lib/research.js'
import { collectedOf, depthOf, fractionOf, nameOf, plannedOf, QC_KINDS, typeName, withUnit, zoneOf } from '../../lib/samples.js'
import { toZoned } from '../../lib/zones.js'

const clock = (iso, zone) => (iso ? toZoned(iso, zone).replace('T', ' ') : null)

export const summaryRows = (s) => [
  ['Project', `${s.project.name} (${s.project.project_code})`], ['Site', `${s.sampling_site.site_name} (${s.sampling_site.site_code})`], ['Type', typeName(s.sample_type)], ['QC kind', labelOf(QC_KINDS, s.qc_kind)], ['Field ID', s.field_code],
  fractionOf(s) && ['Filtered', [fractionOf(s), s.filtered_where && `in the ${s.filtered_where}`, s.filter_pore_um && `${s.filter_pore_um} µm`].filter(Boolean).join(', ')],
].filter(Boolean)

export const collectionRows = (s, p) => [
  ['Planned', plannedOf(s, p)], ['Collected', collectedOf(s, p)], ['Time zone', zoneOf(s)], s.time_unknown_reason && ['Why the time is unknown', s.time_unknown_reason], ['Entered', s.entered_at && fmtTime(s.entered_at, p)],
  ['Collector', s.collector?.name], ['Team', s.team.map((m) => m.name).join(', ')], ['Kind', s.collection_kind === 'composite' ? `Composite of ${s.composite_count ?? s.composite_parts.length}${s.composite_parts.length ? `: ${s.composite_parts.join(', ')}` : ''}` : 'Grab'],
  ['Method', s.collection_method], ['Weather', s.weather],
  s.latitude !== null && ['Position', `${s.latitude.toFixed(6)}, ${s.longitude.toFixed(6)}${s.gps_accuracy === null ? '' : `, accurate to ${fmtNumber(s.gps_accuracy, p)} m`}${s.site_distance_m === null ? '' : `, ${fmtNumber(s.site_distance_m, p)} m from the site`}`, true],
  s.received_at_lab_at && ['At the laboratory', fmtTime(s.received_at_lab_at, p)],
].filter(Boolean)

/** fields: of the type, from the options. */
export const typeRows = (s, fields, p) => fields.map((f) => {
  const value = s.details[f.key]
  return [f.label, value === undefined || value === null ? null : f.kind === 'yes_no' ? (value ? 'Yes' : 'No') : f.kind === 'choice' ? nameOf(value) : f.kind === 'number' ? `${fmtNumber(value, p)} ${f.unit}` : value]
})

export const depthText = (s, p) => {
  const depth = depthOf(s, p)
  if (!depth || s.depth_unit === 'm') return depth
  return `${depth} (${fmtNumber(s.depth_top_m, p)}${s.depth_bottom_m === null || s.depth_bottom_m === s.depth_top_m ? '' : `–${fmtNumber(s.depth_bottom_m, p)}`} m)`
}

export const containerCells = (c, s, p) => [
  String(c.number), nameOf(c.type), c.amount === null ? null : `${fmtNumber(c.amount, p)} ${c.unit}`, c.purpose,
  [c.preservation_method && nameOf(c.preservation_method), [c.preservation_chemical, c.preservation_amount].filter(Boolean).join(' '), c.preservation_ph !== null && `pH ${fmtNumber(c.preservation_ph, p)}`, c.storage_temperature !== null && `${fmtNumber(c.storage_temperature, p)} °C`, clock(c.preserved_at, s.collected_timezone), c.preserver].filter(Boolean).join(', '),
  [c.condition && nameOf(c.condition), c.storage_place].filter(Boolean).join(', '),
]
export const CONTAINER_HEADS = ['No.', 'Container', 'Amount', 'Purpose', 'Preservation', 'Condition and place']
export const readingCells = (r, s, p) => [withUnit(fmtNumber(r.value, p), r.unit), r.instrument, clock(r.measured_at, s.collected_timezone) ?? 'At the sampling time']
