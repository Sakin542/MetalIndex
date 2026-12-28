import { beforeEach, describe, expect, test } from 'vitest'
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { areaOf, fieldsOf, fmtLength, monthDays, partsOf, readCorners, shiftMonth } from '../lib/sampling.js'
import { inOrganization, makeOrganization, makeProject, makeUser, page, renderApp, reply } from './app.jsx'

const ORG = makeOrganization(1, 'River Institute', 'member')
const PROJECT = makeProject(7, 'Buriganga', {}, { add_sites: true })
const CLOSED = makeProject(8, 'Finished', { status: 'completed' }, { add_sites: false })
const AREA = { type: 'Polygon', coordinates: [[[90.4, 23.7], [90.42, 23.7], [90.42, 23.72], [90.4, 23.7]]] }
const CAN = { update: true, approve: true, new_version: false, archive: true, restore: false, create_sites: false, schedule: true }
const NONE = Object.fromEntries(Object.keys(CAN).map((key) => [key, false]))
const RUN = { id: 3, status: 'done', progress: 100, message: null, points: 2, algorithm_version: '1.0', settings: { by: 'spacing', spacing: 500, pattern: 'square', rotation: 0, seed: 42 }, summary: { spacing: 500, notes: [] }, created_at: '2026-06-01T10:00:00+06:00', finished_at: '2026-06-01T10:00:01+06:00' }
const makePlan = (extra = {}, can = CAN) => ({
  id: 5, name: 'Topsoil', version_number: 1, project: { id: 7, name: 'Buriganga', project_code: 'MI-2026-007' }, sample_environment: 'soil', method: 'grid', target_points: null, status: 'draft', points: 2, undecided: 2, without_site: 0, visits: 0,
  created_by: 'Rahim Uddin', approved_at: null, approved_by: null, created_at: '2026-06-01T10:00:00+06:00', updated_at: '2026-06-01T10:00:00+06:00', version: 4, version_note: null, objective: 'Map lead', assumptions: null, area_source: 'drawn', area: AREA, line: null,
  settings: { by: 'spacing', spacing: 500, pattern: 'square', rotation: 0, start: 'random', seed: 42 }, seasons: null, target_density: null, target_density_source: null, strata: [], exclusions: [], run: RUN, generated: RUN, outdated: false, ...extra, can,
})
const GAPS = [{ latitude: 23.705, longitude: 90.41, distance_m: 1800, precision_m: 10, large: true }]
const DENSITY = { points: 2, per_km2: 0.5, km2_per_point: 2, nearest: { average_m: 500, min_m: 500, max_m: 500 }, area: { total_km2: 5, excluded_km2: 1, usable_km2: 4 }, line_km: null, per_km: null, strata: [], gaps: GAPS, projection: { name: 'Lambert azimuthal equal area' }, warnings: [] }
const onMap = (id, label, extra = {}) => ({ id, label, latitude: 23.705, longitude: 90.41, stratum: null, status: 'suggested', moved_from: null, is_background: false, has_site: false, near_site: false, ...extra })
const MAP = { area: AREA, line: null, exclusions: [], strata: [], grid: null, points: [onMap(1, 'P01'), onMap(2, 'P02')], density: DENSITY }
const makePoint = (id, label, extra = {}) => ({
  id, label, latitude: 23.705, longitude: 90.41, stratum: null, origin: 'generated', reason: 'Grid, row 1', status: 'suggested', decision_reason: null, decided_at: null, original: null, is_background: false, replaces: null, site: null, near_site: null, warnings: [], ...extra,
})
const withMeta = (answer, meta) => ({ ...answer, body: { ...answer.body, meta: { ...answer.body.meta, ...meta } } })
const points = (rows) => withMeta(page(rows), { counts: { suggested: rows.filter((x) => x.status === 'suggested').length } })
const makeVisit = (extra = {}) => ({
  id: 11, plan: { id: 5, name: 'Topsoil', version_number: 1 }, project: { id: 7, name: 'Buriganga' }, start_date: '2026-06-10', end_date: '2026-06-11', status: 'planned', status_reason: null, overdue: true, every: 'monthly', repeated: true, season: null, point_ids: null,
  equipment: ['Auger'], notes: null, team: [{ id: 1, name: 'Rahim Uddin', is_leader: true }], warnings: [], version: 2, can: { update: true, report: true }, ...extra,
})
const visits = (rows) => withMeta(page(rows), { today: '2026-06-15' })
const refused = (status, code, message, data) => ({ status, body: { success: false, message, code, errors: {}, data } })
const PERMISSIONS = ['projects.view', 'sampling_plans.view', 'sampling_plans.create']
const open = (path, { plan = makePlan(), ...routes } = {}, permissions = PERMISSIONS) => renderApp(`/dashboard${path}`, makeUser('researcher', permissions), inOrganization(ORG, {
  'GET /projects': page([PROJECT, CLOSED]), 'GET /projects/7': reply.success(PROJECT), 'GET /projects/7/members': page([{ id: 1, name: 'Rahim Uddin', is_active: true }]),
  'GET /sampling-plans': withMeta(page([plan]), { can_create: true }), [`GET /sampling-plans/${plan.id}`]: reply.success(plan), 'GET /sampling-plans/5/map': reply.success(MAP), 'GET /sampling-plans/5/points': points([makePoint(1, 'P01'), makePoint(2, 'P02')]),
  'GET /sampling-plans/5/visits': visits([]), 'GET /sampling-visits': visits([makeVisit()]), 'GET /sampling-plans/5/versions': reply.success([plan]), 'GET /sampling-plans/5/history': page([]),
  'POST /sampling-plans/5/check': reply.success({ projection: {}, area: DENSITY.area, line_km: null, strata: [], overlap_km2: 0, uncovered_km2: 0, overlap: null, uncovered: null, warnings: [], preview: { points: 17, spacing: 500, notes: [] } }), ...routes,
}))
const sent = (app, key) => app.calls.filter((c) => c.key === key)
const click = async (name, scope = screen) => userEvent.click(await scope.findByRole('button', { name }))
const dialog = () => within(screen.getByRole('dialog'))
const at = () => window.location.pathname + window.location.search
const put = async (label, value) => fireEvent.change(await screen.findByLabelText(label), { target: { value } })

beforeEach(() => localStorage.clear())

describe('helpers', () => {
  test('typed corners: comma or space, empty lines, and the first line that is wrong', () => {
    expect(readCorners('23.7, 90.4\n\n23.8 90.5')).toEqual({ corners: [{ lat: 23.7, lng: 90.4 }, { lat: 23.8, lng: 90.5 }], wrong: null })
    expect(readCorners('23.7, 90.4\nabc')).toMatchObject({ wrong: 2 })
    expect(readCorners('95, 90.4').wrong).toBe(1)
  })
  test('areas keep their holes and lose heights', () => {
    const ring = [[1, 1, 9], [2, 1, 9], [2, 2, 9], [1, 1, 9]]
    const both = areaOf([[ring, ring], [ring]])
    expect(both.type).toBe('MultiPolygon')
    expect(both.coordinates[0]).toHaveLength(2)
    expect(both.coordinates[0][0][0]).toEqual([1, 1])
    expect(partsOf(both)).toHaveLength(2)
    expect(areaOf([])).toBeNull()
  })
  test('only properties that every shape has can be the category', () => {
    const feature = (properties) => ({ type: 'Feature', properties, geometry: AREA })
    expect(fieldsOf({ type: 'FeatureCollection', features: [feature({ use: 'farm', note: 'x', deep: {} }), feature({ use: 'town', deep: {} })] })).toEqual(['use'])
  })
  test('months start on Monday and pass the end of a year', () => {
    const days = monthDays('2028-02')
    expect([days[0], days.at(-1), days.length % 7]).toEqual(['2028-01-31', '2028-03-05', 0])
    expect(days).toContain('2028-02-29')
    expect([shiftMonth('2026-12', 1), shiftMonth('2026-01', -1)]).toEqual(['2027-01', '2025-12'])
  })
  test('lengths change to km from 1,000 m', () => {
    const p = ORG.preferences
    expect([fmtLength(500, p), fmtLength(1800, p), fmtLength(null, p)]).toEqual(['500 m', '1.8 km', '–'])
  })
})

describe('list', () => {
  test('filters ask the API', async () => {
    const app = await open('/sampling-plans')
    expect((await screen.findByRole('link', { name: 'Topsoil' })).getAttribute('href')).toBe('/dashboard/sampling-plans/5')
    expect(screen.getByRole('link', { name: 'New plan' })).toBeTruthy()
    await userEvent.selectOptions(screen.getByLabelText('Method'), 'line')
    await userEvent.selectOptions(screen.getByLabelText('Status'), 'archived')
    await waitFor(() => expect(sent(app, 'GET /sampling-plans').at(-1).params).toMatchObject({ method: 'line', status: 'archived' }))
  })
  test('without the permission to create there is no button and the address is closed', async () => {
    await open('/sampling-plans/new', {}, ['sampling_plans.view'])
    expect(await screen.findByRole('heading', { name: 'Access denied' })).toBeTruthy()
  })
  test('a plan that cannot be seen says so', async () => {
    await open('/sampling-plans/99')
    expect(await screen.findByRole('heading', { name: 'Sampling plan not found' })).toBeTruthy()
  })
})

describe('builder', () => {
  test('a new plan needs a project that can take one, and goes on with the area', async () => {
    const app = await open('/sampling-plans/new', { 'POST /projects/7/sampling-plans': reply.success(makePlan()) })
    await screen.findByRole('option', { name: 'Buriganga (MI-2026-007)' })
    expect(screen.queryByRole('option', { name: /Finished/ })).toBeNull()
    await put(/^Name/, 'Topsoil')
    await click('Save and continue')
    expect(await screen.findByText('Choose the project.')).toBeTruthy()
    await userEvent.selectOptions(screen.getByLabelText(/^Project/), '7')
    await userEvent.selectOptions(screen.getByLabelText(/^What is sampled/), 'soil')
    await click('Save and continue')
    await waitFor(() => expect(at()).toBe('/dashboard/sampling-plans/5/edit?step=area'))
    expect(sent(app, 'POST /projects/7/sampling-plans')[0].data).toMatchObject({ name: 'Topsoil', sample_environment: 'soil', method: 'grid', target_points: null })
  })

  test('an area is typed without the map, and a drawing that is not finished is never lost by saving', async () => {
    const app = await open('/sampling-plans/5/edit?step=area', { plan: makePlan({ area: null, area_source: null, points: 0 }), 'PUT /sampling-plans/5': reply.success(makePlan()) })
    await click('Draw an area')
    await put(/^Coordinates/, '23.70, 90.40\n23.70, 90.42\n23.72, 90.42')
    await click('Save')
    expect(await screen.findByText('Finish the drawing first, or stop it.')).toBeTruthy()
    expect(sent(app, 'PUT /sampling-plans/5')).toEqual([])
    await click('Finish area')
    await click('Save')
    await waitFor(() => expect(sent(app, 'PUT /sampling-plans/5')).toHaveLength(1))
    expect(sent(app, 'PUT /sampling-plans/5')[0].data).toEqual({ area: { type: 'Polygon', coordinates: [[[90.4, 23.7], [90.42, 23.7], [90.42, 23.72], [90.4, 23.7]]] }, area_source: 'drawn', version: 4 })
  })

  test('the study area of the project can be used', async () => {
    const app = await open('/sampling-plans/5/edit?step=area', { plan: makePlan({ area: null, area_source: null }), 'GET /projects/7': reply.success({ ...PROJECT, study_area: { boundary: AREA } }), 'PUT /sampling-plans/5': reply.success(makePlan()) })
    await waitFor(() => expect(screen.getByRole('button', { name: 'Use the study area of the project' }).disabled).toBe(false))
    await click('Use the study area of the project')
    await click('Save and continue')
    await waitFor(() => expect(at()).toBe('/dashboard/sampling-plans/5/edit?step=method'))
    expect(sent(app, 'PUT /sampling-plans/5')[0].data).toMatchObject({ area: AREA, area_source: 'study_area' })
  })

  test('an exclusion zone needs a reason and is saved at once', async () => {
    const app = await open('/sampling-plans/5/edit?step=area', { 'PUT /sampling-plans/5/exclusions': reply.success(makePlan({ exclusions: [{ id: 1, name: 'Depot', reason: 'restricted', geometry: AREA }] })) })
    await click('Add exclusion zone')
    await userEvent.type(dialog().getByLabelText(/^Name/), 'Depot')
    await userEvent.selectOptions(dialog().getByLabelText(/^Reason/), 'restricted')
    await click('Draw an area', dialog())
    fireEvent.change(dialog().getByLabelText(/^Coordinates/), { target: { value: '23.70, 90.40\n23.70, 90.42\n23.72, 90.42' } })
    await click('Finish area', dialog())
    await click('Save', dialog())
    expect(await screen.findByRole('cell', { name: 'Depot' })).toBeTruthy()
    expect(sent(app, 'PUT /sampling-plans/5/exclusions')[0].data).toMatchObject({ version: 4, zones: [{ name: 'Depot', reason: 'restricted', geometry: { type: 'Polygon' } }] })
  })

  test('every method says what it does, and a change that removes points asks first', async () => {
    let calls = 0
    const app = await open('/sampling-plans/5/edit?step=method', { 'PUT /sampling-plans/5': () => (calls++ ? reply.success(makePlan({ method: 'random' })) : refused(409, 'points_removed', 'The 2 points of this plan are removed.')) })
    expect(await screen.findAllByRole('radio')).toHaveLength(5)
    await userEvent.click(screen.getByRole('radio', { name: /^Random.*same chance.*Use it to/ }))
    await click('Save')
    expect(await screen.findByText('The 2 points of this plan are removed.')).toBeTruthy()
    await click('Change the method')
    await waitFor(() => expect(sent(app, 'PUT /sampling-plans/5')).toHaveLength(2))
    expect(sent(app, 'PUT /sampling-plans/5').map((c) => c.data.remove_points)).toEqual([undefined, true])
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
  })

  test('settings show the number of points before they are saved, and leaving asks', async () => {
    const app = await open('/sampling-plans/5/edit?step=settings')
    expect(await screen.findByText('These settings give 17 points, 500 m apart.', {}, { timeout: 3000 })).toBeTruthy()
    await put(/^Spacing in metres/, '250')
    await waitFor(() => expect(sent(app, 'POST /sampling-plans/5/check').at(-1).data.settings.spacing).toBe('250'), { timeout: 3000 })
    await userEvent.click(screen.getByRole('link', { name: /Preview/ }))
    expect(await screen.findByText('Leave without saving?')).toBeTruthy()
    expect(at()).toBe('/dashboard/sampling-plans/5/edit?step=settings')
  })

  test('the helper for the number of samples shows formula and assumptions as guidance', async () => {
    await open('/sampling-plans/5/edit?step=settings', { 'GET /sampling-plans/sample-size': reply.success({ points: 97, z: 1.96, formula: 'n = (z × s / E)²', assumptions: ['The samples are independent.'] }) })
    await put(/^Expected standard deviation/, '10')
    await put(/^Margin of error/, '2')
    await click('Calculate')
    expect(await screen.findByText('The samples are independent.')).toBeTruthy()
    expect(screen.getByText(/guidance, not a rule/)).toBeTruthy()
    await click('Use 97 points')
    expect(screen.getByLabelText(/^Number of points/).value).toBe('97')
  })

  test('generating again asks before points are lost, and says why it failed', async () => {
    let calls = 0
    const app = await open('/sampling-plans/5/edit?step=preview', { 'POST /sampling-plans/5/generate': () => (calls++ ? refused(422, 'no_fit', 'Only 12 of 50 points fit after 1,000 attempts.') : refused(409, 'confirm_points', 'Decisions about 2 points are lost.')) })
    await click('Generate again')
    expect(await screen.findByText('Decisions about 2 points are lost.')).toBeTruthy()
    await click('Generate', dialog())
    expect(await screen.findByText('Only 12 of 50 points fit after 1,000 attempts.')).toBeTruthy()
    expect(sent(app, 'POST /sampling-plans/5/generate').map((c) => c.data.confirm)).toEqual([[], ['points']])
  })

  test('a plan in the queue shows its progress and can be stopped', async () => {
    const run = { ...RUN, status: 'running', progress: 40 }
    const app = await open('/sampling-plans/5/edit?step=preview', { plan: makePlan({ run }), 'GET /sampling-plans/5/generate': reply.success({ run }), 'DELETE /sampling-plans/5/generate': reply.success({ run: { ...run, status: 'cancelled' } }) })
    expect((await screen.findByRole('progressbar')).value).toBe(40)
    await click('Stop')
    await waitFor(() => expect(screen.queryByRole('progressbar')).toBeNull())
    expect(sent(app, 'DELETE /sampling-plans/5/generate')).toHaveLength(1)
  })

  test('approval waits for every decision and reminds of background locations', async () => {
    await open('/sampling-plans/5/edit?step=approve')
    expect(await screen.findByText(/2 points have no decision yet/)).toBeTruthy()
    expect(await screen.findByText(/No background or control location is marked/)).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Approve the plan' }).disabled).toBe(true)
  })

  test('an approved plan opens the page of the plan', async () => {
    const plan = makePlan({ undecided: 0 })
    const locked = makePlan({ undecided: 0, status: 'approved', without_site: 2 }, { ...NONE, new_version: true, create_sites: true, schedule: true })
    const app = await open('/sampling-plans/5/edit?step=approve', { plan, 'POST /sampling-plans/5/approve': reply.success(locked) })
    await click('Approve the plan')
    app.on('GET /sampling-plans/5', reply.success(locked))
    await click('Approve', dialog())
    expect(await screen.findByText(/The method, settings and points are locked/)).toBeTruthy()
    expect(at()).toBe('/dashboard/sampling-plans/5')
    expect(screen.queryByRole('link', { name: 'Continue planning' })).toBeNull()
    expect(screen.queryByRole('button', { name: 'Move P01' })).toBeNull()
  })
})

describe('points', () => {
  test('one or many are accepted; rejecting and moving need a reason', async () => {
    const app = await open('/sampling-plans/5/edit?step=points', {
      'POST /sampling-plans/5/points/decide': reply.success({ changed: 1 }), 'PUT /sampling-plans/5/points/2': reply.success(makePoint(2, 'P02', { warnings: [{ code: 'outside', message: 'This place is outside the area.' }] })),
    })
    await click('Accept P01')
    await click(/^Accept all 2/)
    await waitFor(() => expect(sent(app, 'POST /sampling-plans/5/points/decide').map((c) => c.data)).toEqual([{ action: 'accept', points: [1] }, { action: 'accept' }]))
    await click('Reject P01')
    await click('Reject', dialog())
    expect(await screen.findByText(/^Give a reason/)).toBeTruthy()
    await userEvent.type(dialog().getByLabelText(/^Reason/), 'Private land')
    await click('Reject', dialog())
    await waitFor(() => expect(sent(app, 'POST /sampling-plans/5/points/decide').at(-1).data).toEqual({ action: 'reject', points: [1], reason: 'Private land' }))
    await click('Move P02')
    await put(/^Latitude/, '23.9')
    await userEvent.type(dialog().getByLabelText(/^Reason/), 'No access')
    await click('Move', dialog())
    expect(await screen.findByText('P02: This place is outside the area.')).toBeTruthy()
    expect(sent(app, 'PUT /sampling-plans/5/points/2')[0].data).toMatchObject({ latitude: '23.9', reason: 'No access' })
  })
  test('a site that is close is offered instead of a new one', async () => {
    const app = await open('/sampling-plans/5/edit?step=points', { 'GET /sampling-plans/5/points': points([makePoint(1, 'P01', { near_site: { id: 9, site_code: 'S009', site_name: 'Old well', distance_m: 41.6 } })]), 'PUT /sampling-plans/5/points/1': reply.success(makePoint(1, 'P01')) })
    expect(await screen.findByText(/S009 Old well is 42 m away/)).toBeTruthy()
    await click('Use the site S009 for P01')
    await waitFor(() => expect(sent(app, 'PUT /sampling-plans/5/points/1')[0].data).toEqual({ sampling_site_id: 9 }))
  })
  test('nothing is called AI', async () => {
    await open('/sampling-plans/5/edit?step=points')
    await screen.findByRole('button', { name: 'Accept P01' })
    expect(document.querySelector('main').textContent).not.toMatch(/\bAI\b/)
  })
})

describe('plan page', () => {
  test('sites are made in parts until none is left', async () => {
    let calls = 0
    const app = await open('/sampling-plans/5', { plan: makePlan({ status: 'approved', without_site: 300 }, { ...NONE, create_sites: true }), 'POST /sampling-plans/5/create-sites': () => reply.success(calls++ ? { created: 50, left: 0 } : { created: 250, left: 50 }) })
    await click('Create 300 sites')
    await userEvent.selectOptions(dialog().getByLabelText(/^Type of the sites/), 'river')
    await click('Create the sites', dialog())
    expect(await screen.findByText('300 sampling sites created.')).toBeTruthy()
    expect(sent(app, 'POST /sampling-plans/5/create-sites')).toHaveLength(2)
  })
  test('a new version opens the draft that exists already', async () => {
    await open('/sampling-plans/5', { plan: makePlan({ status: 'approved' }, { ...NONE, new_version: true }), 'POST /sampling-plans/5/versions': refused(409, 'draft_exists', 'There is a draft.', { id: 6 }), 'GET /sampling-plans/6': reply.success({ ...makePlan({ version_number: 2 }), id: 6 }), 'GET /sampling-plans/6/map': reply.success(MAP) })
    await click('New version')
    await userEvent.type(dialog().getByLabelText(/^Reason/), 'More points in the north')
    await click('Start a new version', dialog())
    await waitFor(() => expect(at()).toBe('/dashboard/sampling-plans/6/edit?step=method'))
  })
  test('who may only read gets no buttons that change something', async () => {
    await open('/sampling-plans/5', { plan: makePlan({ status: 'approved', without_site: 2 }, NONE), 'GET /sampling-plans/5/visits': visits([makeVisit({ can: { update: false, report: false } })]) }, ['sampling_plans.view'])
    expect(await screen.findByText(/^Equipment: Auger|All points of the plan/)).toBeTruthy()
    expect(screen.queryByRole('button', { name: /Create|New version|Archive|Plan a visit|Edit the visit|Report on|Accept|Reject/ })).toBeNull()
    expect(screen.getByLabelText('Download')).toBeTruthy()
  })
  test('two plans are compared number by number', async () => {
    const other = { ...makePlan({ version_number: 2, method: 'random' }), id: 6 }
    await open('/sampling-plans/compare?a=5&b=6', { 'GET /sampling-plans/6': reply.success(other), 'GET /sampling-plans/6/map': reply.success({ ...MAP, density: { ...DENSITY, points: 9 } }) })
    const row = within((await screen.findByRole('rowheader', { name: 'Points' })).closest('tr'))
    expect(row.getAllByRole('cell').map((c) => c.textContent)).toEqual(['2', '9'])
  })
  test('the field sheet has the points, the reasons and the open visits', async () => {
    const app = await open('/sampling-plans/5/sheet', { 'GET /sampling-plans/5/export': reply.success({ plan: makePlan(), map: { ...MAP, points: [onMap(1, 'P01'), onMap(2, 'P02', { status: 'rejected' })] }, reasons: { 1: 'Grid, row 1' }, visits: [makeVisit()] }) })
    expect(await screen.findByRole('cell', { name: '23.705000, 90.410000' })).toBeTruthy()
    expect(screen.queryByRole('cell', { name: 'P02' })).toBeNull()
    expect(screen.getByRole('cell', { name: 'Auger' })).toBeTruthy()
    expect(sent(app, 'GET /sampling-plans/5/export')[0].params).toMatchObject({ format: 'sheet' })
  })
})

describe('schedule', () => {
  test('a visit with an example of seasons is planned', async () => {
    const app = await open('/sampling-plans/5', { 'POST /sampling-plans/5/visits': reply.success([makeVisit({ warnings: ['Outside the dates of the project.'] })]) })
    await click('Plan a visit')
    await put(/^First day/, '2026-06-10')
    await userEvent.selectOptions(dialog().getByLabelText('Repeat'), 'seasonal')
    expect(dialog().getByLabelText('Name of season 1').value).toBe('Pre-monsoon')
    await userEvent.click(await dialog().findByRole('checkbox', { name: 'Rahim Uddin' }))
    await userEvent.selectOptions(dialog().getByLabelText('Leader'), '1')
    await click('Save', dialog())
    expect(await screen.findByText(/Outside the dates of the project/)).toBeTruthy()
    const { data } = sent(app, 'POST /sampling-plans/5/visits')[0]
    expect(data).toMatchObject({ start_date: '2026-06-10', end_date: '2026-06-10', every: 'seasonal', count: 4, members: [1], leader_id: 1, point_ids: null })
    expect(data.seasons.map((s) => s.name)).toEqual(['Pre-monsoon', 'Monsoon', 'Post-monsoon'])
  })
  test('moving a repeated visit asks which ones', async () => {
    let calls = 0
    const app = await open('/schedule', { 'PUT /sampling-plans/5/visits/11': () => (calls++ ? reply.success([makeVisit()]) : refused(409, 'choose_scope', 'This visit is repeated.', { later: 3 })) })
    await click('List')
    await click(/^Edit the visit of/)
    await put(/^First day/, '2026-06-20')
    await put(/^Last day/, '2026-06-20')
    await click('Save', dialog())
    await userEvent.click(await dialog().findByRole('radio', { name: 'This and the 3 later visits' }))
    await click('Save', dialog())
    await waitFor(() => expect(sent(app, 'PUT /sampling-plans/5/visits/11').map((c) => c.data.scope)).toEqual([null, 'following']))
  })
  test('the calendar moves by months, marks overdue visits, and a missed one needs a reason', async () => {
    const app = await open('/schedule', { 'PUT /sampling-plans/5/visits/11/status': reply.failure(422, 'Check.', { reason: ['Give a reason.'] }) })
    await click('Previous month')
    await waitFor(() => expect(sent(app, 'GET /sampling-visits').length).toBeGreaterThan(1))
    expect(sent(app, 'GET /sampling-visits').at(-1).params).toMatchObject({ per_page: 100 })
    await click('List')
    expect(await screen.findByText('Overdue', { selector: 'span' })).toBeTruthy()
    await click(/^Report on the visit of/)
    await userEvent.selectOptions(dialog().getByLabelText('Status'), 'missed')
    await click('Save', dialog())
    expect(await screen.findByText('Give a reason.')).toBeTruthy()
    expect(sent(app, 'PUT /sampling-plans/5/visits/11/status')[0].data).toMatchObject({ status: 'missed', version: 2 })
  })
})
