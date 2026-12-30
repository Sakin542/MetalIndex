// Everything Field Mode knows on this phone, in memory and in IndexedDB. Each change is written at once.
import { newKey } from '../samples.js'
import { openField } from './db.js'
import { choose, fieldValues, noteValues, removedContainers, seconds } from './form.js'
import { viewOf } from './view.js'

const PREFS = { theme: 'outdoor', wifiOnly: false }
const UNSENT = ['waiting', 'attention', 'held', 'refused']
/** Not on the server yet, or not decided there */
export const isUnsent = (record) => UNSENT.includes(record.state)
const isUuid = (ref) => ref[0] !== '#'

export function createStore({ name, now = Date.now, channel = typeof BroadcastChannel === 'undefined' ? null : new BroadcastChannel(name ?? 'metalindex-field') } = {}) {
  let db = null
  let ready = null
  let packages = []
  let records = []
  let views = new Map()
  let state = { status: 'loading', device: null, person: null, prefs: PREFS, others: 0, offset: 0, lastSync: null, place: null, equipment: {}, reasons: {}, full: false, version: 0 }
  const listeners = new Set()

  const say = (patch = {}) => {
    state = { ...state, ...patch, version: state.version + 1 }
    listeners.forEach((fn) => fn())
  }
  /** Nothing is called saved before the browser has written it. */
  async function save(work, tell = true) {
    try {
      const result = await work(db)
      if (state.full) say({ full: false })
      if (tell) channel?.postMessage('changed')
      return result
    } catch (error) {
      if (error?.name === 'QuotaExceededError') say({ full: true })
      throw error
    }
  }

  async function load() {
    const [device, person, prefs, offset, lastSync, place, equipment, reasons, allPackages, allRecords] = await Promise.all([...['device', 'person', 'prefs', 'offset', 'lastSync', 'place', 'equipment', 'reasons'].map((key) => db.get('meta', key)), db.getAll('packages'), db.getAll('records')])
    const own = (row) => row.userId === person?.id
    packages = allPackages.filter(own)
    records = allRecords.filter(own)
    views = new Map()
    say({ status: 'ready', device: device ?? null, person: person ?? null, prefs: { ...PREFS, ...prefs }, offset: offset ?? 0, lastSync: lastSync ?? null, place: place ?? null, equipment: equipment ?? {}, reasons: reasons ?? {}, others: allRecords.filter((r) => !own(r) && isUnsent(r)).length })
    if (!device) await setMeta('device', newKey())
  }
  async function setMeta(key, value) {
    await save((d) => (value === null ? d.delete('meta', key) : d.put('meta', value, key)))
    say({ [key]: key === 'prefs' ? { ...PREFS, ...value } : value })
  }
  if (channel) channel.onmessage = () => db && load()

  function changed(visitId) {
    views.delete(visitId)
    say()
  }
  /** In memory first, so that the next key is never late; then on the disk. */
  async function write(record) {
    records = records.some((r) => r.uuid === record.uuid) ? records.map((r) => (r.uuid === record.uuid ? record : r)) : [...records, record]
    changed(record.visitId)
    await save((d) => d.put('records', record))
    return record
  }
  async function drop(list) {
    const gone = list.map((r) => r.uuid)
    records = records.filter((r) => !gone.includes(r.uuid))
    list.forEach((r) => views.delete(r.visitId))
    say()
    await save(async (d) => {
      const tx = d.transaction(['records', 'files'], 'readwrite')
      gone.forEach((uuid) => { tx.objectStore('records').delete(uuid); tx.objectStore('files').delete(uuid) })
      await tx.done
    })
  }

  const pack = (visitId) => packages.find((p) => p.visitId === visitId) ?? null
  const fresh = (visitId, kind, extra) => ({
    uuid: newKey(), userId: state.person.id, organizationId: pack(visitId).organizationId, visitId, kind, draft: false, state: 'waiting', key: newKey(), recordedAt: seconds(now()),
    seq: Math.max(0, ...records.map((r) => r.seq)) + 1, tries: 0, nextAt: 0, ...extra,
  })
  /** Something else than what may have been sent already: under the old key the server would give its old answer. */
  const renew = (record, patch) => ({ ...record, ...patch, state: 'waiting', problem: null, tries: 0, nextAt: patch.nextAt ?? 0, ...(record.sent ? { key: newKey(), sent: false, oldKey: record.sent && record.state === 'waiting' ? record.key : record.oldKey } : {}) })

  function view(visitId) {
    const p = pack(visitId)
    if (!p) return null
    if (!views.has(visitId)) views.set(visitId, viewOf(p.data, records.filter((r) => r.visitId === visitId), state.person))
    return views.get(visitId)
  }

  const store = {
    subscribe: (fn) => { listeners.add(fn); return () => listeners.delete(fn) },
    get: () => state,
    open: () => (ready ??= openField(name).then((d) => { db = d; return load() }).catch((error) => { ready = null; say({ status: 'unsupported' }); throw error })),
    reload: load,
    close: () => { channel?.close(); db?.close() },
    packages: () => packages,
    records: (visitId) => (visitId === undefined ? records : records.filter((r) => r.visitId === visitId)),
    record: (uuid) => records.find((r) => r.uuid === uuid) ?? null,
    pack, view, write, drop,

    /** Who works on this phone. Somebody else's records stay, but are not shown and not sent. */
    async setPerson(person) {
      if (JSON.stringify(person) === JSON.stringify(state.person)) return
      await save((d) => d.put('meta', person, 'person'))
      await load()
    },
    setPrefs: (patch) => setMeta('prefs', { ...state.prefs, ...patch }),
    setMeta,

    async savePackage(visitId, data, patch = {}) {
      const old = pack(visitId)
      const at = seconds(now())
      const row = { preparedAt: at, usedAt: at, organizationId: state.person.organizationId, ...old, gone: null, ...patch, userId: state.person.id, visitId, data, size: new Blob([JSON.stringify(data)]).size, loadedAt: at }
      await save((d) => d.put('packages', row))
      packages = [...packages.filter((p) => p.visitId !== visitId), row]
      changed(visitId)
      return row
    },
    async patchPackage(visitId, patch) {
      const row = { ...pack(visitId), ...patch }
      packages = packages.map((p) => (p.visitId === visitId ? row : p))
      changed(visitId)
      await save((d) => d.put('packages', row))
    },
    /** Only when nothing of it waits. */
    async removePackage(visitId) {
      if (records.some((r) => r.visitId === visitId && isUnsent(r))) throw new Error('Records of this visit are not on the server yet.')
      await drop(records.filter((r) => r.visitId === visitId))
      await save((d) => d.delete('packages', [state.person.id, visitId]))
      packages = packages.filter((p) => p.visitId !== visitId)
      changed(visitId)
    },

    /** Something that happened: it is not edited afterwards. */
    add: (visitId, kind, values, extra = {}) => {
      const record = fresh(visitId, kind, extra)
      return write({ ...record, ref: extra.ref ?? record.uuid, values })
    },

    /** The record that holds changes to a sample, if there is one. */
    sampleRecord: (visitId, ref) => records.find((r) => r.visitId === visitId && r.kind === 'sample' && r.ref === ref && r.state !== 'refused') ?? null,
    sampleForm(visitId, ref) {
      const record = store.sampleRecord(visitId, ref)
      if (record) return record.form
      const row = view(visitId)?.samples.find((s) => s.ref === ref)
      return row ? fieldValues(row, pack(visitId).data.settings.timezone) : null
    },
    /** After every change. draft: it is not finished, so it is not sent. */
    saveSample(visitId, ref, form, { draft }) {
      const record = store.sampleRecord(visitId, ref)
      if (record) return write({ ...renew(record, { form, draft }), conflicts: record.conflicts ?? [], state: record.conflicts?.length ? 'attention' : 'waiting' })
      const p = pack(visitId)
      const row = p.data.samples.find((s) => s.ref === ref)
      return write(fresh(visitId, 'sample', { ...(isUuid(ref) ? { uuid: ref } : {}), ref, form, draft, base: row ? fieldValues(row, p.data.settings.timezone) : null, version: row?.version ?? null }))
    },
    /** After the last key a moment passes before a note is sent. */
    saveNote(visitId, ref, values, { quiet = 0 } = {}) {
      const record = records.find((r) => r.uuid === ref)
      const nextAt = quiet ? now() + quiet : 0
      if (record) return write({ ...renew(record, { values, nextAt }), ...(record.conflicts?.length ? { state: 'attention' } : {}) })
      const row = pack(visitId).data.notes.find((n) => n.uuid === ref)
      return write(fresh(visitId, 'note', { uuid: ref, ref, values, nextAt, base: row ? noteValues(row) : null, version: row?.version ?? null }))
    },
    saveSite(visitId, ref, values, { draft }) {
      const record = records.find((r) => r.uuid === ref)
      return write(record ? renew(record, { values, draft }) : fresh(visitId, 'site', { uuid: ref, ref, values, draft }))
    },
    /** draft: the person still writes what it shows. */
    async addPhoto(visitId, { bytes, type, thumb, ...values }, { draft = false } = {}) {
      const record = fresh(visitId, 'photo', { values, draft })
      record.ref = record.uuid
      await save((d) => d.put('files', { uuid: record.uuid, type, bytes, thumb }), false)
      return write(record)
    },
    /** What is written about a photo that was not sent yet. */
    savePhoto: (uuid, values, { draft = false } = {}) => write(renew(store.record(uuid), { values, draft })),
    file: (uuid) => db.get('files', uuid),

    /** One of the two values of a conflict. The other one is kept in the history of the server. */
    chooseValue(uuid, path, which) {
      const record = store.record(uuid)
      const conflict = record.conflicts.find((c) => c.path === path)
      const [kept, lost] = which === 'mine' ? [conflict.mine, conflict.theirs] : [conflict.theirs, conflict.mine]
      const conflicts = record.conflicts.filter((c) => c !== conflict)
      const text = (value) => (value === null || value === undefined ? null : (typeof value === 'string' ? value : JSON.stringify(value)).slice(0, 5000))
      const values = record.kind === 'note' ? { values: { ...record.values, [path]: kept } } : { form: choose(record.form, path, kept) }
      return write({ ...renew(record, values), conflicts, chosen: [...(record.chosen ?? []).filter((c) => c.field !== path), { field: path.slice(0, 100), kept: text(kept), lost: text(lost) }], ...(conflicts.length ? { state: 'attention' } : {}) })
    },
    /** Send again what needed attention, after its cause was solved. */
    retry: (uuid) => write(renew({ ...store.record(uuid), sent: true, state: 'attention' }, {})),

    /** Everything of this person, or only what is on the server already. Asked for by the person. */
    async clear() {
      await save(async (d) => {
        const tx = d.transaction(['records', 'files', 'packages', 'meta'], 'readwrite')
        records.forEach((r) => { tx.objectStore('records').delete(r.uuid); tx.objectStore('files').delete(r.uuid) })
        packages.forEach((p) => tx.objectStore('packages').delete([p.userId, p.visitId]))
        for (const key of ['person', 'lastSync', 'place', 'equipment', 'reasons']) tx.objectStore('meta').delete(key)
        await tx.done
      })
      await load()
    },
    now,
  }
  return store
}

/** What the server gets for a record. */
export function itemOf(record, data, bodyOfSample) {
  const { uuid, key, kind, visitId, recordedAt, values, version } = record
  const item = { key, uuid, kind, visit_id: visitId, recorded_at: recordedAt }
  if (kind === 'sample') {
    const type = data.options.types.find((t) => t.value === record.form.sample_type)
    return { ...item, values: { ...bodyOfSample(record.form, type, record.base), ...(version === null ? {} : { version }), ...(isUuid(record.ref) ? {} : { sample: record.ref }), removed_containers: removedContainers(record.form, record.base), conflicts: record.chosen ?? [] } }
  }
  if (kind === 'note') return { ...item, values: { ...values, body: values.body || null, ...(version === null || version === undefined ? {} : { version }) } }
  return { ...item, values }
}
