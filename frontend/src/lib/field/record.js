// The field record of a visit as the text that is signed. backend/app/Support/Field/FieldText.php writes exactly
// the same text; FIELD.md describes it. Both are tested with backend/tests/Fixtures/field-package.json.
export const FORMAT = 'metalindex-field-record/1'

/** "12.5", never "12.500" or "-0". Halves are rounded away from zero, like in the database. */
export function number(value, decimals) {
  if (value === null || value === undefined || value === '') return null
  const size = Math.abs(Number(value))
  const text = size < 1e-6 || size >= 1e15 ? size.toFixed(decimals) : Number(`${Math.round(`${size}e${decimals}`)}e-${decimals}`).toFixed(decimals)
  const short = text.includes('.') ? text.replace(/0+$/, '').replace(/\.$/, '') : text
  return Number(value) < 0 && short !== '0' ? `-${short}` : short
}

/** Without control characters and marks that turn the direction of text around. */
export function clean(text) {
  if (text === null || text === undefined) return null
  // eslint-disable-next-line no-control-regex
  const plain = String(text).replace(/\r\n?/g, '\n').replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F\u202A-\u202E\u2066-\u2069\uFEFF]/g, '').replace(/^[ \t\n]+|[ \t\n]+$/g, '')
  return plain === '' ? null : plain
}

const moment = (iso) => (iso ? new Date(iso).toISOString().replace(/\.\d+Z$/, 'Z') : null)
const yes = (value) => (value === null || value === undefined ? null : value ? 'yes' : 'no')

function plain(value) {
  if (Array.isArray(value)) return value.map(plain)
  if (value && typeof value === 'object') return Object.fromEntries(Object.keys(value).sort().map((key) => [key, plain(value[key])]))
  if (typeof value === 'boolean') return value ? 'yes' : 'no'
  return clean(/^-?\d+(\.\d+)?$/.test(String(value)) ? number(value, 6) : value)
}
const json = (value) => (Object.keys(value ?? {}).length ? JSON.stringify(plain(value)) : null)
const line = (row) => JSON.stringify(row.map((value) => (value === null || value === undefined ? null : clean(value))))
const sorted = (rows) => rows.map((row) => [row.slice(1, 3).map((v) => v ?? '').join('|'), row]).sort(([a], [b]) => (a < b ? -1 : a > b ? 1 : 0)).map(([, row]) => row)

const sampleRow = (s) => [
  'sample', s.ref, ['planned', 'cancelled'].includes(s.status) ? s.status : 'collected', s.sampling_site?.ref, s.sample_type, s.qc_kind, s.related?.find((r) => r.relation === 'original')?.ref, s.field_code, s.unplanned_reason,
  s.collection_date, s.collection_time, s.collected_timezone, s.time_unknown_reason, s.collector?.id, json((s.team ?? []).map((m) => m.id).sort((a, b) => a - b)),
  number(s.depth_top, 3), number(s.depth_bottom, 3), s.depth_unit, s.depth_reference,
  number(s.latitude, 7), number(s.longitude, 7), number(s.gps_accuracy, 2), number(s.gps_altitude, 2), s.gps_source, moment(s.gps_captured_at),
  s.collection_kind, s.composite_count, json(s.composite_parts), yes(s.is_filtered), s.filtered_where, number(s.filter_pore_um, 3),
  s.collection_method, s.weather, s.notes, json(s.details), json(s.field_reasons),
]
const containerRow = (s, c) => [
  'container', s.ref, c.ref, c.type, number(c.amount, 3), c.unit, c.purpose, c.condition, c.storage_place, c.preservation_method, c.preservation_chemical,
  c.preservation_amount, number(c.preservation_ph, 2), number(c.storage_temperature, 2), moment(c.preserved_at), c.preserved_by, c.exception_reason,
]

/** record: the field record as the API gives it, with what is still only on this phone. */
export function recordText({ visit, sites, samples, notes, photos }) {
  const about = (x) => {
    const [list, id, name] = x.sample_id ? [samples, x.sample_id, 'sample'] : [sites, x.site_id, 'site']
    return id ? `${name} ${list.find((r) => r.id === id)?.ref ?? `#${id}`}` : 'visit'
  }
  return [FORMAT, ...[
    ['visit', visit.id, visit.revision, visit.start_date, visit.end_date, moment(visit.started_at), moment(visit.finished_at), json(visit.field_reasons)],
    ['team', ...visit.team.map((m) => m.id).sort((a, b) => a - b)],
    ...sorted(sites.filter((s) => s.proposed).map((s) => ['proposed_site', s.ref, s.site_name, s.site_type, number(s.latitude, 7), number(s.longitude, 7), number(s.accuracy, 2), s.proposed.reason])),
    ...sorted(sites.filter((s) => s.progress.changed_at).map((s) => ['site', s.ref, s.progress.status, s.progress.reason])),
    ...sorted(samples.map(sampleRow)),
    ...sorted(samples.flatMap((s) => s.containers.map((c) => containerRow(s, c)))),
    ...sorted(samples.flatMap((s) => s.readings.map((r) => ['reading', s.ref, r.parameter, number(r.value, 4), r.unit, r.instrument, moment(r.measured_at)]))),
    ...sorted(notes.filter((n) => n.kind === 'note').map((n) => ['note', n.uuid, about(n), n.user.id, moment(n.written_at), n.mark, json(n.choices), n.body])),
    ...sorted(photos.map((p) => ['photo', p.uuid, about(p), p.category, p.source, moment(p.captured_at), number(p.latitude, 7), number(p.longitude, 7), number(p.gps_accuracy, 2), p.caption, p.sha256])),
  ].map(line)].join('\n')
}

export async function sha256(data) {
  const bytes = typeof data === 'string' ? new TextEncoder().encode(data) : data
  return [...new Uint8Array(await crypto.subtle.digest('SHA-256', bytes))].map((b) => b.toString(16).padStart(2, '0')).join('')
}
