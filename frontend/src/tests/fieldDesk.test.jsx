import { beforeEach, describe, expect, test, vi } from 'vitest'
import { act, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { inOrganization, makeOrganization, makeProject, makeUser, page, renderApp, reply } from './app.jsx'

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
const tell = (message) => act(async () => { wires.list.filter((w) => w.event === '.field.changed').forEach((w) => w.fn(message)) })
const LIVE = { 'GET /broadcasting/config': reply.success({ live: { key: 'k', host: 'localhost', port: 8090, scheme: 'http' } }) }

const ORG = makeOrganization(1, 'River Institute', 'member')
const PROJECT = makeProject(7, 'Buriganga 2026')
const PLAN = { id: 3, name: 'June round', version_number: 1 }
const MANAGER = ['projects.view', 'sampling_plans.view', 'sampling_sites.view', 'samples.view', 'field.collect', 'field.manage']
const phone = { device_id: 5, device: 'Chrome on Android', user: { id: 2, name: 'Salma Soil' }, prepared_at: '2026-06-15T06:00:00Z', last_sync_at: '2026-06-15T14:20:00Z', waiting: 2, drafts: 1, signed_out: false }
const visitRow = (extra = {}) => ({
  id: 9, plan: PLAN, start_date: '2026-06-15', end_date: '2026-06-15', status: 'in_progress', started_at: '2026-06-15T06:00:00Z', paused_at: null, finished_at: null, locked_at: null, team: [{ id: 2, name: 'Salma Soil', is_leader: true }],
  sites: { total: 3, done: 1, skipped: 0, to_approve: 1 }, samples: { planned: 4, collected: 2, qc: 1 }, problems: { errors: 1, warnings: 0, reported: 1 }, signatures: [], phones: [phone], held: 0, attention: 0, ...extra,
})
const monitor = (visits) => reply.success({ project: { id: 7, name: PROJECT.name, project_code: PROJECT.project_code }, visits, points: [], server_time: '2026-06-15T15:00:00Z' })
const SITE = { id: 21, site_code: 'S-01', site_name: 'Old bridge', ref: '#21', site_status: 'proposed', planned_depths: null, proposed: { reason: 'New outlet', decided_at: null, approved: false, decision_reason: null }, progress: { status: 'done', reason: null, changed_at: '2026-06-15T07:00:00Z', by: 'Salma Soil' } }
const SAMPLE = { id: 31, sample_code: 'MI-SW-0001', field_code: 'B-1', sample_type: 'surface_water', qc_kind: 'normal', unplanned_reason: null, sampling_site: SITE, status: 'collected', collected_at: '2026-06-15T07:00:00Z', received_at: '2026-06-15T14:20:00Z', collector: { id: 2, name: 'Salma Soil' }, latitude: 23.7, longitude: 90.4, gps_accuracy: 6, gps_source: 'manual', site_distance_m: 12, containers: [], readings: [] }
const NOTE = { id: 41, uuid: 'aaaaaaaa-0000-4000-8000-000000000001', kind: 'note', parent: null, site_id: 21, sample_id: null, user: { id: 2, name: 'Salma Soil' }, body: 'The boat is broken', choices: {}, mark: 'problem', written_at: '2026-06-15T07:00:00Z', received_at: '2026-06-15T07:00:10Z', closed_at: null, version: 1 }
const record = (extra = {}, visit = {}) => reply.success({
  visit: { id: 9, plan: PLAN, project: { id: 7, name: PROJECT.name, project_code: PROJECT.project_code }, start_date: '2026-06-15', end_date: '2026-06-15', status: 'completed', team: [], equipment: [], started_at: '2026-06-15T06:00:00Z', paused_at: null, finished_at: '2026-06-15T09:00:00Z', locked_at: '2026-06-15T09:05:00Z', reopened_at: null, reopen_reason: null, revision: 1, record_pdf_at: null, record_pdf_status: null, can_collect: false, can_manage: true, ...visit },
  sites: [SITE], points: [], samples: [SAMPLE], notes: [NOTE], photos: [], signatures: [], problems: [{ id: 1, rule: 'x', level: 'error', message: 'The sample has no container.', reason: null, sample_id: 31, site_id: null }], phones: [phone], held: [], monitors: true, can_export: true, ...extra,
})
const open = (path, routes = {}, permissions = MANAGER) => renderApp(path, makeUser('project_manager', permissions), inOrganization(ORG, { 'GET /projects': page([PROJECT]), ...routes }))
const calls = (app, key) => app.calls.filter((c) => c.key === key)
const click = async (name) => userEvent.click(await screen.findByRole('button', { name }))
const inDialog = async () => within(await screen.findByRole('dialog'))

beforeEach(() => { localStorage.clear(); wires.list = [] })

describe('field monitor', () => {
  test('says when each phone was heard last, and never that it is offline', async () => {
    await open('/dashboard/field?project_id=7', { 'GET /projects/7/field-monitor': monitor([visitRow()]) })
    expect(await screen.findByText(/^Last sync .*14:20/)).toBeTruthy()
    expect(screen.getByText('Then on the phone: 2 waiting, 1 not finished')).toBeTruthy()
    expect(screen.getByText('1 of 3 done')).toBeTruthy()
    expect(screen.getByText('1 error, 1 reported')).toBeTruthy()
    expect(document.body.textContent).not.toMatch(/Salma Soil[^.]*offline/i)
  })

  test('an empty project shows no visit and no invented number', async () => {
    await open('/dashboard/field?project_id=7', { 'GET /projects/7/field-monitor': monitor([]) })
    expect(await screen.findByText('No field work yet')).toBeTruthy()
    expect(screen.getByText('No phone prepared a visit yet')).toBeTruthy()
  })

  test('a sample that arrives is counted without a refresh', async () => {
    const app = await open('/dashboard/field?project_id=7', { ...LIVE, 'GET /projects/7/field-monitor': monitor([visitRow()]) })
    expect(await screen.findByText('2 of 4')).toBeTruthy()
    await waitFor(() => expect(wires.list.some((w) => w.event === '.field.changed')).toBe(true))
    app.on('GET /projects/7/field-monitor', monitor([visitRow({ samples: { planned: 4, collected: 3, qc: 1 } })]))
    await tell({ id: 9, type: 'sample', version: 4 })
    expect(await screen.findByText('3 of 4')).toBeTruthy()
  })

  test('nothing stays on the page after the access ended', async () => {
    const app = await open('/dashboard/field?project_id=7', { ...LIVE, 'GET /projects/7/field-monitor': monitor([visitRow()]) })
    await screen.findByText('2 of 4')
    await waitFor(() => expect(wires.list.some((w) => w.event === '.field.changed')).toBe(true))
    app.on('GET /projects/7/field-monitor', reply.failure(404, 'Not found.'))
    await tell({ id: 9, type: 'sample', version: 4 })
    await waitFor(() => expect(screen.queryByText('2 of 4')).toBeNull())
    expect(screen.queryByText('Then on the phone: 2 waiting, 1 not finished')).toBeNull()
  })

  test('is only in the menu of those who manage field work', async () => {
    await open('/dashboard/field', {}, MANAGER.filter((p) => p !== 'field.manage'))
    expect((await screen.findAllByRole('link', { name: 'Field Mode' })).length).toBeGreaterThan(0)
    expect(screen.queryByRole('link', { name: 'Field monitor' })).toBeNull()
    expect(screen.queryByRole('heading', { name: 'Field monitor' })).toBeNull()
  })
})

describe('field record', () => {
  test('a record that came late shows both times, and a typed position is not called GPS', async () => {
    await open('/dashboard/field/visits/9', { 'GET /visits/9/field-record': record() })
    expect(await screen.findByText(/^Received .*14:20/)).toBeTruthy()
    expect(screen.getByText(/^Typed by hand, 12 m from the site/)).toBeTruthy()
    expect(screen.queryByText(/Device GPS/)).toBeNull()
  })

  test('reopening needs a reason', async () => {
    const app = await open('/dashboard/field/visits/9', { 'GET /visits/9/field-record': record(), 'POST /visits/9/reopen': reply.success({}) })
    await click('Reopen')
    const dialog = await inDialog()
    await userEvent.click(dialog.getByRole('button', { name: 'Reopen' }))
    expect(calls(app, 'POST /visits/9/reopen')).toHaveLength(0)
    await userEvent.type(dialog.getByLabelText(/Reason/), 'Wrong depth')
    await userEvent.click(dialog.getByRole('button', { name: 'Reopen' }))
    await waitFor(() => expect(calls(app, 'POST /visits/9/reopen')[0].data).toEqual({ reason: 'Wrong depth' }))
  })

  test('a refused site asks where its samples belong', async () => {
    const app = await open('/dashboard/field/visits/9', { 'GET /visits/9/field-record': record(), 'GET /sites/points': page([{ id: 22, site_name: 'New bridge', site_code: 'S-02' }]), 'POST /visits/9/sites/21/decision': reply.success({}) })
    await click('Refuse')
    const dialog = await inDialog()
    await userEvent.type(dialog.getByLabelText(/Reason/), 'Private land')
    await dialog.findByRole('option', { name: 'New bridge (S-02)' })
    await userEvent.selectOptions(dialog.getByLabelText(/Site for its 1 sample/), '22')
    await userEvent.click(dialog.getByRole('button', { name: 'Refuse the site' }))
    await waitFor(() => expect(calls(app, 'POST /visits/9/sites/21/decision')[0].data).toEqual({ approve: false, reason: 'Private land', replace_with: '22' }))
  })

  test('a comment sent twice has the same ID', async () => {
    const app = await open('/dashboard/field/visits/9', { 'GET /visits/9/field-record': record(), 'POST /visits/9/notes': reply.failure(500, 'Server error') })
    await click('Comment')
    const dialog = await inDialog()
    await userEvent.type(dialog.getByLabelText(/Comment/), 'Use the other boat')
    await userEvent.click(dialog.getByRole('button', { name: 'Save' }))
    await dialog.findByText('Server error')
    await userEvent.click(dialog.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(calls(app, 'POST /visits/9/notes')).toHaveLength(2))
    const [a, b] = calls(app, 'POST /visits/9/notes').map((c) => c.data)
    expect(a).toEqual(b)
    expect(a).toMatchObject({ kind: 'comment', parent: NOTE.uuid, body: 'Use the other boat' })
  })

  test('held records are added only after a decision, and one that does not fit stays', async () => {
    const held = [{ id: 51, kind: 'sample', user: { id: 2, name: 'Salma Soil' }, code: 'project_stopped', message: 'The project was on hold.', values: { field_code: 'B-9' }, recorded_at: '2026-06-15T07:00:00Z', received_at: '2026-06-16T07:00:00Z' }]
    const app = await open('/dashboard/field/visits/9', { 'GET /visits/9/field-record': record({ held }), 'POST /projects/7/held-records': reply.success([{ status: 'held', message: 'The visit is signed.' }]) })
    await userEvent.click(await screen.findByLabelText('Choose record 51'))
    await click('Add 1 to the project')
    await userEvent.click((await inDialog()).getByRole('button', { name: 'Add' }))
    expect(await screen.findByText('1 record could not be added: The visit is signed.')).toBeTruthy()
    expect(calls(app, 'POST /projects/7/held-records')[0].data).toEqual({ ids: [51], accept: true })
  })

  test('a Viewer reads it without notes, problems and actions', async () => {
    await open('/dashboard/field/visits/9', { 'GET /visits/9/field-record': record({ monitors: false, can_export: false, notes: [], problems: [], phones: [], signatures: [{ id: 1, role: 'collector', printed_name: 'Salma Soil', user: { id: 2, name: 'Salma Soil' }, verified: true, method: 'drawn', has_image: true, signed_at: NOTE.written_at, received_at: NOTE.received_at, fingerprint: 'ab12', revision: 1, status: 'valid' }] }, { can_manage: false }) }, ['projects.view', 'sampling_plans.view', 'samples.view'])
    expect(await screen.findByText('SHA-256 ab12')).toBeTruthy()
    for (const name of ['Show the signature', 'Make PDF', 'Reopen', 'Approve', 'Comment']) expect(screen.queryByRole('button', { name })).toBeNull()
    expect(screen.queryByRole('heading', { name: 'Notes' })).toBeNull()
  })
})
