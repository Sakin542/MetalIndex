// The field record as it will be on the server once everything is sent: the package, and over it what is only on
// this phone. All rows look like those of the API (FieldRows). A record without an ID uses its UUID as ID.
import { fieldBody, seconds } from './form.js'
import { clean } from './record.js'
import { freePoint } from './rules.js'

/** The order in which records are sent, and put over the package. */
export const RANK = ['visit', 'site', 'site_status', 'sample', 'status', 'code', 'custody', 'note', 'photo', 'finish', 'signature']
export const inOrder = (records) => [...records].sort((a, b) => RANK.indexOf(a.kind) - RANK.indexOf(b.kind) || a.seq - b.seq)

const num = (value) => (value === null || value === undefined || value === '' ? null : Number(value))
const TEXT = ['field_code', 'collection_method', 'weather', 'notes', 'unplanned_reason', 'time_unknown_reason']

function sampleRow(record, view, me) {
  const old = view.samples.find((s) => s.ref === record.ref)
  const type = view.options.types.find((t) => t.value === record.form.sample_type)
  const body = fieldBody(record.form, type)
  const site = view.sites.find((s) => s.ref === body.sampling_site_id)
  const original = body.original_sample_id && view.samples.find((s) => s.ref === body.original_sample_id)
  const person = (id) => view.options.members.find((m) => m.id === id) ?? (id === me.id ? me : { id, name: null })
  const hasDepth = body.depth_top !== null || body.depth_bottom !== null
  let next = Math.max(0, ...(old?.containers ?? []).map((c) => c.number))
  const row = {
    ...(old ?? { id: record.ref, ref: record.ref, uuid: record.ref, version: null, sample_code: null, point_id: null, received_at: null, holding_ends_at: null, holding_not_set: [], can_update: true }),
    ...(record.answer?.sample_code ? { sample_code: record.answer.sample_code } : {}),
    status: old && old.status !== 'planned' ? old.status : 'collected',
    sampling_site: site ? { id: site.id, site_code: site.site_code, site_name: site.site_name, ref: site.ref } : null, sampling_visit: { id: view.visit.id },
    sample_type: body.sample_type, qc_kind: body.qc_kind ?? 'normal', related: original ? [{ relation: 'original', id: original.id, sample_code: original.sample_code, ref: original.ref }] : [],
    collection_kind: body.collection_kind, composite_count: num(body.composite_count), composite_parts: body.composite_parts,
    collection_date: body.collection_date, collection_time: body.collection_time, collected_timezone: body.collected_timezone ?? (body.collection_date ? view.settings.timezone : null),
    collector: body.collected_by ? person(Number(body.collected_by)) : null, team: (body.team ?? []).map((id) => person(Number(id))),
    details: body.details, is_filtered: body.is_filtered, filtered_where: body.is_filtered ? body.filtered_where : null, filter_pore_um: body.is_filtered ? num(body.filter_pore_um) : null,
    depth_top: num(body.depth_top), depth_bottom: num(body.depth_bottom), depth_unit: hasDepth ? body.depth_unit : null, depth_reference: hasDepth ? body.depth_reference ?? type?.depth_references[0] ?? null : null,
    latitude: body.latitude, longitude: body.longitude, gps_accuracy: num(body.gps_accuracy), gps_source: body.gps_source, gps_altitude: num(body.gps_altitude), gps_captured_at: body.gps_captured_at,
    field_reasons: body.field_reasons ?? {}, ...Object.fromEntries(TEXT.map((key) => [key, clean(body[key])])),
    containers: body.containers.map((c) => {
      const before = old?.containers.find((o) => o.ref === c.ref)
      return {
        ...(before ?? { id: c.ref, number: ++next, holder: null, code: null, last_location: null, last_condition: null, last_event_at: null, prints: 0 }),
        ...Object.fromEntries(Object.entries(c).map(([key, value]) => [key, typeof value === 'string' ? clean(value) : value])),
        amount: num(c.amount), preservation_ph: num(c.preservation_ph), storage_temperature: num(c.storage_temperature), preserved_by: num(c.preserved_by), preserved_at: seconds(c.preserved_at),
      }
    }),
    readings: (body.readings ?? []).map((r) => ({ ...r, value: num(r.value), instrument: clean(r.instrument), measured_at: seconds(r.measured_at) })),
    draft: record.draft,
  }
  // The first free place of the plan, like the server.
  if (!old && row.qc_kind === 'normal') row.point_id = freePoint(view, row.sampling_site?.ref, row.ref)?.id ?? null
  return row
}

function siteRow({ ref, values: v, answer }, view) {
  return {
    id: ref, ref, version: null, site_code: answer?.site_code ?? 'New', site_name: clean(v.site_name) ?? 'New site', site_type: v.site_type, environment: v.sampling_environment, site_status: 'proposed',
    latitude: num(v.latitude), longitude: num(v.longitude), accuracy: num(v.coordinate_accuracy), depths: [], planned_depths: null, directions: null,
    proposed: { reason: clean(v.reason), decided_at: null, approved: false, decision_reason: null }, progress: { status: 'not_started', reason: null, changed_at: null, by: null }, ...(view.sites.find((s) => s.ref === ref) ?? {}),
  }
}

const put = (rows, row, key = 'ref') => (rows.some((r) => r[key] === row[key]) ? rows.map((r) => (r[key] === row[key] ? row : r)) : [...rows, row])

const APPLY = {
  visit(view, { values: { action, at } }) {
    const visit = { ...view.visit }
    if (action === 'pause') visit.paused_at ??= at
    else Object.assign(visit, { status: 'in_progress', started_at: visit.started_at ?? at, paused_at: null })
    view.visit = visit
  },
  site(view, record) { view.sites = put(view.sites, siteRow(record, view)) },
  site_status(view, { values: v, recordedAt }, me) {
    view.sites = view.sites.map((s) => (s.ref === v.site ? { ...s, progress: { status: v.status, reason: v.status === 'skipped' ? clean(v.reason) : null, changed_at: recordedAt, by: me.name } } : s))
  },
  sample(view, record, me) { view.samples = put(view.samples, sampleRow(record, view, me)) },
  status(view, { values: v }) { view.samples = view.samples.map((s) => (s.ref === v.sample ? { ...s, status: v.to } : s)) },
  code(view, { values: v }) { onContainer(view, v.container, () => ({ code: v.code })) },
  custody(view, { values: v, recordedAt }, me) {
    onContainer(view, v.container, (c) => ({
      holder: v.type === 'taken' || (v.type === 'moved' && c.holder) ? { id: me.id, name: me.name } : v.type === 'stored' ? null : c.holder, last_location: clean(v.location) ?? c.last_location, last_condition: v.condition ?? c.last_condition, last_event_at: recordedAt,
    }))
  },
  note(view, { ref, values: v, recordedAt }, me) {
    const parent = view.notes.find((n) => n.uuid === v.parent)
    const old = view.notes.find((n) => n.uuid === ref)
    view.notes = put(view.notes, {
      id: ref, uuid: ref, parent: v.parent ?? null, user: { id: me.id, name: me.name }, written_at: recordedAt, received_at: null, closed_at: null, version: null,
      site_id: parent?.site_id ?? idOf(view.sites, v.site), sample_id: parent?.sample_id ?? idOf(view.samples, v.sample), ...old,
      kind: v.kind, body: clean(v.body), mark: v.kind === 'note' ? v.mark ?? null : null, choices: Object.fromEntries(Object.entries(v.choices ?? {}).filter(([, list]) => list.length)),
    }, 'uuid')
  },
  photo(view, { ref, values: v }, me) {
    if (view.photos.some((p) => p.uuid === ref)) return
    view.photos = [...view.photos, {
      id: ref, uuid: ref, site_id: v.sample ? null : idOf(view.sites, v.site), sample_id: idOf(view.samples, v.sample), category: v.category, source: v.source, caption: clean(v.caption), captured_at: v.captured_at, received_at: null,
      latitude: v.latitude ?? null, longitude: v.longitude ?? null, gps_accuracy: v.gps_accuracy ?? null, user: { id: me.id, name: me.name }, sha256: v.sha256, local: true,
    }]
  },
  finish(view, { values: { at, reasons } }) {
    const given = Object.fromEntries(Object.entries({ ...view.visit.field_reasons, ...reasons }).map(([rule, why]) => [rule, clean(why)]).filter(([, why]) => why))
    view.visit = { ...view.visit, finished_at: view.visit.finished_at ?? at, paused_at: null, status: 'completed', field_reasons: given }
  },
  signature(view, { ref, values: v }, me) {
    if (view.signatures.some((s) => s.uuid === ref)) return
    view.signatures = [...view.signatures, { id: ref, uuid: ref, role: v.role, printed_name: clean(v.printed_name), user: v.role === 'witness' ? null : { id: me.id, name: me.name }, verified: v.role !== 'witness', method: v.method, signed_at: v.signed_at, received_at: null, fingerprint: v.fingerprint, revision: view.visit.revision, status: 'valid', local: true }]
    if (v.role === 'collector') view.visit = { ...view.visit, locked_at: v.signed_at }
  },
}
const idOf = (rows, ref) => (ref ? rows.find((r) => r.ref === ref)?.id ?? null : null)
function onContainer(view, ref, change) {
  view.samples = view.samples.map((s) => (s.containers.some((c) => c.ref === ref) ? { ...s, containers: s.containers.map((c) => (c.ref === ref ? { ...c, ...change(c) } : c)) } : s))
}

/** What a record is about, by the name of the phone: the site, sample or note it belongs to. */
export function aboutOf(record, view) {
  const v = record.values ?? {}
  if (['code', 'custody'].includes(record.kind)) return view.samples.find((s) => s.containers.some((c) => c.ref === v.container))?.ref ?? null
  return ['site', 'sample'].includes(record.kind) ? record.ref : v.sample ?? v.site ?? null
}

const CORRECTED = ['visit', 'site', 'site_status', 'sample', 'note', 'photo']

/** me: { id, name }. A refused record is not part of the visit any more. */
export function viewOf(data, records, me) {
  const view = { ...data }
  const own = inOrder(records.filter((r) => r.state !== 'refused'))
  // What the server did not take did not happen. A sample, site, note or photo stays, so that it can be corrected.
  for (const record of own) if (record.state !== 'attention' || CORRECTED.includes(record.kind)) APPLY[record.kind](view, record, me)
  view.records = records
  return view
}
