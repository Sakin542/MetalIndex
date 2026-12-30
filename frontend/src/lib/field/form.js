// The sample form of Field Mode: the values of src/lib/sampleForm.js, with the names a phone uses for records
// that have no ID yet, with all containers, and with the position as one value.
import { containerBody, containerValues, EMPTY_CONTAINER, mergeSample, read, sampleBody, sampleValues, blankSample, write } from '../sampleForm.js'
import { newKey } from '../samples.js'

const PLACE = ['latitude', 'longitude', 'gps_accuracy', 'gps_source', 'gps_altitude', 'gps_captured_at']
const DESK = ['sampling_visit_id', 'planned_date', 'planned_time', 'latitude', 'longitude', 'gps_accuracy']
const without = (object, keys) => Object.fromEntries(Object.entries(object).filter(([key]) => !keys.includes(key)))
const same = (a, b) => JSON.stringify(a ?? '') === JSON.stringify(b ?? '')

/** "2026-06-15T09:30:00Z", the exactness of the database */
export const seconds = (at) => (at === null || at === undefined || at === '' ? null : new Date(at).toISOString().replace(/\.\d+Z$/, 'Z'))
export const blankField = (zone, userId) => ({ ...without(blankSample(zone, userId), DESK), place: null, unplanned_reason: '', field_reasons: {} })
export const blankContainer = () => ({ ref: newKey(), ...EMPTY_CONTAINER })

/** The form of a sample of the package. */
export function fieldValues(row, zone) {
  const known = { ...row, sampling_site: { id: row.sampling_site?.ref }, related: (row.related ?? []).map((r) => ({ ...r, id: r.ref })) }
  return {
    ...without(sampleValues(known), DESK), status: 'collected', collected_timezone: row.collected_timezone ?? zone,
    place: row.latitude === null ? null : Object.fromEntries(PLACE.map((key) => [key, key === 'gps_captured_at' ? seconds(row[key]) : row[key] ?? null])),
    unplanned_reason: row.unplanned_reason ?? '', field_reasons: { ...row.field_reasons },
    containers: row.containers.map((c) => ({ ref: c.ref, ...containerValues(c, row.collected_timezone ?? zone) })),
  }
}

/** What the server gets for the sample itself. base: what the form of a saved sample started from. */
export function fieldBody({ place, unplanned_reason: unplanned, field_reasons: reasons, ...form }, type, base = null) {
  const given = Object.fromEntries(Object.entries(reasons ?? {}).map(([rule, why]) => [rule, why?.trim()]).filter(([, why]) => why))
  return {
    ...without(sampleBody(form, type, base), DESK), status: 'collected', ...Object.fromEntries(PLACE.map((key) => [key, place?.[key] ?? null])),
    unplanned_reason: unplanned?.trim() || null, field_reasons: Object.keys(given).length ? given : null,
    containers: form.containers.map((c) => ({ ...containerBody(c, form.collected_timezone), ref: c.ref })),
  }
}
export const removedContainers = (form, base) => (base?.containers ?? []).map((c) => c.ref).filter((ref) => !form.containers.some((c) => c.ref === ref))

/**
 * Somebody else saved the same sample. Like mergeSample, and the same for each container. A path of a container is
 * "containers.<ref>.<field>", or "containers.<ref>" when one side removed what the other changed.
 */
export function mergeField(base, mine, theirs) {
  const merged = mergeSample(base, mine, theirs)
  const { taken, conflicts } = merged
  const all = (values) => new Map(values.containers.map((c) => [c.ref, c]))
  const [before, here, there] = [base, mine, theirs].map(all)
  const containers = []
  for (const ref of new Set([...there.keys(), ...here.keys()])) {
    const path = `containers.${ref}`
    const [b, m, t] = [before.get(ref), here.get(ref), there.get(ref)]
    if (m && t) {
      const each = mergeSample(b ?? t, m, t)
      containers.push(each.values)
      taken.push(...each.taken.map((key) => `${path}.${key}`))
      conflicts.push(...each.conflicts.map((c) => ({ ...c, path: `${path}.${c.path}` })))
    } else if (m) {
      if (!b) containers.push(m)
      else if (same(b, m)) taken.push(path)
      else { containers.push(m); conflicts.push({ path, mine: m, theirs: null }) }
    } else if (!b) {
      containers.push(t)
      taken.push(path)
    } else if (!same(b, t)) conflicts.push({ path, mine: null, theirs: t })
  }
  return { values: { ...merged.values, containers }, taken, conflicts }
}

/** The form after the person chose one of the two values. */
export function choose(values, path, value) {
  const [key, ref, field] = path.split('.')
  if (key !== 'containers') return write(values, path, value)
  const others = values.containers.filter((c) => c.ref !== ref)
  if (field === undefined) return { ...values, containers: value ? [...others, value] : others }
  return { ...values, containers: values.containers.map((c) => (c.ref === ref ? { ...c, [field]: value } : c)) }
}

export const valueAt = (values, path) => {
  const [key, ref, field] = path.split('.')
  if (key !== 'containers' || !ref) return read(values, path)
  const container = values.containers.find((c) => c.ref === ref)
  return field === undefined ? container : container?.[field]
}

const NOTE = ['body', 'mark', 'choices']
export const noteValues = (row) => ({ kind: row.kind, body: row.body ?? '', mark: row.mark ?? null, choices: { ...row.choices } })
/** The author changed their note on two phones. */
export function mergeNote(base, mine, theirs) {
  const values = { ...mine }
  const conflicts = []
  for (const path of NOTE) {
    if (same(base[path], theirs[path]) || same(mine[path], theirs[path])) continue
    if (same(base[path], mine[path])) values[path] = theirs[path]
    else conflicts.push({ path, mine: mine[path], theirs: theirs[path] })
  }
  return { values, conflicts }
}
