import { beforeEach, describe, expect, test, vi } from 'vitest'
import { act, fireEvent, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { inOrganization, makeOrganization, makeProject, makeUser, page, renderApp, reply } from './app.jsx'
import { listOf, treeOf } from '../lib/custody.js'

/** What the live server would send: tell(message). */
const wires = vi.hoisted(() => ({ list: [] }))
vi.mock('pusher-js', () => ({ default: class {} }))
vi.mock('laravel-echo', () => ({
  default: class {
    connector = { pusher: { connection: { state: 'connected', bind: () => {}, unbind: () => {} } } }
    private(name) { return { subscription: { subscribed: true, bind: () => {}, unbind: () => {} }, listen: (event, fn) => wires.list.push({ name, event, fn }), stopListening: (event, fn) => { wires.list = wires.list.filter((w) => w.fn !== fn) } } }
    leave(name) { wires.list = wires.list.filter((w) => w.name !== name) }
    disconnect() {}
  },
}))
const tell = (message) => act(async () => { wires.list.filter((w) => w.event === '.tracking.changed').forEach((w) => w.fn(message)) })
const channels = () => [...new Set(wires.list.map((w) => w.name))]

const ORG = makeOrganization(1, 'River Institute', 'member')
const PROJECT = makeProject(7, 'Buriganga 2026')
const NOW = '2026-06-15T10:00:00+00:00'
const answer = (data, meta = {}) => reply.success(data, { ...meta, server_time: NOW })
const CAN = { edit: false, send: false, accept: false, refuse: false, cancel: false, receive: false, pick_up: false, hand_over: false, photo: false, resolve: false, explain: false, export: false }
const item = (n, extra = {}) => ({
  id: n, container_id: n, sample_id: 3, sample_code: 'MI-2026-001-SW-0003', number: n, type: 'hdpe_bottle', sample_type: 'surface_water', amount: 500, unit: 'mL', cooler: null, status: 'collected', ended: false, holding_ends_at: null, holding_not_set: [], holding_minutes_left: null,
  preservation_method: null, preservation_ph: null, seal_number: null, result: null, result_label: null, reason: null, condition: null, open: true, counted_at: null, counted_by: null, seal_state: null, arrival_temperature: null, temperature_ok: null, thermometer: null, laboratory_number: null, ph: null, ...extra,
})
const transfer = (extra = {}, can = {}) => {
  const items = extra.items ?? [item(1), item(2)]
  return {
    id: 5, number: 'TR-2026-0005', version: 3, type: 'person', type_label: 'Person to person', state: 'sent', project: { id: 7, name: PROJECT.name, project_code: PROJECT.project_code }, sender: { id: 2, name: 'Salma Soil' }, receiver: null, to_user: { id: 1, name: 'Rahim Uddin' }, to_laboratory: null, to_laboratory_id: null,
    to_place: null, to_location: null, from_laboratory: null, from_location: null, sent_at: NOW, picked_up_at: null, completed_at: null, planned_departure_at: null, planned_arrival_at: null, metals: [], reason: null, warning_reason: null, notes: null, stop_reason: null, transport_method: null, carrier_name: null,
    tracking_number: null, carrier_person: null, carrier_proof: null, cooler: null, cooling_method: null, departure_temperature: null, seals: [], outside_name: null, outside_organization: null, outside_proof: null, problems: [], temperatures: [], signatures: [], photos: [],
    laboratory: { number_by_format: false, temperature_min: null, temperature_max: null }, containers: items.length, open: items.filter((i) => i.open).length, ...extra, items, can: { ...CAN, ...can },
  }
}
const PERMISSIONS = ['projects.view', 'samples.view', 'samples.track', 'samples.transfer', 'samples.review', 'laboratories.view']
const LIVE = { 'GET /broadcasting/config': reply.success({ live: { key: 'k', host: 'localhost', port: 8090, scheme: 'http' } }) }
const open = (path, routes = {}, permissions = PERMISSIONS) => renderApp(`/dashboard/${path}`, makeUser('researcher', permissions), inOrganization(ORG, { 'GET /projects': page([PROJECT]), 'GET /projects/7': reply.success(PROJECT), 'GET /storage-places': answer({ places: [] }), ...routes }))
const sent = (app, key) => app.calls.filter((c) => c.key === key).map((c) => c.data)
const click = async (name) => userEvent.click(await screen.findByRole('button', { name }))
const fill = (label, value) => fireEvent.change(screen.getByLabelText(label), { target: { value } })
const sign = () => { fireEvent.change(screen.getByLabelText('How'), { target: { value: 'typed' } }); fireEvent.click(screen.getByRole('checkbox', { name: /^I / })) }

beforeEach(() => {
  localStorage.clear()
  wires.list = []
  HTMLCanvasElement.prototype.getContext = () => new Proxy({}, { get: (all, key) => all[key] ?? (() => {}) })
})

test('seals in one field, and parents before their children', () => {
  expect(listOf(' S1, S2\nS1;\n S3 ')).toEqual(['S1', 'S2', 'S3'])
  expect(treeOf([{ id: 3, parent_id: 2 }, { id: 1, parent_id: null }, { id: 2, parent_id: 1 }, { id: 9, parent_id: 99 }]).map(([row, depth]) => [row.id, depth])).toEqual([[1, 0], [2, 1], [3, 2], [9, 0]])
})

describe('transfer', () => {
  test('a warning needs a reason, and the signature goes with the sending', async () => {
    const draft = transfer({ state: 'draft', sent_at: null, sender: { id: 1, name: 'Rahim Uddin' }, to_user: { id: 2, name: 'Salma Soil' } }, { send: true })
    const app = await open('custody/transfers/5', { 'GET /transfers/5': answer(draft), 'POST /transfers/5/check': reply.success({ errors: [], warnings: [], items: { 2: { errors: [], warnings: ['The holding time is not set.'] } } }), 'POST /transfers/5/send': reply.success({ ...draft, state: 'sent', can: CAN }) })
    await click('Check and send')
    expect(await screen.findByText('The holding time is not set.')).toBeTruthy()
    fill(/Why do you send it anyway/, 'The laboratory is informed')
    sign()
    await click('Sign and send')
    await waitFor(() => expect(sent(app, 'POST /transfers/5/send')[0]).toMatchObject({ version: 3, warning_reason: 'The laboratory is informed', signature: { printed_name: 'Rahim Uddin', method: 'typed', consent: true }, request_key: expect.any(String) }))
  })

  test('a failed try keeps the form, and the next one sends the same key', async () => {
    const app = await open('custody/transfers/5', { 'GET /transfers/5': answer(transfer({}, { refuse: true })), 'POST /transfers/5/refuse': reply.failure(500, 'Something went wrong.') })
    await click('Refuse')
    fill(/^Reason/, 'Wrong box')
    const press = () => userEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: /^(Refuse|Try again)$/ }))
    await press()
    expect(await screen.findByText('Not saved. Something went wrong.')).toBeTruthy()
    expect(screen.getByLabelText(/^Reason/).value).toBe('Wrong box')
    expect(screen.getAllByText(/Waiting for acceptance/).length).toBeGreaterThan(0)
    await press()
    await waitFor(() => expect(sent(app, 'POST /transfers/5/refuse')).toHaveLength(2))
    const [first, second] = sent(app, 'POST /transfers/5/refuse')
    expect(second.request_key).toBe(first.request_key)
  })

  test('each container gets its own answer', async () => {
    const app = await open('custody/transfers/5', { 'GET /transfers/5': answer(transfer({}, { accept: true })), 'POST /transfers/5/accept': reply.success(transfer({ state: 'received' })) })
    await click('Accept')
    await click('All here and good')
    const second = 'MI-2026-001-SW-0003, container 2'
    fill(`Answer for ${second}`, 'refused')
    fill(`What is wrong with ${second}`, 'It leaks')
    expect(screen.getByText('1 accepted, 1 refused, 0 missing, 0 without an answer.')).toBeTruthy()
    sign()
    await click('Sign and save')
    await waitFor(() => expect(sent(app, 'POST /transfers/5/accept')[0].items).toEqual([{ container_id: 1, result: 'accepted', condition: 'good', temperature: null, reason: null }, { container_id: 2, result: 'refused', condition: 'good', temperature: null, reason: 'It leaks' }]))
  })

  test('the sender sees the acceptance without a refresh', async () => {
    const app = await open('custody/transfers/5', { ...LIVE, 'GET /transfers/5': answer(transfer()) })
    await screen.findByText(/responsible until you accept/)
    await waitFor(() => expect(wires.list.some((w) => w.event === '.tracking.changed')).toBe(true))
    app.on('GET /transfers/5', answer(transfer({ state: 'received', version: 4, items: [item(1, { open: false, result: 'accepted', result_label: 'Accepted' })], completed_at: NOW })))
    await tell({ id: 5, type: 'transfer', version: 4 })
    expect(await screen.findByText('1 of 1 answered')).toBeTruthy()
    expect(screen.queryByText(/responsible until/)).toBeNull()
  })

  test('a transfer of others is not found', async () => {
    await open('custody/transfers/5', { 'GET /transfers/5': reply.failure(404, 'Not found.') })
    expect(await screen.findByText('Transfer not found')).toBeTruthy()
  })

  test('without a connection the page says what does not work', async () => {
    await open('custody/transfers/5', { 'GET /transfers/5': answer(transfer()) })
    await screen.findByRole('heading', { name: 'TR-2026-0005' })
    await act(async () => { window.dispatchEvent(new Event('offline')) })
    expect(screen.getByText(/You are offline. Sending, accepting, receiving/)).toBeTruthy()
  })
})

describe('receipt', () => {
  const coming = (version, counted = []) => transfer({ type: 'laboratory', version, to_user: null, to_laboratory: { id: 4, name: 'Water lab' }, to_laboratory_id: 4, items: [1, 2].map((n) => item(n, counted.includes(n) ? { counted_at: NOW, counted_by: 'Rahim Uddin' } : {})) }, { receive: true })
  const scanner = (code) => act(async () => { for (const key of [...code, 'Enter']) fireEvent.keyDown(document.body, { key }) })
  const counts = () => ['Missing', 'Received', 'Unexpected'].map((name) => within(screen.getByRole('group', { name: 'Show' })).getByRole('button', { name: new RegExp(name) }).textContent.match(/\d+/)[0])

  test('a scan counts once, and an older answer does not take the page back', async () => {
    const app = await open('custody/receipt/5', { 'GET /transfers/5': answer(coming(3)), 'POST /transfers/5/scans': { status: 200, body: { success: true, message: 'Counted.', data: { result: 'found', container: { sample_code: 'MI-2026-001-SW-0003', number: 1 }, transfer: coming(5, [1, 2]) } } } })
    await screen.findByRole('heading', { name: 'Receive TR-2026-0005' })
    expect(counts()).toEqual(['2', '0', '0'])
    await scanner('YY3UZK79T27')
    await waitFor(() => expect(counts()).toEqual(['0', '2', '0']))
    app.on('POST /transfers/5/scans', { status: 200, body: { success: true, message: 'It was already counted.', data: { result: 'repeat', container: null, transfer: coming(4, [1]) } } })
    await scanner('YY3UZK79T27')
    expect(await screen.findByText('It was already counted.')).toBeTruthy()
    expect(counts()).toEqual(['0', '2', '0'])
  })

  test('a code that is not expected stays out of the list', async () => {
    await open('custody/receipt/5', { 'GET /transfers/5': answer(coming(3)), 'POST /transfers/5/scans': reply.failure(404, 'Sample not found.') })
    await screen.findByRole('heading', { name: 'Receive TR-2026-0005' })
    await scanner('YY3UZK79T27')
    expect(await screen.findByText(/was not saved. Sample not found./)).toBeTruthy()
    expect(counts()).toEqual(['2', '0', '0'])
  })

  test('many containers are checked together: the seal only as it can be, empty answers are not sent', async () => {
    const app = await open('custody/receipt/5', { 'GET /transfers/5': answer(coming(3, [1, 2])), 'PUT /transfers/5/items': reply.success(coming(4, [1, 2])) })
    await screen.findByRole('heading', { name: 'Receive TR-2026-0005' })
    await click(/Received/)
    await click('Choose all 2')
    await click('Check 2 together')
    await click('Everything is in order')
    await click('Save check')
    await waitFor(() => expect(sent(app, 'PUT /transfers/5/items')[0]).toEqual({ containers: [1, 2], result: 'accepted', condition: 'good', seal_state: 'none', label_readable: true, amount_enough: true, container_correct: true, preservation_ok: true }))
  })

  test('no range is said plainly', async () => {
    await open('custody/receipt/5', { 'GET /transfers/5': answer(coming(3)) })
    await click('Temperature')
    expect(await screen.findByText('Range not set')).toBeTruthy()
  })
})

describe('sample', () => {
  const box = (n, state, extra = {}) => ({ id: n, number: n, type: 'hdpe_bottle', removed: false, parent_id: null, sub_kind: null, custody_state: state, holder: { id: 2, name: 'Salma Soil' }, laboratory: null, storage_place: null, last_location: null, last_event_at: NOW, amount_left: 400, unit: 'mL', on_hold: false, hold_reason: null, transfer: null, seals: [], sample: { id: 3, sample_code: 'MI-2026-001-SW-0003' }, can: { custody: false, analyse: true, release_hold: false }, ...extra })
  const custody = (extra = {}) => ({ completeness: { complete: false, open: ['Seal broken (container 2)'] }, summary: '2 of 3 received, 1 rejected', keep_until: null, containers: [box(1, 'received'), box(2, 'rejected'), box(3, 'received', { parent_id: 1, sub_kind: 'aliquot' })], uses: [], disposals: [], problems: [], transfers: [], can: { explain: false, export: false }, ...extra })
  const sample = (project) => ({ id: 3, sample_code: 'MI-2026-001-SW-0003', status: 'received', laboratory_status: 'received', project, sample_type: 'surface_water', version: 2, containers: [], can: {} })
  const routes = { 'GET /samples/3': answer(sample(null)), 'GET /samples/3/custody': answer(custody()) }

  test('a laboratory sees the custody only, listens to its own channel, and a rejected container is not analysed', async () => {
    await open('samples/3', { ...LIVE, ...routes })
    expect(await screen.findByText('2 of 3 received, 1 rejected')).toBeTruthy()
    expect(screen.getByText('Open problems: 1')).toBeTruthy()
    expect(screen.queryByRole('link', { name: 'Details' })).toBeNull()
    expect(screen.getByRole('button', { name: 'Take for analysis: container 1' })).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Take for analysis: container 2' })).toBeNull()
    await waitFor(() => expect(channels()).toEqual(['custody.1.1']))
  })

  test('the check names the first wrong entry', async () => {
    await open('samples/3?tab=custody', { ...routes, 'GET /samples/3/custody/verify': reply.success({ containers: [{ container_id: 1, number: 1, ok: true, entries: 4 }, { container_id: 2, number: 2, ok: false, sequence: 3, why: 'The data was changed.' }] }) })
    await click('Check now')
    expect(await screen.findByText('Container 2: The data was changed. First wrong entry: number 3.')).toBeTruthy()
    expect(screen.getByText('Container 1: 4 entries match')).toBeTruthy()
  })
})

test('my custody shows what waits for the person and what is with them', async () => {
  await open('custody/mine', { 'GET /me/custody': answer({ waiting: [transfer()], sent: [], drafts: [], held: [], held_count: 0 }) })
  const waiting = await screen.findByText('Waiting for you (1)')
  expect(within(waiting.closest('section')).getByRole('link', { name: 'TR-2026-0005' }).getAttribute('href')).toBe('/dashboard/custody/transfers/5')
  expect(screen.getByText('No containers are with you')).toBeTruthy()
})
