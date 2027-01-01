import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { act, fireEvent, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { inOrganization, makeOrganization, makeProject, makeUser, page, renderApp, reply } from './app.jsx'

/** What the live server would send: tell('tracking.changed', message). */
const wires = vi.hoisted(() => ({ list: [], state: null }))
vi.mock('pusher-js', () => ({ default: class {} }))
vi.mock('laravel-echo', () => ({
  default: class {
    connector = { pusher: { connection: { state: 'connected', bind: (_name, fn) => { wires.state = fn }, unbind: () => {} } } }
    private(name) { return { subscription: { subscribed: true, bind: () => {}, unbind: () => {} }, listen: (event, fn) => wires.list.push({ name, event, fn }), stopListening: (event, fn) => { wires.list = wires.list.filter((w) => w.fn !== fn) } } }
    leave(name) { wires.list = wires.list.filter((w) => w.name !== name) }
    disconnect() {}
  },
}))
const tell = (event, message) => act(async () => { wires.list.filter((w) => w.event === `.${event}.changed`).forEach((w) => w.fn(message)) })

const CODE = 'YY3UZK79T27'
const ORG = makeOrganization(1, 'River Institute', 'member')
const PROJECT = makeProject(7, 'Buriganga 2026')
const NOW = '2026-06-15T10:00:00+00:00'
const container = (extra = {}, sample = {}) => ({
  id: 11, number: 2, type: 'hdpe_bottle', removed: false, preservation: { method: 'acidified', chemical: 'HNO3', temperature: 4 }, holder: null, last_location: null, last_condition: null, last_event_at: null, last_event_id: null, prints: 1,
  sample: { id: 3, sample_code: 'MI-2026-001-SW-0003', field_code: 'B-17', sample_type: 'surface_water', status: 'collected', laboratory_status: 'not_sent', ended: false, collection_date: '2026-06-14', collection_time: '09:30', collected_timezone: 'Asia/Dhaka', planned_date: null, depth_top: 50, depth_bottom: null, depth_unit: 'cm', depth_reference: 'water', holding_ends_at: '2026-06-20T03:30:00Z', holding_not_set: [], version: 4, ...sample },
  project: { id: 7, name: PROJECT.name, project_code: PROJECT.project_code }, sampling_site: { id: 2, site_code: 'ST-0002', site_name: 'Sadarghat' }, ...extra,
})
const ALL = { custody: true, print: true, link: true, replace: true, export: true }
const NONE = { custody: false, print: false, link: false, replace: false, export: false }
const answer = (data, meta = {}) => reply.success(data, { ...meta, server_time: NOW })
const scan = (c, can = ALL, code = {}) => answer({ code: { id: 5, text: CODE, status: 'active', replaced_at: null, replace_reason: null, ...code }, container: c, can, gap_hours: 24 })
const now = (c, can = ALL) => answer({ container: c, can, gap_hours: 24 })
const OPTIONS = {
  locations: ['Cold room', 'Car 2'], holders: [], sites: [], gap_hours: 24, limits: { width: [20, 210], height: [10, 297] }, container_types: ['hdpe_bottle'], can: { print: true, link: true, track: true, preprint: true },
  types: [['taken', 'Taken into custody'], ['moved', 'Moved to location', true], ['stored', 'Placed in storage', true], ['checked', 'Checked']].map(([value, label, needs = false]) => ({ value, label, needs_location: needs })),
  conditions: [['good', 'Good', false], ['damaged', 'Damaged', true], ['leaking', 'Leaking', true], ['seal_broken', 'Seal broken', true]].map(([value, label, problem]) => ({ value, label, problem })),
  sizes: [{ value: 'small', label: 'Small label, 50 × 25 mm', width: 50, height: 25 }, { value: 'bottle', label: 'Bottle label, 100 × 50 mm', width: 100, height: 50 }, { value: 'a4', label: 'A4 sheet', width: 63.5, height: 38.1 }, { value: 'custom', label: 'Custom size', width: null, height: null }],
}
const LIVE = { 'GET /broadcasting/config': reply.success({ live: { key: 'k', host: 'localhost', port: 8090, scheme: 'http' } }) }
const TRACK = ['projects.view', 'samples.view', 'samples.track', 'samples.print_labels']
const open = (path, routes = {}, permissions = TRACK, user = {}) => renderApp(path.startsWith('/') ? path : `/dashboard/${path}`, makeUser('researcher', permissions, user), inOrganization(ORG, {
  'GET /projects': page([PROJECT]), 'GET /projects/7': reply.success(PROJECT), [`GET /scan/${CODE}`]: scan(container()), 'GET /containers/11': now(container()), 'GET /projects/7/tracking-options': reply.success(OPTIONS),
  'GET /samples/options': reply.success({ holding_warning_hours: 48, statuses: [], types: [] }), 'GET /projects/7/samples/options': reply.success({ holding_warning_hours: 48, statuses: [], types: [], visits: [{ id: 9, start_date: '2026-06-14', plan: 'June round' }], sites: [] }), ...routes,
}))
const calls = (app, key) => app.calls.filter((c) => c.key === key)
const click = async (name, role = 'button') => userEvent.click(await screen.findByRole(role, { name }))
const device = (text, target = document.body) => act(async () => { for (const key of [...text, 'Enter']) fireEvent.keyDown(target, { key }) })
// Pasted: typing without pauses looks like a USB scanner, which would send the code a second time.
const enter = async (text) => { await userEvent.click(await screen.findByLabelText(/Code on the label/)); await userEvent.paste(text); await userEvent.click(screen.getByRole('button', { name: /^(Find|Add)$/ })) }

beforeEach(() => { localStorage.clear(); wires.list = [] })
afterEach(() => { vi.useRealTimers() })

describe('scan', () => {
  test('a typed code shows the container and only the allowed actions', async () => {
    await open('scan')
    await enter('yy3u zk79-t27')
    expect(await screen.findByRole('heading', { name: 'MI-2026-001-SW-0003' })).toBeTruthy()
    expect(window.location.pathname).toBe(`/dashboard/scan/${CODE}`)
    expect(screen.getByText('Sadarghat (ST-0002)')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'I have this sample' })).toBeTruthy()
  })

  test('a Viewer sees the sample without actions', async () => {
    await open(`scan/${CODE}`, { [`GET /scan/${CODE}`]: scan(container(), NONE), 'GET /containers/11': now(container(), NONE) }, ['projects.view', 'samples.view'])
    await screen.findByRole('heading', { name: 'MI-2026-001-SW-0003' })
    for (const name of [/I have/, /Record custody/, /Replace/, /Link a/]) expect(screen.queryByRole('button', { name })).toBeNull()
    expect(screen.queryByRole('link', { name: 'Print label' })).toBeNull()
  })

  test('codes of others and unsafe links are refused and never opened', async () => {
    const app = await open('scan')
    await screen.findByLabelText(/Code on the label/)
    for (const text of ['https://evil.example/s/YY3UZK79T27', 'javascript:alert(1)//aaa']) {
      await device(text)
      expect(screen.getByText('This is not a MetalIndex label. Nothing was opened.')).toBeTruthy()
    }
    expect(app.calls.some((c) => c.key.includes('/scan/'))).toBe(false)
    expect(window.location.pathname).toBe('/dashboard/scan')
  })

  test('a keyboard scanner works from any field and leaves the field as it was', async () => {
    await open('scan')
    const field = await screen.findByLabelText(/Code on the label/)
    await userEvent.type(field, 'ab')
    await new Promise((resolve) => { setTimeout(resolve, 80) })
    await act(async () => { for (const key of CODE) { fireEvent.keyDown(field, { key }); fireEvent.change(field, { target: { value: field.value + key } }) } fireEvent.keyDown(field, { key: 'Enter' }) })
    await screen.findByRole('heading', { name: 'MI-2026-001-SW-0003' })
    expect(screen.getByLabelText(/Code on the label/).value).toBe('ab')
  })

  test('an unknown code: the same words as for a sample of others', async () => {
    await open(`scan/${CODE}`, { [`GET /scan/${CODE}`]: reply.failure(404, 'Sample not found.') })
    expect(await screen.findByText('Sample not found.')).toBeTruthy()
  })

  test('a replaced label and a lost sample give a warning', async () => {
    await open(`scan/${CODE}`, { [`GET /scan/${CODE}`]: scan(container({}, { status: 'lost' }), ALL, { status: 'replaced', replace_reason: 'Torn off' }), 'GET /containers/11': now(container({}, { status: 'lost' })) })
    expect(await screen.findByText(/This label was replaced: Torn off/)).toBeTruthy()
    expect(screen.getByText('This sample is recorded as lost.')).toBeTruthy()
  })

  test('the link of a label asks for the login and comes back', async () => {
    await renderApp(`/s/${CODE}`, null)
    await waitFor(() => expect(window.location.pathname).toBe('/login'))
    expect(window.history.state.usr.from).toBe(`/dashboard/scan/${CODE}`)
  })

  test('an unused pre-printed label is linked to a chosen container', async () => {
    const app = await open(`scan/${CODE}`, { [`GET /scan/${CODE}`]: answer({ code: { id: 5, text: CODE, status: 'unused', replaced_at: null, replace_reason: null }, container: null, project: container().project, can: { ...NONE, link: true }, gap_hours: 24 }), 'GET /projects/7/containers': page([container({ prints: 0 })]), 'POST /containers/11/codes': reply.success({}) })
    await click('Link to MI-2026-001-SW-0003, container 2')
    await userEvent.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Link' }))
    await waitFor(() => expect(calls(app, 'POST /containers/11/codes')[0].data).toEqual({ code: CODE, reason: null }))
  })

  test('another person takes it: the page shows the new holder without a refresh', async () => {
    const app = await open(`scan/${CODE}`, LIVE)
    await screen.findByRole('heading', { name: 'MI-2026-001-SW-0003' })
    await waitFor(() => expect(wires.list.some((w) => w.event === '.tracking.changed')).toBe(true))
    const taken = container({ holder: { id: 2, name: 'Salma Soil' }, last_event_id: 40, last_event_at: NOW, last_location: 'Car 2' })
    app.on('GET /containers/11', now(taken))
    app.on(`GET /scan/${CODE}`, scan(taken))
    await tell('tracking', { id: 3, type: 'custody', version: 40 })
    expect(await screen.findByText('Salma Soil has this container now.')).toBeTruthy()
    // Repeated and older messages ask for nothing.
    await new Promise((resolve) => { setTimeout(resolve, 200) })
    const before = calls(app, 'GET /containers/11').length
    await tell('tracking', { id: 3, type: 'custody', version: 40 })
    await tell('tracking', { id: 3, type: 'custody', version: 39 })
    await tell('tracking', { id: 99, type: 'custody', version: 41 })
    await new Promise((resolve) => { setTimeout(resolve, 200) })
    expect(calls(app, 'GET /containers/11').length).toBe(before)
  })
})

describe('custody', () => {
  test('after my own save, the next person who takes it replaces my message', async () => {
    const mine = container({ holder: { id: 1, name: 'Me' }, last_event_id: 40, last_event_at: NOW })
    const app = await open(`scan/${CODE}`, { ...LIVE, 'POST /containers/11/custody-events': { status: 201, body: { success: true, message: 'Saved: Taken into custody.', data: { event: { id: 40 }, container: mine } } } })
    await click('I have this sample')
    app.on('GET /containers/11', now(mine))
    await click('Save')
    expect(await screen.findByText('Saved: Taken into custody.')).toBeTruthy()
    await tell('tracking', { id: 3, type: 'custody', version: 40 })
    await new Promise((resolve) => { setTimeout(resolve, 100) })
    expect(screen.getByText('Saved: Taken into custody.')).toBeTruthy()
    app.on('GET /containers/11', now(container({ holder: { id: 2, name: 'Salma Soil' }, last_event_id: 41, last_event_at: NOW })))
    await tell('tracking', { id: 3, type: 'custody', version: 41 })
    expect(await screen.findByText('Salma Soil has this container now.')).toBeTruthy()
    expect(screen.queryByText('Saved: Taken into custody.')).toBeNull()
  })

  test('a failed save says so, and Retry sends the same key', async () => {
    const app = await open(`scan/${CODE}`, { 'POST /containers/11/custody-events': reply.failure(500, 'Server error.') })
    await click('I have this sample')
    await click('Save')
    expect(await screen.findByText('Not saved. Server error.')).toBeTruthy()
    app.on('POST /containers/11/custody-events', { status: 201, body: { success: true, message: 'Saved: Taken into custody.', data: {} } })
    await click('Retry')
    expect(await screen.findByText('Saved: Taken into custody.')).toBeTruthy()
    const [first, second] = calls(app, 'POST /containers/11/custody-events')
    expect(first.data.request_key).toBe(second.data.request_key)
    expect(first.data).toMatchObject({ type: 'taken' })
  })

  test('somebody else was faster: the new holder is shown, and a transfer is needed', async () => {
    const app = await open(`scan/${CODE}`, { 'POST /containers/11/custody-events': reply.failure(409, 'Salma Soil has this container now. Look at it again and confirm.') })
    await click('I have this sample')
    const theirs = now(container({ holder: { id: 2, name: 'Salma Soil' }, last_event_id: 40, last_event_at: NOW }))
    app.on('GET /containers/11', theirs)
    await click('Save')
    const dialog = await screen.findByRole('dialog')
    await waitFor(() => expect(within(dialog).getByText(/It changes hands with a transfer that the receiver accepts/)).toBeTruthy())
    // Seeing it is still allowed.
    await userEvent.click(within(dialog).getByRole('radio', { name: /Checked/ }))
    app.on('POST /containers/11/custody-events', { status: 201, body: { success: true, message: 'Saved.', data: {} } })
    await click('Retry')
    await waitFor(() => expect(calls(app, 'POST /containers/11/custody-events')[1]?.data).toMatchObject({ holder_seen: 2, type: 'checked' }))
  })

  test('damage needs a note, and a move needs a place', async () => {
    const app = await open(`scan/${CODE}`)
    await click('Record custody')
    await userEvent.click(await screen.findByRole('radio', { name: /Moved to location/ }))
    await userEvent.selectOptions(screen.getByLabelText(/Condition/), 'leaking')
    await click('Save')
    expect(await screen.findByText('Say where it is now.')).toBeTruthy()
    expect(screen.getByText('Describe what is wrong.')).toBeTruthy()
    expect(calls(app, 'POST /containers/11/custody-events').length).toBe(0)
  })

  test('a scan while the form is open is refused with a message', async () => {
    await open(`scan/${CODE}`)
    await click('I have this sample')
    await device(CODE)
    expect(await screen.findByText(/The scan was not used/)).toBeTruthy()
  })
})

const item = (id, extra = {}) => ({ container_id: id, number: 1, type: 'hdpe_bottle', sample_id: id, sample_code: `S-${id}`, sample_type: 'soil', status: 'stored', holder: null, last_location: null, expected: true, found_at: null, found_by: null, ...extra })
const checkList = (version, items, extra = {}) => {
  const n = (fn) => items.filter(fn).length
  return { id: 4, project_id: 7, kind: 'check', name: 'Fridge 2', status: 'open', version, created_by: 'Rahim Uddin', created_at: NOW, closed_at: null, can: { scan: true }, hidden: 0, items, counts: { expected: n((i) => i.expected), found: n((i) => i.expected && i.found_at), missing: n((i) => i.expected && !i.found_at), unexpected: n((i) => !i.expected) }, ...extra }
}

describe('check list', () => {
  test('counts what was found, also by somebody else, and never goes back to an older answer', async () => {
    const app = await open('check-lists/4', { ...LIVE, 'GET /check-lists/4': answer(checkList(1, [item(1), item(2)])), 'POST /check-lists/4/scans': reply.success({ result: 'found', container: { id: 1, number: 1, sample_code: 'S-1' }, list: checkList(2, [item(1, { found_at: NOW, found_by: 'Rahim Uddin' }), item(2)]) }) })
    expect(await screen.findByRole('button', { name: '2 Missing' })).toBeTruthy()
    await waitFor(() => expect(wires.list.some((w) => w.event === '.tracking.changed')).toBe(true))
    const release = app.hold('POST /check-lists/4/scans')
    await device(CODE)
    expect(await screen.findByText('Sending…')).toBeTruthy()
    // Meanwhile the other person finds the second one: version 3 arrives first.
    const both = checkList(3, [item(1, { found_at: NOW, found_by: 'Rahim Uddin' }), item(2, { found_at: NOW, found_by: 'Salma Soil' })])
    app.on('GET /check-lists/4', answer(both))
    await tell('tracking', { id: 4, type: 'list', version: 3 })
    expect(await screen.findByRole('button', { name: '0 Missing' })).toBeTruthy()
    release()
    expect((await screen.findAllByText(/S-1, container 1/)).length).toBeGreaterThan(0)
    expect(screen.getByRole('button', { name: '0 Missing' })).toBeTruthy()
    expect(screen.queryByText('Sending…')).toBeNull()
  })

  test('a scan that was not saved stays on the list with Retry', async () => {
    const app = await open('check-lists/4', { 'GET /check-lists/4': answer(checkList(1, [item(1)])), 'POST /check-lists/4/scans': reply.failure(500, 'Server error.') })
    await enter(CODE)
    expect(await screen.findByText('Failed: Server error.')).toBeTruthy()
    app.on('POST /check-lists/4/scans', reply.success({ result: 'found', container: { id: 1, number: 1, sample_code: 'S-1' }, list: checkList(2, [item(1, { found_at: NOW, found_by: 'Rahim Uddin' })]) }))
    await click('Retry')
    expect(await screen.findByRole('button', { name: '1 Found' })).toBeTruthy()
  })

  test('a batch: one action for all, with the result of each', async () => {
    const batch = checkList(3, [item(1, { expected: false, found_at: NOW, found_by: 'Rahim Uddin' }), item(2, { expected: false, found_at: NOW, found_by: 'Rahim Uddin' })], { kind: 'batch', name: 'Batch 1' })
    const app = await open('batch-scan/4', { 'GET /check-lists/4': answer(batch), 'POST /custody-events/batch': reply.success([{ container_id: 1, ok: true, code: null, message: null }, { container_id: 2, ok: false, code: 'holder_changed', message: 'Salma Soil has this container now.' }], { done: 1, failed: 1 }) })
    await click('Record custody of all 2')
    await click('Save')
    expect(await screen.findByText('1 of 2 containers saved.')).toBeTruthy()
    expect(screen.getByText(/Salma Soil has this container now/)).toBeTruthy()
    expect(calls(app, 'POST /custody-events/batch')[0].data.items).toEqual([{ container_id: 1, holder_seen: null }, { container_id: 2, holder_seen: null }])
  })
})

const event = (id, extra = {}) => ({ id, type: 'taken', title: 'Taken into custody', at: NOW, person: 'Rahim Uddin', user_id: 1, location: 'Car 2', condition: 'good', temperature: null, note: null, corrects_id: null, did_not_happen: false, latitude: null, longitude: null, gps_accuracy: null, device_at: null, has_photo: false, container: { id: 11, number: 2 }, sample: null, ...extra })
const entry = (id, title, extra = {}) => ({ key: `custody-${id}`, kind: 'custody', id, at: NOW, title, person: 'Rahim Uddin', container_id: 11, container: 2, note: null, details: null, event: event(id), corrects: null, corrected_by: null, gap_seconds: null, ...extra })
const timeline = (entries) => answer({ entries, containers: [{ ...container(), can: ALL }] }, { total: entries.length, timezone: 'Asia/Dhaka', gap_hours: 24, can_export: false, manages: false })
const SAMPLE = {
  id: 3, sample_code: 'MI-2026-001-SW-0003', version: 4, project: { id: 7, name: PROJECT.name, project_code: 'MI' }, sampling_site: { id: 2, site_code: 'ST-0002', site_name: 'Sadarghat' }, sample_type: 'surface_water', status: 'collected', laboratory_status: 'not_sent', qc_kind: 'normal', warnings: [], collected_at: '2026-06-14T03:30:00Z', entered_at: '2026-06-14T04:00:00Z',
  can: { update: false, delete: false, correct: false, next: [], back: null },
}

test('a short gap in the network that the connection survived ends with Live, and what was missed is loaded', async () => {
  const app = await open('samples/3?tab=timeline', { ...LIVE, 'GET /samples/3': reply.success(SAMPLE), 'GET /samples/3/timeline': timeline([entry(1, 'Taken into custody')]) })
  expect((await screen.findAllByText('Live')).length).toBeGreaterThan(0)
  await act(async () => { window.dispatchEvent(new Event('offline')) })
  expect((await screen.findAllByText('Offline')).length).toBeGreaterThan(0)
  const before = calls(app, 'GET /samples/3/timeline').length
  await act(async () => { window.dispatchEvent(new Event('online')) })
  expect((await screen.findAllByText('Live')).length).toBeGreaterThan(0)
  await waitFor(() => expect(calls(app, 'GET /samples/3/timeline').length).toBeGreaterThan(before))
})

test('the timeline: new entries wait until the reader asks for them', async () => {
  const app = await open('samples/3?tab=timeline', { ...LIVE, 'GET /samples/3': reply.success(SAMPLE), 'GET /samples/3/timeline': timeline([entry(1, 'Taken into custody', { gap_seconds: 180000 })]) })
  expect(await screen.findByText(/nothing was recorded for 2 d 2 h/)).toBeTruthy()
  await waitFor(() => expect(wires.list.some((w) => w.event === '.tracking.changed')).toBe(true))
  app.on('GET /samples/3/timeline', timeline([entry(2, 'Placed in storage'), entry(1, 'Taken into custody')]))
  await tell('tracking', { id: 3, type: 'custody', version: 2 })
  expect(await screen.findByText(/1 new entry\./)).toBeTruthy()
  expect(screen.queryByText('Placed in storage')).toBeNull()
  await click('Show')
  expect(await screen.findByText('Placed in storage')).toBeTruthy()
})

test('a correction is a new entry; the first one stays', async () => {
  const app = await open('samples/3?tab=timeline', { 'GET /samples/3': reply.success(SAMPLE), 'GET /samples/3/timeline': timeline([entry(1, 'Taken into custody')]), 'POST /custody-events/1/correct': reply.success({}) })
  await click('Correct Taken into custody, container 2')
  await userEvent.click(await screen.findByRole('checkbox', { name: 'This did not happen' }))
  await userEvent.type(screen.getByLabelText(/What was wrong/), 'Wrong bottle')
  app.on('GET /samples/3/timeline', timeline([entry(2, 'Correction: "Taken into custody" did not happen', { kind: 'correction', corrects: 'custody-1' }), entry(1, 'Taken into custody', { corrected_by: 'custody-2' })]))
  await click('Save correction')
  expect(await screen.findByText(/^Corrects/)).toBeTruthy() // own entries do not wait
  expect(calls(app, 'POST /custody-events/1/correct')[0].data).toMatchObject({ did_not_happen: true, note: 'Wrong bottle' })
})

const batch = (extra) => ({ id: 8, project_id: 7, kind: 'containers', reprint_of_id: null, reprints: 0, unused: 0, status: 'queued', total: 1, processed: 0, settings: { size: 'bottle', width: null, height: null, symbols: 'both', fields: [], start: 1 }, size: 'Bottle label, 100 × 50 mm', created_by: 'Rahim Uddin', created_at: NOW, has_file: false, can_reprint: true, ...extra })
const CHECK = { count: 1, max: 1000, per_sheet: 1, pages: 1, warnings: [{ code: 'local', message: 'The address of the app is localhost.' }], layout: { width: 100, height: 50, qr: { x: 2, y: 2, w: 20, h: 20, side: 20 }, bar: { x: 2, y: 30, w: 96, h: 12, module: 0.5 }, code: { x: 2, y: 44, w: 96, h: 3 }, text: { x: 24, y: 2, w: 70, h: 26 } }, lines: [{ text: 'MI-2026-001-SW-0003', bold: true }] }

test('labels: warnings before printing, live progress, and the file', async () => {
  const app = await open('labels?project_id=7&container_ids=11', { ...LIVE, 'GET /projects/7/containers': page([container()]), 'GET /projects/7/labels': page([]), 'POST /projects/7/labels/check': reply.success(CHECK), 'POST /projects/7/labels': { status: 202, body: { success: true, message: 'The label file is being made.', data: batch() } } })
  expect(await screen.findByText('The address of the app is localhost.')).toBeTruthy()
  app.on('GET /projects/7/labels', page([batch({ status: 'running' })]))
  await click('Make 1 label')
  expect(await screen.findByRole('progressbar', { name: 'Labels made' })).toBeTruthy()
  expect(calls(app, 'POST /projects/7/labels')[0].data).toMatchObject({ container_ids: [11], size: 'bottle', symbols: 'both' })
  app.on('GET /projects/7/labels', page([batch({ status: 'completed', processed: 1, has_file: true })]))
  await tell('tracking', { id: 8, type: 'label', version: 1000 })
  expect(await screen.findByRole('button', { name: 'Download label file 8' })).toBeTruthy()
})

test('the tracking board can be paused', async () => {
  const board = (n) => answer({ counts: { containers: n, held: 0, untracked: n, gaps: 0, holding: 0, problems: 0 }, by_holder: [{ id: null, name: null, tracked: false, count: n }], by_location: [], gaps: [], holding: [], problems: [], events: [], gap_hours: 24 })
  const app = await open('tracking-board?project_id=7', { ...LIVE, 'GET /projects/7/tracking-board': board(3), 'GET /projects/7/containers': page([container()]) })
  expect(await screen.findByText('Not recorded yet', { selector: 'span.min-w-0' })).toBeTruthy()
  await waitFor(() => expect(wires.list.some((w) => w.event === '.tracking.changed')).toBe(true))
  await click('Pause')
  await waitFor(() => expect(screen.getByRole('button', { name: 'Continue' })).toBeTruthy())
  const before = calls(app, 'GET /projects/7/tracking-board').length
  await tell('tracking', { id: 3, type: 'custody', version: 50 })
  expect(await screen.findByText('Paused. 1 change waiting.')).toBeTruthy()
  expect(calls(app, 'GET /projects/7/tracking-board').length).toBe(before)
  await click('Continue')
  await waitFor(() => expect(calls(app, 'GET /projects/7/tracking-board').length).toBe(before + 1))
})

test('a message for this person shows up on every page', async () => {
  const app = await open('profile', LIVE)
  await waitFor(() => expect(wires.list.some((w) => w.event === '.tracking.changed')).toBe(true))
  const before = calls(app, 'GET /research/summary').length
  await tell('tracking', { id: 12, type: 'notice', version: 12 })
  expect(await screen.findByRole('link', { name: 'Open notifications' })).toBeTruthy()
  await waitFor(() => expect(calls(app, 'GET /research/summary').length).toBe(before + 1))
})

test('pages of the menu follow the permissions', async () => {
  await open('preprinted-labels', {}, ['projects.view', 'samples.view'])
  await waitFor(() => expect(screen.queryByRole('heading', { name: 'Pre-printed labels' })).toBeNull())
  const menu = within((await screen.findAllByRole('navigation', { name: 'Dashboard' }))[0])
  expect(menu.getByRole('link', { name: 'Scan' })).toBeTruthy()
  expect(menu.queryByRole('link', { name: 'Print labels' })).toBeNull()
})
