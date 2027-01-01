import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { cleanup, fireEvent, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { byDateAndDepth } from '../components/samples/SiteSamples.jsx'
import { holdingOf, preparedText } from '../lib/samples.js'
import { inOrganization, makeOrganization, makeProject, makeUser, page, renderApp, reply } from './app.jsx'

const ORG = { ...makeOrganization(1, 'River Institute', 'member'), preferences: { timezone: 'Asia/Dhaka', language: 'en', date_format: 'YYYY-MM-DD', number_format: 'comma_dot', water_unit: 'ug/L', soil_sediment_unit: 'mg/kg' } }
const PROJECT = { ...makeProject(7, 'Buriganga 2026'), project_code: 'MI-2026-001', can: { add_sites: true } }
const SITE = { id: 2, site_code: 'ST-0002', site_name: 'Sadarghat' }
const ROW = {
  id: 3, sample_code: 'MI-2026-001-SW-0003', field_code: 'B-17', version: 4, project: { id: 7, name: PROJECT.name, project_code: PROJECT.project_code }, sampling_site: SITE, sampling_visit: null, sample_type: 'surface_water', status: 'collected', qc_kind: 'normal', collection_kind: 'grab',
  planned_date: null, planned_time: null, collection_date: '2026-02-01', collection_time: '09:30', collected_timezone: 'Asia/Dhaka', collected_at: '2026-02-01T03:30:00Z', collector: { id: 1, name: 'Rahim Uddin' }, depth_top: 50, depth_bottom: null, depth_unit: 'cm', depth_reference: 'water', depth_top_m: 0.5, depth_bottom_m: null,
  is_filtered: false, holding_ends_at: null, containers_count: 1, photos_count: 0, created_at: '2026-02-01T04:00:00Z', updated_at: '2026-02-01T04:00:00Z', can: { update: true },
}
const SAMPLE = {
  ...ROW, composite_count: null, composite_parts: [], collection_method: null, time_unknown_reason: null, entered_at: '2026-02-01T04:00:00Z', received_at_lab_at: null, weather: 'Clear', team: [], details: { water_body: 'river' }, filtered_where: null, filter_pore_um: null, latitude: null, longitude: null, gps_accuracy: null, site_distance_m: null, notes: null,
  containers: [{ id: 11, number: 1, type: 'hdpe_bottle', amount: 500, unit: 'mL', purpose: null, condition: 'good', storage_place: null, preservation_method: 'acidified', preservation_chemical: null, preservation_amount: null, preservation_ph: null, storage_temperature: null, preserved_at: null, preserved_by: null, preserver: null, exception_reason: null }],
  readings: [{ parameter: 'ph', value: 7.2, unit: 'pH', instrument: 'Meter 4', measured_at: null }], status_changes: [{ id: 1, from: null, to: 'collected', reason: null, by: 'Rahim Uddin', at: '2026-02-01T04:00:00Z' }], holding: [], related: [], profile: [], has_results: false,
  can: { update: true, delete: false, correct: true, next: ['stored', 'cancelled', 'lost', 'damaged'], back: null }, warnings: [{ field: 'is_filtered', message: 'Say whether this sample was filtered.' }], transfers: [],
}
const STATUSES = [
  ['planned', 'Planned', true, false, ['collected', 'cancelled']], ['collected', 'Collected', true, false, ['stored', 'cancelled', 'lost', 'damaged']], ['stored', 'Stored', true, false, ['cancelled', 'lost', 'damaged']], ['cancelled', 'Cancelled', true, true, []], ['lost', 'Lost', true, true, []], ['damaged', 'Damaged', true, true, []],
].map(([value, label, by_hand, needs_reason, next]) => ({ value, label, by_hand, needs_reason, next }))
const type = (value, label, code, water, fields, needsDepth) => ({ value, label, code, offered: true, group: water ? 'water' : value, water, fields, depth_references: water ? ['water', 'ground'] : ['ground'], needs_depth: needsDepth })
const OPTIONS = {
  types: [
    type('groundwater', 'Groundwater', 'GW', true, [{ key: 'well_depth', label: 'Well depth', kind: 'number', unit: 'm', max: 1000 }], false),
    type('surface_water', 'Surface water', 'SW', true, [{ key: 'water_body', label: 'Water body', kind: 'choice', options: ['river', 'lake'] }], true),
    type('soil', 'Soil', 'SO', false, [{ key: 'horizon', label: 'Horizon or layer', kind: 'text', max: 100 }], true),
  ],
  statuses: STATUSES, qc_kinds: ['normal', 'field_duplicate', 'field_blank', 'trip_blank', 'equipment_blank'], readings: [{ value: 'ph', label: 'pH', units: { pH: { possible: [0, 14], likely: [4, 10] } } }],
  depth_references: ['ground', 'water', 'bed'], containers: ['hdpe_bottle', 'glass_bottle'], units: ['mL', 'L', 'g', 'kg'], conditions: ['good', 'leaking'], preservations: ['none', 'cooled', 'acidified'], filtered_where: ['field', 'laboratory'], max_containers: 20, timezone: 'Asia/Dhaka', holding_warning_hours: 48, safety_procedure_url: null,
}
const PROJECT_OPTIONS = { ...OPTIONS, project: PROJECT, sites: [{ ...SITE, environment: 'surface_water', latitude: 23.7, longitude: 90.4, planned_depths: '0–50 cm' }], members: [{ id: 1, name: 'Rahim Uddin' }], visits: [], originals: [], rules: {}, can_create: true }
const SUMMARY = { total: 12, planned: 2, quality_control: 1, collected_today: 3, waiting: 4, holding_soon: 1, holding_over: 0, problems: 0, by_status: {}, by_type: {}, timezone: 'Asia/Dhaka', today: '2026-02-01' }
const list = (rows, can = true) => { const answer = page(rows); return { ...answer, body: { ...answer.body, meta: { ...answer.body.meta, can_create: can } } } }
const EVERYTHING = ['projects.view', 'samples.view', 'samples.create', 'field_data.import', 'samples.print_labels']
const open = (path, routes = {}, permissions = EVERYTHING) => renderApp(`/dashboard/${path}`, makeUser('researcher', permissions), inOrganization(ORG, {
  'GET /projects': list([PROJECT]), 'GET /projects/7': reply.success(PROJECT), 'GET /samples': list([ROW]), 'GET /samples/summary': reply.success(SUMMARY), 'GET /samples/options': reply.success(OPTIONS), 'GET /projects/7/samples/options': reply.success(PROJECT_OPTIONS), 'GET /samples/filters': reply.success([]),
  'GET /samples/3': reply.success(SAMPLE), 'GET /samples/3/history': page([]), 'GET /samples/3/photos': { ...page([]), body: { ...page([]).body, meta: { max: 10, max_kb: 10240 } } }, 'POST /projects/7/samples/check': reply.success({ errors: {}, warnings: [], site_distance_m: null }), ...routes,
}))
const calls = (app, key) => app.calls.filter((c) => c.key === key)
const click = async (name, role = 'button') => userEvent.click(await screen.findByRole(role, { name }))

beforeEach(() => { localStorage.clear() })
afterEach(() => { vi.useRealTimers() })

test('holding time before, near and after its end, and without a rule', () => {
  const now = Date.parse('2026-02-01T00:00:00Z')
  expect(holdingOf('2026-02-05T01:00:00Z', now)).toEqual({ state: 'ok', text: '4 d 1 h left' })
  expect(holdingOf('2026-02-02T00:00:00Z', now).state).toBe('soon')
  expect(holdingOf('2026-02-01T00:00:00Z', now).state).toBe('over')
  expect(holdingOf(null, now)).toEqual({ state: 'none', text: 'Holding time not set' })
})

test('the list never shows time left for a sample whose chromium VI has no limit', async () => {
  const row = (id, ends) => ({ ...ROW, id, sample_code: `S-${id}`, holding_ends_at: ends, holding_not_set: ['Chromium VI (hexavalent)'] })
  await open('samples', { 'GET /samples': list([row(1, '2099-01-01T00:00:00Z'), row(2, null), row(3, '2020-01-01T00:00:00Z')]) })
  await waitFor(() => expect(screen.getAllByText(/Holding time not set: Chromium VI/).length).toBeGreaterThanOrEqual(3))
  expect(screen.queryByText(/\d (h|min) left$/)).toBeNull()
  expect(screen.getAllByText(/Over since/).length).toBeGreaterThan(0)
})

test('what was prepared for a visit', () => {
  expect(preparedText({ created: 3, existing: 0, without_site: [], needs_type: [] })).toBe('3 samples prepared.')
  expect(preparedText({ created: 0, existing: 1, without_site: ['P4'], needs_type: [] })).toBe('No new samples. 1 sample was already there. Without a sampling site, so left out: P4.')
})

test('the samples of a site: newest first, then from the top down', () => {
  const at = (id, date, top) => ({ id, collection_date: date, collection_time: '09:00', depth_top_m: top })
  expect(byDateAndDepth([at(1, '2026-01-01', 0), at(2, '2026-02-01', 2), at(3, '2026-02-01', 0.5)]).map((s) => s.id)).toEqual([3, 2, 1])
})

describe('list', () => {
  test('shows the local time, the numbers, and keeps filters in the address', async () => {
    const app = await open('samples?status=collected')
    expect(await screen.findByRole('link', { name: ROW.sample_code })).toBeTruthy()
    expect(screen.getByText('2026-02-01, 09:30')).toBeTruthy()
    expect(screen.getByText('Asia/Dhaka')).toBeTruthy()
    expect((await screen.findByRole('link', { name: /Collected today/ })).textContent).toContain('3')
    expect(calls(app, 'GET /samples')[0].params).toMatchObject({ status: 'collected' })
    await userEvent.selectOptions(screen.getByLabelText('Type'), 'soil')
    await waitFor(() => expect(window.location.search).toContain('sample_type=soil'))
    expect(window.location.search).toContain('status=collected')
  })

  test('chosen samples are stored, and what failed is said', async () => {
    const other = { ...ROW, id: 4, sample_code: 'MI-2026-001-SW-0004', status: 'planned' }
    const app = await open('samples', { 'GET /samples': list([ROW, other]), 'POST /samples/bulk': reply.success([{ id: 3, sample_code: ROW.sample_code, ok: true, message: null }, { id: 4, sample_code: other.sample_code, ok: false, message: 'Planned cannot become Stored.' }]) })
    await click('Choose all samples of this page', 'checkbox')
    await click('Store')
    await userEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Store' }))
    expect(await screen.findByText(/Planned cannot become Stored/)).toBeTruthy()
    expect(screen.getByText('1 of 2 samples changed.')).toBeTruthy()
    expect(calls(app, 'POST /samples/bulk')[0].data).toMatchObject({ action: 'store', ids: [3, 4] })
    expect(screen.getByText('1 chosen')).toBeTruthy()
  })

  test('empty, and without the right to add', async () => {
    await open('samples', { 'GET /samples': list([], false) })
    expect(await screen.findByText('No samples yet')).toBeTruthy()
    expect(screen.queryByRole('link', { name: 'New sample' })).toBeNull()
  })

  test('nobody opens it without the permission', async () => {
    const app = await open('samples', {}, ['projects.view'])
    expect(await screen.findByRole('heading', { name: 'Access denied' })).toBeTruthy()
    expect(calls(app, 'GET /samples')).toEqual([])
  })
})

describe('board', () => {
  const board = [{ status: 'planned', count: 0, samples: [] }, { status: 'collected', count: 30, samples: [ROW] }, { status: 'stored', count: 0, samples: [] }, { status: 'lost', count: 0, samples: [] }]
  test('a card moves with the keyboard, and needs a reason where the API wants one', async () => {
    const app = await open('sample-board', { 'GET /samples/board': reply.success(board), 'PUT /samples/3/status': reply.success(SAMPLE) })
    await waitFor(() => expect(screen.getByLabelText('30 samples')).toBeTruthy())
    await click(`Change the status of ${ROW.sample_code}`)
    const form = within(screen.getByRole('dialog'))
    await userEvent.selectOptions(form.getByLabelText(/^New status/), 'lost')
    await userEvent.type(form.getByLabelText(/^Reason/), 'Bottle fell into the river')
    await userEvent.click(form.getByRole('button', { name: 'Change status' }))
    await waitFor(() => expect(calls(app, 'PUT /samples/3/status')[0]?.data).toEqual({ status: 'lost', reason: 'Bottle fell into the river', version: 4 }))
  })
})

describe('sample page', () => {
  test('shows the whole record', async () => {
    await open('samples/3')
    expect(await screen.findByRole('heading', { name: ROW.sample_code, level: 1 })).toBeTruthy()
    for (const text of ['50 cm below the water surface (0.5 m)', 'Not filtered (total metal)', '500 mL', 'Meter 4', 'Say whether this sample was filtered.']) expect(await screen.findByText(text)).toBeTruthy()
    expect(screen.getByText(/Holding time not set/)).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Delete' })).toBeNull()
    expect(screen.queryByRole('button', { name: /^Back to/ })).toBeNull()
  })

  test('warns when chromium VI has no holding time, also beside the time of other metals', async () => {
    const holding = [{ rule_id: 1, metal: null, hours: 4320, ends_at: '2099-01-01T00:00:00Z', source: 'Method A', source_url: null, rule_version: 1 }]
    await open('samples/3', { 'GET /samples/3': reply.success({ ...SAMPLE, holding, holding_not_set: ['Chromium VI (hexavalent)'] }) })
    expect(await screen.findByText(/Holding time not set: Chromium VI/)).toBeTruthy()
    expect(screen.getByText('All metals, without forms such as chromium VI')).toBeTruthy()
    expect(screen.getByText('180 days')).toBeTruthy()
  })

  test('says so when somebody else changed the status first', async () => {
    const app = await open('samples/3', { 'PUT /samples/3/status': reply.failure(409, 'Someone else changed this sample. It is now Stored.') })
    await screen.findByText('Meter 4')
    await waitFor(() => expect(calls(app, 'GET /projects/7/samples/options').length).toBeGreaterThan(0))
    await click('Change status')
    const form = within(screen.getByRole('dialog'))
    await userEvent.selectOptions(form.getByLabelText(/^New status/), 'stored')
    app.on('GET /samples/3', reply.success({ ...SAMPLE, status: 'stored', version: 5, can: { ...SAMPLE.can, next: ['lost'] } }))
    await userEvent.click(form.getByRole('button', { name: 'Change status' }))
    expect(await form.findByText(/It is now Stored/)).toBeTruthy()
    await waitFor(() => expect(calls(app, 'GET /samples/3').length).toBeGreaterThan(1))
  })

  test('changes a container with a reason, and readings', async () => {
    const app = await open('samples/3', { 'PUT /samples/3/containers/11': reply.success(SAMPLE), 'PUT /samples/3/readings': reply.success(SAMPLE) })
    await screen.findByText('Meter 4')
    await waitFor(() => expect(screen.getByRole('button', { name: 'Edit container 1' }).disabled).toBe(false))
    await click('Edit container 1')
    let form = within(screen.getByRole('dialog'))
    fireEvent.change(form.getByLabelText('Volume or mass'), { target: { value: '250' } })
    await userEvent.type(form.getByLabelText(/^Why does this change/), 'Typing mistake')
    await userEvent.click(form.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(calls(app, 'PUT /samples/3/containers/11')[0]?.data).toMatchObject({ amount: '250', unit: 'mL', version: 4, reason: 'Typing mistake' }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    await click('Change')
    form = within(screen.getByRole('dialog'))
    fireEvent.change(form.getAllByLabelText(/Value|pH: value/)[0], { target: { value: '7.4' } })
    await userEvent.click(form.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(calls(app, 'PUT /samples/3/readings')[0]?.data).toMatchObject({ version: 4, readings: [{ parameter: 'ph', value: '7.4', unit: 'pH' }] }))
  })

  test('hides what the person may not do, and prints a field record', async () => {
    await open('samples/3', { 'GET /samples/3': reply.success({ ...SAMPLE, can: { update: false, delete: false, correct: false, next: [], back: null } }) }, ['samples.view'])
    await screen.findByText('Meter 4')
    for (const name of ['Change status', 'Add a container', 'Edit container 1', 'Remove container 1']) expect(screen.queryByRole('button', { name })).toBeNull()
    expect(screen.queryByRole('link', { name: 'Edit' })).toBeNull()
    await click('Field record', 'link')
    expect(await screen.findByRole('button', { name: 'Print' })).toBeTruthy()
    expect(screen.getByRole('columnheader', { name: 'Preservation' })).toBeTruthy()
  })

  test('unknown sample', async () => {
    await open('samples/9', { 'GET /samples/9': reply.failure(404, 'Not found.') })
    expect(await screen.findByRole('heading', { name: 'Sample not found' })).toBeTruthy()
  })
})

describe('form', () => {
  const fill = async () => {
    await userEvent.selectOptions(await screen.findByLabelText(/^Sampling site/), '2')
    await click('Water', 'radio')
    await click('Surface water', 'radio')
  }
  test('only fields of the type, and one save makes one sample', async () => {
    const app = await open('samples/new?project_id=7&site_id=2', { 'POST /projects/7/samples': { ...reply.success(SAMPLE), status: 201 } })
    await fill()
    expect(screen.getByLabelText('Water body')).toBeTruthy()
    expect(screen.queryByLabelText(/Well depth/)).toBeNull()
    await click('Next')
    fireEvent.change(await screen.findByLabelText(/^Date/), { target: { value: '2026-02-01' } })
    fireEvent.change(screen.getByLabelText(/^Time\b(?! zone)/), { target: { value: '09:30' } })
    await click('Next')
    fireEvent.change(await screen.findByLabelText(/^Top/), { target: { value: '50' } })
    await userEvent.selectOptions(screen.getByLabelText(/^Unit/), 'cm')
    await userEvent.selectOptions(screen.getByLabelText(/^Measured from/), 'water')
    await click('Next')
    await click(/Add a container/)
    await userEvent.selectOptions(await screen.findByLabelText(/^Container/), 'hdpe_bottle')
    await click(/Review/)
    await click('Save sample')
    await waitFor(() => expect(calls(app, 'POST /projects/7/samples')).toHaveLength(1))
    const { data } = calls(app, 'POST /projects/7/samples')[0]
    expect(data).toMatchObject({ sampling_site_id: '2', sample_type: 'surface_water', status: 'collected', collection_date: '2026-02-01', collection_time: '09:30', collected_timezone: 'Asia/Dhaka', depth_top: '50', depth_unit: 'cm', depth_reference: 'water' })
    expect(data.request_key).toMatch(/^.{16,36}$/)
    expect(data.containers).toHaveLength(1)
    expect(data).not.toHaveProperty('sample_code')
    await waitFor(() => expect(window.location.pathname).toBe('/dashboard/samples/3'))
  })

  test('keeps what was typed on this device', async () => {
    await open('samples/new?project_id=7', {})
    await fill()
    await userEvent.type(screen.getByLabelText(/^Field ID/), 'B-99')
    await waitFor(() => expect(JSON.stringify({ ...localStorage })).toContain('B-99'))
  })

  test('after a kept draft the next sample is of the same project', async () => {
    await open('samples/new?project_id=7', {})
    await fill()
    await click('Next')
    await click('No, it is only planned', 'radio')
    await waitFor(() => expect(localStorage.getItem('metalindex.draft.1.1.sample-new')).toContain('"status":"planned"'))
    cleanup()
    await open('samples/new', { 'POST /projects/7/samples': { ...reply.success(SAMPLE), status: 201 } })
    expect(await screen.findByText(/did not save/)).toBeTruthy()
    await click(/Review/)
    await click('Save and add another')
    expect(await screen.findByText(/is saved/)).toBeTruthy()
    expect(await screen.findByLabelText(/^Sampling site/)).toBeTruthy()
  })

  test('says why a container differs from the rule before the save', async () => {
    await open('samples/new?project_id=7&site_id=2', { 'POST /projects/7/samples/check': reply.success({ errors: {}, warnings: [{ field: 'containers.0.exception_reason', message: 'The rule asks for acid.' }], site_distance_m: null }) })
    await fill()
    await click(/Containers/)
    await click(/Add a container/)
    expect(await screen.findByLabelText(/^Why it differs/)).toBeTruthy()
  })

  test('a change of somebody else asks which value to keep', async () => {
    const app = await open('samples/3/edit', { 'PUT /samples/3': { status: 409, body: { success: false, message: 'Someone else changed this sample.', code: 'edit_conflict', errors: {} } } })
    const field = await screen.findByLabelText(/^Field ID/)
    await userEvent.clear(field)
    await userEvent.type(field, 'MINE')
    app.on('GET /samples/3', reply.success({ ...SAMPLE, field_code: 'THEIRS', weather: 'Rain', version: 5 }))
    await click('Save changes')
    expect(await screen.findByRole('button', { name: 'Use theirs: THEIRS' })).toBeTruthy()
    expect(screen.getByLabelText(/^Field ID/).value).toBe('MINE')
    expect(screen.getByText(/you had not changed it: Weather/)).toBeTruthy()
    app.on('PUT /samples/3', reply.success(SAMPLE))
    await click('Keep mine: MINE')
    await click('Save changes')
    await waitFor(() => expect(calls(app, 'PUT /samples/3').at(-1).data).toMatchObject({ field_code: 'MINE', version: 5 }))
  })
})

describe('import', () => {
  const found = (rows, counts) => reply.success({ header: ['Place', 'sample_type'], columns: { sample_type: 'sample_type', site_code: 'Place' }, fields: ['site_code', 'sample_type'], required: ['site_code', 'sample_type'], rows, counts, total: rows.length })
  test('shows every row before anything is saved, then the progress', async () => {
    const row = { row: 2, result: 'ready', errors: [], warnings: [], site_code: 'ST-0002', sample_type: 'soil', collection_date: null, field_code: null }
    const run = { id: 5, project_id: 7, original_name: 'field.csv', status: 'running', total: 300, processed: 100, imported: 99, existing: 0, refused: 1, problems: [{ row: 9, column: 'Place', message: 'No such site.' }], open: true }
    const app = await open('samples/import?project_id=7', {
      'POST /samples/import': ({ data }) => (data.get('preview') ? found([{ ...row, row: 3, result: 'invalid', errors: [{ column: 'Place', message: 'No site has this code.' }] }, row], { ready: 1, exists: 0, invalid: 1 }) : { ...reply.success(run), status: 202 }),
      'GET /samples/imports/5': reply.success(run), 'DELETE /samples/imports/5': reply.success({ ...run, status: 'cancelled', open: false }),
    })
    await userEvent.upload(await screen.findByLabelText(/^CSV file/), new File(['Place,sample_type'], 'field.csv', { type: 'text/csv' }))
    await click('Check the file')
    expect(await screen.findByText('No site has this code.')).toBeTruthy()
    expect(calls(app, 'POST /samples/import')).toHaveLength(1)
    await click('Import 1 sample')
    await userEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Import' }))
    expect(await screen.findByText(/100 of 300 rows done/)).toBeTruthy()
    expect(screen.getByRole('progressbar').getAttribute('aria-valuenow')).toBe('100')
    expect(screen.getByText('No such site.')).toBeTruthy()
    app.on('GET /samples/imports/5', reply.success({ ...run, status: 'cancelled', open: false }))
    await click('Cancel the import')
    expect(await screen.findByText('Import cancelled')).toBeTruthy()
    expect(calls(app, 'DELETE /samples/imports/5')).toHaveLength(1)
  })
})

describe('preservation rules', () => {
  const meta = { can_manage: true, metals: [{ id: 1, symbol: 'Pb', name: 'Lead' }], types: OPTIONS.types, containers: OPTIONS.containers, preservations: OPTIONS.preservations }
  test('a rule needs a source, and days become hours', async () => {
    const app = await open('preservation-rules', { 'GET /preservation-rules': reply.success([], meta), 'POST /preservation-rules': reply.success({ id: 1 }) })
    expect(await screen.findByText('No rules yet')).toBeTruthy()
    await click('New rule')
    const form = within(screen.getByRole('dialog'))
    await userEvent.selectOptions(form.getByLabelText(/^Sample type/), 'surface_water')
    await userEvent.type(form.getByLabelText(/^Source/), 'Method of the laboratory')
    await userEvent.type(form.getByRole('spinbutton', { name: 'Holding time' }), '10')
    await userEvent.click(form.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(calls(app, 'POST /preservation-rules')[0]?.data).toMatchObject({ sample_type: 'surface_water', heavy_metal_id: null, holding_hours: 240, source: 'Method of the laboratory' }))
  })
})
