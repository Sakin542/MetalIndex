// Sends what waits on this phone, in the right order, and takes over the answers. It does not depend on the
// Background Sync of the browser, which iPhones and Firefox do not have: it runs while Field Mode is open.
import { api as client, apiError } from '../api.js'
import { fieldBody, fieldValues, mergeField, mergeNote, noteValues } from './form.js'
import { isUnsent, itemOf } from './store.js'
import { inOrder, RANK } from './view.js'

const BATCH = 50 // like FieldSync::BATCH
const BYTES = 1_500_000
const PIECE = 1_048_576 // like FieldPhotos::MAX_PIECE
const LAST = ['finish', 'signature']
const DAY = 86400000
/** 5 s, 10 s, 20 s … 5 min, a little different on each phone */
export const pause = (tries) => Math.min(300000, 5000 * 2 ** Math.max(0, tries - 1)) * (0.85 + Math.random() * 0.3)

/** The names of other records that must be on the server first. */
function needs(r) {
  const v = r.values ?? {}
  return (r.kind === 'sample' ? [r.form.sampling_site_id, r.form.qc_kind === 'field_duplicate' && r.form.original_sample_id] : [v.site, v.sample, v.container, v.parent]).filter(Boolean)
}
const makes = (r, ref) => r.ref === ref || (r.kind === 'sample' && r.form.containers.some((c) => c.ref === ref))
const isKnown = (data, ref) => ref[0] === '#' || data.sites.some((s) => s.ref === ref) || data.samples.some((s) => s.ref === ref || s.containers.some((c) => c.ref === ref)) || data.notes.some((n) => n.uuid === ref)

/** The record that keeps this one from being sent; null when nothing does. */
export function blockerOf(record, records, data) {
  const others = records.filter((r) => r.uuid !== record.uuid && r.visitId === record.visitId)
  if (LAST.includes(record.kind)) return others.find((r) => isUnsent(r) && r.state !== 'held' && RANK.indexOf(r.kind) < RANK.indexOf(record.kind)) ?? null
  for (const ref of needs(record)) {
    if (isKnown(data, ref)) continue
    const parent = others.find((r) => ['site', 'sample', 'note'].includes(r.kind) && makes(r, ref))
    if (parent && (parent.draft || parent.state === 'attention')) return parent
  }
  return null
}

/** allowPhotos(): 'yes', 'no', or 'ask' when only photos on Wi-Fi are wanted and the browser does not know the connection. */
export function createSync(store, { api = client, allowPhotos = () => 'yes', onLogin = () => {} } = {}) {
  let state = { phase: 'idle', online: true, sending: null, login: false, blocked: false, ask: false, problem: null, tries: 0, nextAt: 0 }
  let current = null
  let again = false
  const loaded = new Map() // visit => when its newest state was asked for
  const listeners = new Set()
  const set = (patch) => { state = { ...state, ...patch }; listeners.forEach((fn) => fn()) }
  const now = store.now
  const base = (organizationId) => ({ skipAuthRedirect: true, organizationId, timeout: 60000 })
  const usable = (r) => r.state === 'waiting' && !r.draft && r.nextAt <= now()

  /** Not "waiting" any more when the person changed it meanwhile. */
  async function settle(sent, answer) {
    const record = store.record(sent.uuid)
    if (!record) return
    const same = record.key === sent.key
    const { status, code, message, errors, details, ...known } = answer
    if (['saved', 'accepted'].includes(status)) {
      const patch = { answer: { ...record.answer, ...known }, version: answer.version ?? record.version, problem: null, ...(sent.form ? { base: sent.form } : sent.kind === 'note' ? { base: sent.values } : {}), chosen: [] }
      await store.write({ ...record, ...patch, oldKey: null, ...(same ? { state: 'saved', savedAt: now() } : {}) })
      return
    }
    if (status === 'uploading' || !same) return
    if (code === 'edit_conflict' && answer.current) return combine(record, answer.current)
    if (code === 'server_error') return void (await store.write({ ...record, tries: record.tries + 1, nextAt: now() + pause(record.tries + 1) }))
    // The record it belongs to has a problem of its own: this one goes on after it.
    if (code === 'parent_missing' && blockerOf({ ...record }, store.records(record.visitId), store.pack(record.visitId).data)) return void (await store.write({ ...record, tries: record.tries + 1, nextAt: now() + 1000 }))
    await store.write({ ...record, state: status, problem: { code, message, errors: errors ?? {}, details: details ?? null } })
  }

  /** Somebody else saved it first. Different fields are put together; for the same field the person decides. */
  async function combine(record, row) {
    const note = record.kind === 'note'
    const theirs = note ? noteValues(row) : fieldValues(row, store.pack(record.visitId).data.settings.timezone)
    const mine = note ? record.values : record.form
    const { values, conflicts } = (note ? mergeNote : mergeField)(record.base ?? record.sentForm ?? theirs, mine, theirs)
    await store.write({
      ...record, ...(note ? { values: { ...record.values, ...values } } : { form: values }), base: theirs, version: row.version, conflicts, chosen: [], key: crypto.randomUUID(), sent: false, tries: record.tries + 1, nextAt: 0,
      state: conflicts.length ? 'attention' : 'waiting', problem: conflicts.length ? { code: 'edit_conflict', message: 'Somebody else changed the same field. Choose which value is right.', errors: {} } : null,
    })
  }

  const visitsOf = (organizationId, batch) => store.packages().filter((p) => p.organizationId === organizationId && !p.gone).slice(0, 100).map((p) => {
    const left = store.records(p.visitId).filter((r) => isUnsent(r) && r.state !== 'held' && !batch.includes(r.uuid))
    return { visit_id: p.visitId, waiting: left.filter((r) => !r.draft).length, drafts: left.filter((r) => r.draft).length }
  })

  async function post(organizationId, items) {
    const { data } = await api.post('/sync/batch', { device: store.get().device, sent_at: new Date(now()).toISOString(), items, visits: visitsOf(organizationId, items.map((i) => i.uuid)) }, base(organizationId))
    await clock(data.data.server_time)
    return data.data.results
  }
  /** How far the clock of the phone is off, in ms */
  async function clock(serverTime) {
    const offset = now() - Date.parse(serverTime)
    if (Math.abs(offset - store.get().offset) > 2000) await store.setMeta('offset', offset)
  }

  async function sendBatch(list) {
    const { organizationId } = list[0]
    const sent = []
    for (const { uuid } of list) {
      const r = store.record(uuid) // the person may have changed it since the list was made
      if (r && usable(r)) sent.push(await store.write({ ...r, sent: true, sentForm: r.form ?? null }))
    }
    if (!sent.length) return
    set({ sending: sent.map((r) => r.uuid) })
    const items = sent.map((r) => itemOf(r, store.pack(r.visitId).data, fieldBody))
    let results
    try {
      results = await post(organizationId, items)
    } catch (error) {
      // A request that is wrong as a whole: each on its own, so that one does not stop the others.
      const status = error.response?.status
      if (![400, 413, 422].includes(status)) throw error
      if (sent.length > 1) {
        for (const r of sent) await sendBatch([store.record(r.uuid)])
        return
      }
      results = [{ ...apiError(error), key: sent[0].key, status: 'attention', code: 'invalid' }]
    }
    for (const answer of results) await settle(sent.find((r) => r.key === answer.key), answer)
    set({ sending: null })
  }

  /** In pieces. After an interruption the server says how much it has. */
  async function sendPhoto(record) {
    const file = await store.file(record.uuid)
    if (!file) return store.write({ ...record, state: 'attention', problem: { code: 'file_lost', message: 'The browser removed the picture of this photo. Take it again.', errors: {} } })
    const { device } = store.get()
    const newest = store.record(record.uuid)
    if (!newest || !usable(newest)) return undefined
    set({ sending: [record.uuid] })
    const sent = await store.write({ ...newest, sent: true })
    const options = base(record.organizationId)
    let answer
    try {
      answer = (await api.post('/sync/photos', { device, ...itemOf(sent, null) }, options)).data.data
      for (let rounds = 0; answer.status === 'uploading'; rounds++) {
        if (rounds > 200) throw new Error('The photo does not arrive.')
        const at = answer.received
        set({ progress: { uuid: record.uuid, part: at / file.bytes.byteLength } })
        answer = (await api.patch(`/sync/photos/${sent.key}`, new Uint8Array(file.bytes.slice(at, at + PIECE)), { ...options, params: { device, offset: at }, headers: { 'Content-Type': 'application/octet-stream' } })).data.data
      }
    } catch (error) {
      if (error.response?.status !== 422) throw error
      answer = { ...apiError(error), status: 'attention', code: 'invalid' }
    }
    await settle(sent, answer)
    set({ sending: null, progress: null })
  }

  /** Answers that got lost: what was saved is not new any more. And what a Project Manager decided. */
  async function ask() {
    const open = store.records().filter((r) => r.oldKey || r.state === 'held')
    for (const organizationId of new Set(open.map((r) => r.organizationId))) {
      const list = open.filter((r) => r.organizationId === organizationId).slice(0, 500)
      const { data } = await api.post('/sync/status', { device: store.get().device, keys: list.map((r) => r.oldKey || r.key) }, base(organizationId))
      for (const r of list) {
        const answer = data.data.results.find((a) => a.key === (r.oldKey || r.key))
        if (r.oldKey) {
          if (answer?.status === 'saved') await settle({ ...r, key: r.oldKey, form: r.sentForm }, answer)
          else await store.write({ ...store.record(r.uuid), oldKey: null })
        } else if (answer && answer.status !== 'held') await settle(r, answer)
      }
    }
  }

  /** The newest state of the visit. What the server has now is not needed on top of it any more. */
  async function refresh(visitId, patch = {}) {
    const p = store.pack(visitId)
    const asked = now()
    const settled = store.records(visitId).filter((r) => r.state === 'saved').map((r) => [r.uuid, r.key])
    try {
      const { data } = await api.get(`/visits/${visitId}/offline-package`, { ...base(p?.organizationId ?? store.get().person.organizationId), params: { device: store.get().device } })
      await clock(data.data.server_time)
      if (p && !store.pack(visitId)) return null // removed meanwhile
      if (asked < (loaded.get(visitId) ?? 0)) await store.patchPackage(visitId, patch) // a newer answer was faster
      else {
        loaded.set(visitId, asked)
        await store.savePackage(visitId, data.data, patch)
      }
    } catch (error) {
      if (p && [403, 404].includes(error.response?.status) && error.response.data?.code !== 'device_blocked') return store.patchPackage(visitId, { gone: apiError(error).message })
      throw error
    }
    await store.drop(settled.map(([uuid, key]) => store.record(uuid)).filter((r, i) => r?.state === 'saved' && r.key === settled[i][1] && r.savedAt <= asked))
    return store.pack(visitId)
  }

  /** Visits without waiting work go after the days the organization has set, counted from the last day of the visit. */
  async function tidy() {
    for (const p of store.packages()) {
      const end = Math.max(Date.parse(p.usedAt), Date.parse(p.data.visit.end_date) + DAY)
      if (now() - end > p.data.settings.keep_days * DAY && !store.records(p.visitId).some(isUnsent)) await store.removePackage(p.visitId)
    }
  }

  async function work() {
    const { person } = store.get()
    const { data } = await api.get('/auth/me', { skipAuthRedirect: true })
    if (data.data.user.id !== person.id) return set({ login: true, problem: `Log in as ${person.name} to send these records.` })
    set({ login: false, blocked: false, problem: null })
    await ask()
    const touched = new Set()
    let told = false
    for (let round = 0; round < 500; round++) {
      const open = inOrder(store.records().filter(usable)).filter((r) => !blockerOf(r, store.records(), store.pack(r.visitId).data))
      const [first] = open.filter((r) => r.kind !== 'photo' && !LAST.includes(r.kind))
      if (first) {
        const list = []
        let size = 0
        for (const r of open.filter((o) => o.kind !== 'photo' && !LAST.includes(o.kind) && o.organizationId === first.organizationId)) {
          size += JSON.stringify(r.form ?? r.values).length
          if (list.length === BATCH || (list.length && size > BYTES)) break
          list.push(r)
        }
        list.forEach((r) => touched.add(r.visitId))
        await sendBatch(list)
        told = true
        continue
      }
      const photo = open.find((r) => r.kind === 'photo')
      const allowed = photo ? allowPhotos() : 'yes'
      set({ ask: allowed === 'ask', waitsForWifi: allowed === 'no' })
      if (photo && allowed === 'yes') {
        touched.add(photo.visitId)
        await sendPhoto(photo)
        told = false
        continue
      }
      // Everything else of the visit is on the server now.
      const last = open.find((r) => LAST.includes(r.kind))
      if (!last) break
      touched.add(last.visitId)
      await sendBatch([last])
      told = true
    }
    for (const p of store.packages()) {
      if (touched.has(p.visitId) || store.records(p.visitId).some((r) => r.state === 'saved')) await refresh(p.visitId, touched.has(p.visitId) ? { usedAt: new Date(now()).toISOString() } : {})
    }
    if (!told) for (const id of new Set(store.packages().filter((p) => !p.gone).map((p) => p.organizationId))) await post(id, [])
    await tidy()
    await store.setMeta('lastSync', new Date(now()).toISOString())
    set({ online: true, tries: 0, nextAt: 0 })
  }

  async function once() {
    set({ phase: 'syncing' })
    try {
      await work()
    } catch (error) {
      const status = error.response?.status
      if (status === 401) {
        set({ online: true, login: true, problem: 'Log in again to send the waiting records. Nothing is lost.' })
        onLogin()
      } else if (error.response?.data?.code === 'device_blocked') set({ online: true, blocked: true, problem: error.response.data.message })
      else {
        const tries = state.tries + 1
        const wait = Number(error.response?.headers?.['retry-after']) * 1000 || pause(tries)
        set({ online: status !== undefined, tries, nextAt: now() + wait, problem: status === undefined ? null : apiError(error).message })
        if (!error.response && !error.isAxiosError) console.error(error)
      }
    } finally {
      set({ phase: 'idle', sending: null, progress: null })
    }
  }

  /** Only one at a time, also with two tabs. */
  function run() {
    if (!store.get().person || store.get().status !== 'ready') return Promise.resolve()
    if (current) {
      again = true
      return current
    }
    const locked = navigator.locks ? (work_) => navigator.locks.request('metalindex-field-sync', { ifAvailable: true }, (lock) => (lock ? work_() : undefined)) : (work_) => work_()
    current = (async () => {
      do {
        again = false
        await locked(once)
      } while (again && !state.login && !state.blocked && state.tries === 0)
    })().finally(() => { current = null })
    return current
  }

  /** When something of it could be sent the next time; null: nothing waits for a moment. */
  function nextAt() {
    if (state.login || state.blocked) return null
    const waiting = store.records().filter((r) => r.state === 'waiting' && !r.draft && (r.kind !== 'photo' || allowPhotos() === 'yes') && !blockerOf(r, store.records(), store.pack(r.visitId).data))
    return waiting.length ? Math.max(state.nextAt, Math.min(...waiting.map((r) => r.nextAt))) : state.nextAt || null
  }

  return { get: () => state, set, loadedAt: (visitId) => loaded.get(visitId) ?? 0, subscribe: (fn) => { listeners.add(fn); return () => listeners.delete(fn) }, run, refresh, nextAt }
}
