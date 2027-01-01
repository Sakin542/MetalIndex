import { beforeEach, describe, expect, test, vi } from 'vitest'
import { act, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { inOrganization, makeOrganization, makeUser, page, renderApp, reply } from './app.jsx'
import { daysBetween, dueText, performanceBody, newPerformance, unitsFor } from '../lib/laboratory.js'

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
const EVENT = '.laboratory.changed'
const tell = (message) => act(async () => { wires.list.filter((w) => w.event === EVENT).forEach((w) => w.fn(message)); await new Promise((r) => { setTimeout(r, 250) }) })
const listening = () => waitFor(() => expect(wires.list.some((w) => w.event === EVENT)).toBe(true))
const LIVE = { 'GET /broadcasting/config': reply.success({ live: { key: 'k', host: 'localhost', port: 8090, scheme: 'http' } }) }

const ORG = makeOrganization(1, 'River Institute', 'member')
const PB = { id: 1, symbol: 'Pb', name: 'Lead' }
const METALS = { 'GET /organization-metals/options': reply.success({ metals: [{ ...PB, state: 'active', is_form: false, is_standard: true, verified: true, parent: null, settings: {}, default_units: {} }], groups: [], sample_types: [], types: [], bases: {}, roles: {}, iarc_groups: [], fields: [], can: {} }) }
const NO = { run: false, manage: false, review: false, work: false, inside: false, receive: false }
const LAB = (extra = {}, can = {}) => ({
  id: 3, name: 'Test laboratory', name_bn: null, laboratory_code: 'LAB-1', registration_number: null, address: null, city: null, country: 'BD', phone: null, email: null, website: null, timezone: null, zone: 'Asia/Dhaka', opening_hours: null, delivery_instructions: null,
  accreditation_number: null, accreditation_body: null, version: 1, type: 'internal', status: 'active', state_reason: null, next: [], latitude: null, longitude: null, sample_types: [], contacts: {}, has_logo: false, updated_at: '2026-06-14T10:00:00Z', people_count: 1, instruments_count: 1, methods_count: 0, role: null, readiness: null, ...extra, can: { ...NO, ...can },
})
const INSTRUMENT = (extra = {}, can = {}) => ({
  id: 5, name: 'Spectrometer', instrument_code: 'INS-0001', instrument_type: 'ICP-MS', manufacturer: null, model: null, serial_number: 'S1', no_serial_reason: null, room: null, installed_on: null, responsible: null, laboratory: { id: 3, name: 'Test laboratory' }, state: 'available', next: ['in_use', 'maintenance', 'out_of_service', 'retired'],
  calibration_date: null, next_calibration_date: null, calibration_interval_days: null, next_maintenance_date: null, maintenance_interval_days: null, late: false, maintenance_late: false, permit: null, last_calibration_result: null, remarks: null, code: null, files: [], today: '2026-06-14', version: 1, ...extra, can: { work: false, manage: false, inside: false, ...can },
})
const OPTIONS = reply.success({ types: [], roles: [], states: [], sample_types: [], metals: [PB], check_items: {}, people: [], settings: { laboratory_warning_days: 30 }, max_file_mb: 20, virus_scanner: false, can: { create: false, catalogue: false } })
const open = (path, routes = {}, permissions = []) => renderApp(`/dashboard/${path}`, makeUser('researcher', ['laboratories.view', 'samples.view', ...permissions]), inOrganization(ORG, { 'GET /laboratory-options': OPTIONS, ...METALS, ...routes }))
const count = (app, key) => app.calls.filter((c) => c.key === key).length
const click = async (name) => userEvent.click(await screen.findByRole('button', { name }))

beforeEach(() => { localStorage.clear(); wires.list = [] })

describe('words and numbers', () => {
  test('units follow what is measured', () => {
    expect(unitsFor('groundwater')).toContain('ug/L')
    expect(unitsFor('soil').every((u) => u.includes('g/') && !u.endsWith('/L'))).toBe(true)
  })
  test('what is not known stays empty and never becomes 0', () => {
    const [row] = performanceBody([{ ...newPerformance(1, 'groundwater'), quantification_limit: '0.5' }])
    expect(row.quantification_limit).toBe('0.5')
    expect([row.detection_limit, row.range_min, row.recovery_percent]).toEqual([null, null, null])
  })
  test('days to a date', () => {
    expect(daysBetween('2026-06-14', '2026-07-14')).toBe(30)
    expect(dueText('2026-06-10', '2026-06-14')).not.toBe(dueText('2026-06-18', '2026-06-14'))
  })
})

describe('instrument', () => {
  const routes = (row) => ({ ...LIVE, 'GET /instruments/5': reply.success(row), 'GET /instruments/5/logs': page([]), 'GET /instruments/5/calibrations': reply.success({ calibrations: [], permits: [] }) })

  test('a message loads the news; the same one again and an older one do not', async () => {
    const app = await open('laboratories/instruments/5', routes(INSTRUMENT({}, { work: true, inside: true })))
    expect((await screen.findAllByText(/Interval not set/)).length).toBeGreaterThan(0)
    await listening()
    app.on('GET /instruments/5', reply.success(INSTRUMENT({ state: 'out_of_service', next: ['available', 'maintenance'], version: 2 }, { work: true, inside: true })))
    await tell({ kind: 'instrument', id: 5, laboratory_id: 3, type: 'state', version: 9 })
    expect(await screen.findByText('Out of service')).toBeTruthy()
    const before = count(app, 'GET /instruments/5')
    await tell({ kind: 'instrument', id: 5, laboratory_id: 3, type: 'state', version: 9 })
    await tell({ kind: 'instrument', id: 5, laboratory_id: 3, type: 'state', version: 8 })
    await tell({ kind: 'instrument', id: 6, laboratory_id: 3, type: 'state', version: 10 })
    expect(count(app, 'GET /instruments/5')).toBe(before)
  })

  test('a change of the state needs a reason, and is sent with the version', async () => {
    const app = await open('laboratories/instruments/5', { ...routes(INSTRUMENT({}, { work: true, inside: true })), 'PUT /instruments/5/state': reply.success(INSTRUMENT({ state: 'maintenance' })) })
    await click('Start maintenance')
    const box = within(screen.getByRole('dialog'))
    await userEvent.click(box.getByRole('button', { name: 'Start maintenance' }))
    expect(count(app, 'PUT /instruments/5/state')).toBe(0)
    await userEvent.type(box.getByLabelText(/^Reason/), 'New pump')
    await userEvent.click(box.getByRole('button', { name: 'Start maintenance' }))
    await waitFor(() => expect(app.calls.find((c) => c.key === 'PUT /instruments/5/state')?.data).toMatchObject({ state: 'maintenance', reason: 'New pump', version: 1 }))
  })

  test('late calibration is said, and only a manager can allow one use', async () => {
    const late = { late: true, next_calibration_date: '2026-06-01', last_calibration_result: 'passed' }
    await open('laboratories/instruments/5', routes(INSTRUMENT(late, { work: true, inside: true })))
    expect(await screen.findByText(/The calibration is late since/)).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Allow one use' })).toBeNull()
  })

  test('who is not inside sees the facts and no logbook, and an unknown one is not found', async () => {
    const app = await open('laboratories/instruments/5', routes(INSTRUMENT()))
    expect(await screen.findByText('Available')).toBeTruthy()
    expect(screen.queryByRole('heading', { name: 'Logbook' })).toBeNull()
    expect(count(app, 'GET /instruments/5/logs')).toBe(0)
  })
  test('404', async () => {
    await open('laboratories/instruments/5', { 'GET /instruments/5': reply.failure(404, 'Not found') })
    expect(await screen.findByRole('heading', { name: 'Instrument not found' })).toBeTruthy()
  })
})

describe('accreditation', () => {
  const certificate = { id: 8, laboratory_id: 3, standard: 'Test standard', certificate_number: 'C-1', public_url: null, marks: 'ILAC MRA', note: null, version: 1, body: { id: 2, name: 'Test body', short_name: null, country: 'BD' }, issued_on: '2024-01-01', expires_on: '2026-06-30', state: 'not_checked', recheck_on: null, entered_by: 'Salma', entered_at: '2026-06-01T10:00:00Z', lines: [], checks: [], files: [] }
  const routes = (can) => ({ 'GET /laboratories/3': reply.success(LAB({}, can)), 'GET /laboratories/3/accreditations': reply.success([certificate], { today: '2026-06-14', zone: 'Asia/Dhaka' }), 'GET /accreditation-bodies': reply.success([], { can_create: false }), 'GET /laboratories/3/methods': reply.success([]) })

  test('unchecked is said, an old mark is kept, and a reader gets no buttons', async () => {
    await open('laboratories/3?tab=accreditation', routes({}))
    expect((await screen.findAllByText('Not checked')).length).toBeGreaterThan(0)
    expect(screen.getByText('ILAC MRA')).toBeTruthy()
    expect(screen.getByText(/Without one, no test is shown as accredited/)).toBeTruthy()
    expect(screen.queryByRole('button', { name: /check|scope line|New certificate/i })).toBeNull()
  })
  test('a reviewer records what a person saw', async () => {
    const app = await open('laboratories/3?tab=accreditation', { ...routes({ review: true, inside: true }), 'POST /accreditations/8/checks': reply.success({ check_id: 4 }) })
    await click('Record a check')
    const box = within(screen.getByRole('dialog'))
    await userEvent.selectOptions(box.getByLabelText(/^What the page says/), 'suspended')
    expect(box.getByLabelText(/^Since when/)).toBeTruthy()
    await userEvent.type(box.getByLabelText(/^Link that you opened/), 'https://example.test/c')
    await userEvent.click(box.getByRole('button', { name: 'Save check' }))
    await waitFor(() => expect(app.calls.find((c) => c.key === 'POST /accreditations/8/checks')?.data).toMatchObject({ result: 'suspended', url: 'https://example.test/c', request_key: expect.any(String) }))
  })
})

describe('report', () => {
  const report = (extra = {}, can = {}) => ({
    id: 9, number: 'R-1', customer: 'River office', authorized_by: null, subcontracted: null, accreditation_statement: null, reason: null, version: 3, laboratory: { id: 3, name: 'Test laboratory' }, project: null, has_project: false, state: 'in_review', metal_ids: [], method_version_ids: [], received_on: null, analysed_from: null, analysed_until: null, issued_on: null,
    file: { name: 'r.pdf', size: 1000, sha256: 'abc123', scan_state: 'not_scanned', uploaded_by: 'Salma', uploaded_at: '2026-06-10T10:00:00Z' }, created_by: 'Salma', decided_by: null, decided_at: null, replaces: null, replaced_by: null, metals: [], methods: [], accreditation: [], items: [],
    checks: [{ item: 'title', label: 'Title', answer: null, note: null }], findings: [{ kind: 'no_samples', text: 'No sample is linked to this report.', sample_id: null }], messages: [], history: [], ...extra,
    can: { update: false, submit: false, review: false, check: false, accept: false, own: false, question: false, answer: false, withdraw: false, replace: false, ...can },
  })
  const routes = (row) => ({ ...LIVE, 'GET /laboratory-reports/9': reply.success(row) })

  test('open points need a confirmation, and go out as questions', async () => {
    const app = await open('laboratories/reports/9', { ...routes(report({}, { accept: true, check: true })), 'POST /laboratory-reports/9/accept': reply.success(report({ state: 'accepted' })) })
    expect(await screen.findByText('Questions for a person. None of them rejects the report.')).toBeTruthy()
    await click('Accept')
    const box = within(screen.getByRole('dialog'))
    await userEvent.click(box.getByRole('checkbox'))
    await userEvent.click(box.getByRole('button', { name: 'Accept' }))
    await waitFor(() => expect(app.calls.find((c) => c.key === 'POST /laboratory-reports/9/accept')?.data).toMatchObject({ confirmed: true, version: 3 }))
  })
  test('the uploader cannot accept, and is told why; the PDF is loaded only on request', async () => {
    const app = await open('laboratories/reports/9', routes(report({}, { own: true })))
    expect(await screen.findByText(/another person has to accept it/)).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Accept' })).toBeNull()
    expect(screen.getByText('abc123')).toBeTruthy()
    expect(count(app, 'GET /laboratory-reports/9/file')).toBe(0)
  })
  test('a replaced one is clearly marked and links to the new one', async () => {
    await open('laboratories/reports/9', routes(report({ state: 'replaced', replaced_by: { id: 10, number: 'R-1-A' } })))
    expect(within(await screen.findByRole('alert')).getByRole('link', { name: 'R-1-A' }).getAttribute('href')).toContain('/laboratories/reports/10')
  })
  test('a note that is being typed survives the news', async () => {
    const checks = [{ item: 'title', label: 'Title', answer: 'present', note: null, by: 'Salma', at: '2026-06-10T10:00:00Z' }]
    const app = await open('laboratories/reports/9', routes(report({ checks }, { check: true })))
    await userEvent.type(await screen.findByLabelText('Note: Title'), 'On page')
    await listening()
    app.on('GET /laboratory-reports/9', reply.success(report({ checks: [{ ...checks[0], answer: 'missing' }], version: 4 }, { check: true })))
    await tell({ kind: 'report', id: 9, laboratory_id: 3, type: 'check', version: 20 })
    await waitFor(() => expect(screen.getByLabelText('Title').value).toBe('missing'))
    expect(screen.getByLabelText('Note: Title').value).toBe('On page')
  })
})

describe('the other pages', () => {
  test('no laboratory: an empty list without a button for who cannot add one', async () => {
    await open('laboratories', { 'GET /laboratories': { ...page([]), body: { ...page([]).body, meta: { ...page([]).body.meta, can_create: false } } } })
    await screen.findByRole('heading', { level: 1, name: 'Laboratories' })
    await waitFor(() => expect(screen.queryByText('Loading…')).toBeNull())
    expect(screen.queryByRole('button', { name: 'New laboratory' })).toBeNull()
  })
  test('capability search reads the address and shows facts', async () => {
    const method = {
      id: 11, version_id: 12, code: 'LM-1', name: 'Lead', number: 2, technique: 'ICP-MS', published: null, instruments: [{ id: 5, name: 'Spectrometer', instrument_code: 'INS-0001', state: 'maintenance', late: false, calibration_due: null }], accreditation: { state: 'not_in_scope' },
      performances: [{ id: 1, heavy_metal_id: 1, sample_type: 'groundwater', instrument: null, unit: 'ug/L', quantification_limit: '15', comparison: { state: 'too_high', limits: [{ standard: 'Test limit', limit: '0.01 mg/L', limit_in_unit: '10 ug/L', low_enough: false }] } }],
    }
    const app = await open('laboratories?tab=capabilities&metal=1&sample_type=groundwater', { 'GET /capabilities': reply.success([{ laboratory: { id: 3, name: 'Test laboratory', city: null, country: 'BD' }, methods: [method] }]) })
    expect(await screen.findByText('15 µg/L')).toBeTruthy()
    for (const text of ['Cannot measure low enough', 'Not in the accredited scope', 'Maintenance']) expect(screen.getByText(text)).toBeTruthy()
    expect(screen.getByText('Test limit: 0.01 mg/L, which is 10 µg/L')).toBeTruthy()
    expect(app.calls.find((c) => c.key === 'GET /capabilities').params).toMatchObject({ metal_id: '1', sample_type: 'groundwater' })
  })
  test('the label of an instrument leads to its logbook', async () => {
    await open('scan/ABCDEFGHJK', { 'GET /scan/ABCDEFGHJK': reply.success({ code: 'ABCDEFGHJK', container: null, instrument: { id: 5, name: 'Spectrometer', instrument_code: 'INS-0001', state: 'available' } }) }, ['samples.scan'])
    expect((await screen.findByRole('link', { name: 'Open its logbook' })).getAttribute('href')).toBe('/dashboard/laboratories/instruments/5')
  })
})
