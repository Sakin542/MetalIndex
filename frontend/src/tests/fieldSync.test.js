import 'fake-indexeddb/auto'
import { readFileSync } from 'node:fs'
import { beforeEach, describe, expect, it } from 'vitest'
import { blankContainer, blankField, fieldValues, mergeField, noteValues, seconds } from '../lib/field/form.js'
import { recordText } from '../lib/field/record.js'
import { createStore } from '../lib/field/store.js'
import { blockerOf, createSync } from '../lib/field/sync.js'

const fixture = JSON.parse(readFileSync('../backend/tests/Fixtures/field-package.json', 'utf8'))
const NOW = Date.parse(fixture.now)
const copy = (value) => JSON.parse(JSON.stringify(value))
const ME = { id: fixture.names.$researcher, name: 'Researcher', organizationId: 7, organization: 'Test' }
const fail = (status, data) => Object.assign(new Error('request'), { isAxiosError: true, ...(status ? { response: { status, data: data ?? {}, headers: {} } } : {}) })

/** The visit before anything was collected. */
function emptyPackage() {
  const data = copy(fixture.package)
  data.samples = []
  data.notes = []
  data.problems = []
  data.sites = data.sites.filter((s) => s.ref[0] === '#').map((s) => ({ ...s, progress: { status: 'not_started', reason: null, changed_at: null, by: null } }))
  data.visit = { ...data.visit, started_at: null, status: 'planned' }
  return data
}

/** A server that remembers, like FieldSync: the same key gives the same answer. */
function fakeServer(data) {
  const server = { data, user: ME.id, answers: new Map(), batches: [], calls: 0, photos: new Map(), refuse: () => null, before: () => {}, after: () => {}, codes: new Set(), log: [] }
  let ids = 1000
  const save = (item) => {
    const wrong = server.refuse(item)
    if (wrong) return { status: 'attention', ...wrong }
    if (item.kind === 'sample') {
      const ref = item.values.sample ?? item.uuid
      const old = data.samples.find((s) => s.ref === ref)
      if (old && item.values.version !== old.version) return { status: 'attention', code: 'edit_conflict', message: 'x', current: copy(old) }
      const row = { ...copy(fixture.package.samples[0]), ...item.values, id: old?.id ?? ++ids, ref, uuid: ref, version: (old?.version ?? 0) + 1, sample_code: old?.sample_code ?? `S-${ids}`, status: 'collected', details: item.values.details, sampling_site: data.sites.find((s) => s.ref === item.values.sampling_site_id), related: [], collector: { id: Number(item.values.collected_by) }, team: [], containers: item.values.containers.map((c, i) => ({ ...c, id: ++ids, number: i + 1 })), readings: item.values.readings ?? old?.readings ?? [] }
      data.samples = [...data.samples.filter((s) => s.ref !== ref), row]
      server.log.push(ref)
      return { status: 'saved', id: row.id, version: row.version, sample_code: row.sample_code, containers: [] }
    }
    if (item.kind === 'note') data.notes = [...data.notes.filter((n) => n.uuid !== item.uuid), { ...fixture.package.notes[2], ...item.values, id: ++ids, uuid: item.uuid, version: 1, choices: item.values.choices ?? {} }]
    server.log.push(`${item.kind} ${item.uuid}`)
    return { status: 'saved', id: ++ids }
  }
  const take = (item) => {
    const before = server.answers.get(item.key)
    if (before && before.status !== 'attention') return before
    const answer = { key: item.key, uuid: item.uuid, kind: item.kind, code: null, message: null, ...save(item) }
    server.answers.set(item.key, answer)
    return answer
  }
  const ok = (value) => ({ data: { data: copy(value) } })
  server.api = {
    async get(url) {
      server.before(url)
      if (url === '/auth/me') return ok({ user: { id: server.user } })
      return ok({ ...data, server_time: new Date(NOW).toISOString(), device_id: 1 })
    },
    async post(url, body) {
      server.calls++
      server.before(url, body)
      let results
      if (url === '/sync/batch') { if (body.items.length) server.batches.push(copy(body.items)); results = body.items.map(take) }
      if (url === '/sync/status') results = body.keys.map((k) => server.answers.get(k)).filter(Boolean)
      if (url === '/sync/photos') { if (!server.photos.has(body.key)) server.photos.set(body.key, { size: body.values.size, got: 0, item: body }); return ok(state(body.key)) }
      server.after(url, body)
      return ok({ results, server_time: new Date(NOW).toISOString() })
    },
    async patch(url, piece, { params }) {
      const key = url.split('/').pop()
      server.before(url, piece)
      const photo = server.photos.get(key)
      if (photo.got === params.offset) photo.got += piece.byteLength
      server.after(url)
      return ok(state(key))
    },
  }
  const state = (key) => {
    const { size, got, item } = server.photos.get(key)
    return got < size ? { key, status: 'uploading', received: got } : take(item)
  }
  return server
}

let count = 0
let store, server, sync, time
const options = {}
const open = async (name) => { const s = createStore({ name, now: () => time, channel: null }); await s.open(); return s }
beforeEach(async () => {
  time = NOW
  options.photos = 'yes'
  store = await open(`field-${++count}`)
  await store.setPerson(ME)
  server = fakeServer(emptyPackage())
  await store.savePackage(1, copy(server.data))
  sync = createSync(store, { api: server.api, allowPhotos: () => options.photos })
})
const site = () => fixture.names.$site0
const form = (patch = {}) => ({ ...blankField('Asia/Dhaka', ME.id), sampling_site_id: site(), sample_type: 'surface_water', collection_date: '2026-06-15', collection_time: '15:30', is_filtered: 'no', containers: [{ ...blankContainer(), type: 'hdpe_bottle' }], ...patch })
const REF = '11111111-1111-4111-8111-111111111111'
const states = () => store.records().map((r) => r.state)

describe('the record on the phone', () => {
  it('is signed as the same text that the server writes', async () => {
    const p = fixture.package
    const proposed = p.sites.find((s) => s.ref[0] !== '#')
    await store.add(1, 'visit', { action: 'start', at: seconds(p.visit.started_at) })
    await store.saveSite(1, proposed.ref, { site_name: proposed.site_name, site_type: proposed.site_type, sampling_environment: 'water', latitude: proposed.latitude, longitude: proposed.longitude, coordinate_accuracy: proposed.accuracy, reason: proposed.proposed.reason }, { draft: false })
    for (const s of p.sites) if (s.progress.changed_at) await store.add(1, 'site_status', { site: s.ref, status: s.progress.status, reason: s.progress.reason })
    for (const s of p.samples) await store.saveSample(1, s.ref, fieldValues(s, 'Asia/Dhaka'), { draft: false })
    for (const n of p.notes) await store.saveNote(1, n.uuid, { ...noteValues(n), sample: p.samples.find((s) => s.id === n.sample_id)?.ref, site: p.sites.find((s) => s.id === n.site_id)?.ref })
    expect(recordText(store.view(1))).toBe(fixture.record)
  })

  it('is still there after the browser was closed, also a draft', async () => {
    await store.saveSample(1, REF, form({ field_code: 'F-1' }), { draft: true })
    await store.addPhoto(1, { bytes: new Uint8Array([1, 2, 3]).buffer, type: 'image/jpeg', sample: REF, category: 'sample', source: 'camera' })
    store.close()
    const again = await open(`field-${count}`)
    expect(again.view(1).samples.map((s) => [s.ref, s.field_code, s.draft])).toEqual([[REF, 'F-1', true]])
    expect(new Uint8Array((await again.file(again.view(1).photos[0].uuid)).bytes)).toEqual(new Uint8Array([1, 2, 3]))
  })

  it('of somebody else is kept, and neither shown nor sent', async () => {
    await store.saveSample(1, REF, form(), { draft: false })
    await store.setPerson({ ...ME, id: 99 })
    expect([store.records(), store.packages(), store.get().others]).toEqual([[], [], 1])
    await sync.run()
    expect(server.batches).toEqual([])
    await store.setPerson(ME)
    expect(store.records()).toHaveLength(1)
  })

  it('says so when the storage is full, and does not call it saved', async () => {
    const original = IDBObjectStore.prototype.put
    IDBObjectStore.prototype.put = () => { throw new DOMException('full', 'QuotaExceededError') }
    await expect(store.saveSample(1, REF, form(), { draft: true })).rejects.toThrow()
    expect(store.get().full).toBe(true)
    IDBObjectStore.prototype.put = original
    await store.saveSample(1, REF, form(), { draft: true })
    expect(store.get().full).toBe(false)
  })
})

describe('sending', () => {
  it('goes in the right order, and only what is finished', async () => {
    await store.addPhoto(1, { bytes: new Uint8Array(10).buffer, size: 10, type: 'image/jpeg', sample: REF, category: 'sample', source: 'camera' })
    await store.saveNote(1, '22222222-2222-4222-8222-222222222222', { kind: 'note', body: 'x', sample: REF, choices: {} })
    await store.add(1, 'finish', { at: seconds(NOW), reasons: {} })
    await store.saveSample(1, REF, form(), { draft: true })
    await store.add(1, 'visit', { action: 'start', at: seconds(NOW) })
    await sync.run()
    expect(server.log.map((l) => l.split(' ')[0])).toEqual(['visit'])
    expect(blockerOf(store.records().find((r) => r.kind === 'note'), store.records(), store.pack(1).data).kind).toBe('sample')
    await store.saveSample(1, REF, form(), { draft: false })
    await sync.run()
    expect(server.log.map((l) => l.split(' ')[0])).toEqual(['visit', REF, 'note', 'photo', 'finish'])
    expect(store.records()).toEqual([])
    expect(store.view(1).samples[0].sample_code).toMatch(/^S-/)
  })

  it('after a lost answer makes no second sample, also when it was changed meanwhile', async () => {
    await store.saveSample(1, REF, form({ notes: 'first' }), { draft: false })
    server.after = (url) => { if (url === '/sync/batch') { server.after = () => {}; throw fail() } }
    await sync.run()
    expect([sync.get().online, states()]).toEqual([false, ['waiting']])
    await store.saveSample(1, REF, { ...store.sampleForm(1, REF), notes: 'second' }, { draft: false })
    await sync.run()
    expect(server.data.samples).toHaveLength(1)
    expect(server.data.samples[0]).toMatchObject({ notes: 'second', version: 2 })
    expect(store.records()).toEqual([])
  })

  it('waits longer each time without a connection, and one bad record does not stop the others', async () => {
    server.before = () => { throw fail() }
    await store.saveSample(1, REF, form(), { draft: false })
    await sync.run()
    const first = sync.nextAt() - time
    await sync.run()
    await sync.run()
    expect(sync.nextAt() - time).toBeGreaterThan(first * 2)
    server.before = () => {}
    const other = REF.replaceAll('1', '3')
    await store.saveSample(1, other, form(), { draft: false })
    server.refuse = (item) => (item.uuid === REF ? { code: 'invalid', message: 'No', errors: { depth_top: ['No'] } } : null)
    await sync.run()
    expect(server.log).toEqual([other])
    expect(store.records().map((r) => [r.ref, r.state, r.problem.errors])).toEqual([[REF, 'attention', { depth_top: ['No'] }]])
  })

  it('keeps what is typed while a request is put together', async () => {
    const other = '22222222-2222-4222-8222-222222222222'
    await store.saveSample(1, REF, form({ field_code: 'F-1' }), { draft: false })
    await store.saveSample(1, other, form({ field_code: 'old' }), { draft: false })
    let typed = null
    const stop = store.subscribe(() => { if (store.record(REF).sent) { stop(); typed = store.saveSample(1, other, form({ field_code: 'new' }), { draft: false }) } })
    await sync.run()
    await typed
    await sync.run()
    expect(server.data.samples.map((s) => s.field_code).sort()).toEqual(['F-1', 'new'])
  })

  it('does not put an older answer over a newer state of the visit', async () => {
    const { get } = server.api
    let release
    server.api.get = async (...args) => {
      const answer = await get(...args)
      server.api.get = get
      await new Promise((r) => { release = r })
      return answer
    }
    const slow = sync.refresh(1)
    await new Promise((r) => { setTimeout(r, 5) })
    server.data.visit.start_note = 'newer'
    time += 1000
    await sync.refresh(1)
    release()
    await slow
    expect(store.pack(1).data.visit.start_note).toBe('newer')
  })

  it('sends each alone when the whole request was refused', async () => {
    for (const n of ['4', '5', '6']) await store.saveSample(1, REF.replaceAll('1', n), form(), { draft: false })
    server.before = (url, body) => { if (url === '/sync/batch' && (body.items.length > 1 || body.items[0]?.uuid.startsWith('5'))) throw fail(422, { message: 'Wrong', errors: {} }) }
    await sync.run()
    expect(server.data.samples).toHaveLength(2)
    expect(store.records().map((r) => [r.ref[0], r.state])).toEqual([['5', 'attention']])
  })

  it('puts 120 records into few requests', async () => {
    for (let i = 0; i < 120; i++) await store.add(1, 'custody', { container: '#1', type: 'checked' })
    await sync.run()
    expect(server.batches.map((b) => b.length)).toEqual([50, 50, 20])
  })

  it('goes on with a photo where it stopped', async () => {
    const size = 2_500_000
    await store.addPhoto(1, { bytes: new Uint8Array(size).buffer, size, type: 'image/jpeg', site: site(), category: 'site_overview', source: 'camera' })
    let pieces = 0
    server.after = (url) => { if (url.startsWith('/sync/photos/') && ++pieces === 2) throw fail() }
    await sync.run()
    expect(states()).toEqual(['waiting'])
    await sync.run()
    expect(pieces).toBe(3)
    expect([...server.photos.values()].map((p) => p.got)).toEqual([size])
    expect(store.records()).toEqual([])
  })

  it('keeps photos for Wi-Fi, and sends everything else', async () => {
    options.photos = 'ask'
    await store.addPhoto(1, { bytes: new Uint8Array(3).buffer, size: 3, type: 'image/jpeg', site: site(), category: 'site_overview', source: 'camera' })
    await store.saveSample(1, REF, form(), { draft: false })
    await sync.run()
    expect(server.log).toEqual([REF])
    expect(sync.get().ask).toBe(true)
  })

  it('asks for the login and keeps everything; another user cannot send it', async () => {
    await store.saveSample(1, REF, form(), { draft: false })
    server.before = () => { throw fail(401) }
    await sync.run()
    expect([sync.get().login, states()]).toEqual([true, ['waiting']])
    server.before = () => {}
    server.user = 99
    await sync.run()
    expect([sync.get().login, server.batches]).toEqual([true, []])
    server.user = ME.id
    await sync.run()
    expect([sync.get().login, server.log]).toEqual([false, [REF]])
  })

  it('never throws away what was held or refused', async () => {
    await store.saveSample(1, REF, form(), { draft: false })
    server.refuse = () => ({ status: 'held', code: 'project_stopped', message: 'A Project Manager decides.' })
    await sync.run()
    expect(states()).toEqual(['held'])
    const [key] = server.answers.keys()
    server.answers.set(key, { key, status: 'refused', code: 'not_accepted', message: 'Too late' })
    await sync.run()
    expect(store.records()[0]).toMatchObject({ state: 'refused', problem: { message: 'Too late' } })
    await expect(store.removePackage(1)).rejects.toThrow()
  })

  it('deletes a visit days after its work, and never one with waiting records', async () => {
    time = NOW + 30 * 86400000
    await store.saveSample(1, REF, form(), { draft: true })
    await sync.run()
    expect(store.packages()).toHaveLength(1)
    await store.drop(store.records())
    await sync.run()
    expect(store.packages()).toEqual([])
  })
})

describe('two phones', () => {
  beforeEach(async () => {
    await store.saveSample(1, REF, form({ notes: 'a', weather: 'sun' }), { draft: false })
    await sync.run()
  })
  const elsewhere = (patch) => { server.data.samples = server.data.samples.map((s) => ({ ...s, ...patch, version: s.version + 1 })) }

  it('changed different fields: both stay', async () => {
    await store.saveSample(1, REF, { ...store.sampleForm(1, REF), notes: 'mine' }, { draft: false })
    elsewhere({ weather: 'rain' })
    await sync.run()
    expect(server.data.samples[0]).toMatchObject({ notes: 'mine', weather: 'rain' })
    expect(store.records()).toEqual([])
  })

  it('changed the same field: the person chooses, and the other value is told to the server', async () => {
    await store.saveSample(1, REF, { ...store.sampleForm(1, REF), notes: 'mine', weather: 'fog' }, { draft: false })
    elsewhere({ notes: 'theirs' })
    await sync.run()
    const [record] = store.records()
    expect(record).toMatchObject({ state: 'attention', conflicts: [{ path: 'notes', mine: 'mine', theirs: 'theirs' }] })
    expect(server.data.samples[0]).toMatchObject({ notes: 'theirs', weather: 'sun' })
    await store.chooseValue(record.uuid, 'notes', 'theirs')
    await sync.run()
    expect(server.data.samples[0]).toMatchObject({ notes: 'theirs', weather: 'fog' })
    expect(server.batches.at(-1)[0].values.conflicts).toEqual([{ field: 'notes', kept: 'theirs', lost: 'mine' }])
  })

  it('changed containers', () => {
    const start = { ...form(), containers: ['a', 'b', 'c'].map((ref) => ({ ...blankContainer(), ref, amount: '1' })) }
    const edit = (changes) => ({ ...start, containers: start.containers.filter((c) => changes[c.ref] !== null).map((c) => ({ ...c, ...changes[c.ref] })) })
    const { values, conflicts } = mergeField(start, edit({ a: { amount: '2' }, b: null }), { ...edit({ a: { purpose: 'x' }, b: { amount: '3' }, c: null }) })
    expect(values.containers.map((c) => [c.ref, c.amount, c.purpose])).toEqual([['a', '2', 'x']])
    expect(conflicts.map((c) => c.path)).toEqual(['containers.b'])
  })
})
