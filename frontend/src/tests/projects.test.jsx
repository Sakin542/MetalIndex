import { beforeEach, describe, expect, test } from 'vitest'
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { boundaryArea, gantt, polygonsOf, statusAction, toPolygon } from '../lib/projects.js'
import { inOrganization, makeOrganization, makeProject, makeUser, page, renderApp, reply } from './app.jsx'

const ORG = { ...makeOrganization(1, 'River Institute', 'member'), preferences: { timezone: 'UTC', language: 'en', date_format: 'YYYY-MM-DD', number_format: 'comma_dot', water_unit: 'mg/L', soil_sediment_unit: 'mg/kg' } }
const MANAGER = { update: true, change_status: true, manage_members: true, duplicate: true }
const list = (rows, can = true) => {
  const answer = page(rows)
  return { ...answer, body: { ...answer.body, meta: { ...answer.body.meta, can_create: can } } }
}
const conflict = (code, message, data) => ({ status: 409, body: { success: false, code, message, ...(data ? { data } : {}) } })
const PEOPLE = [{ id: 1, name: 'Rahim Uddin', member_role: 'manager', responsibility: null, joined_at: '2026-01-01', is_active: true }, { id: 2, name: 'Nadia Islam', member_role: 'researcher', responsibility: 'Field work', joined_at: '2026-01-05', is_active: true }]
const open = (path, project, routes = {}, permissions = ['projects.view', 'projects.create']) =>
  renderApp(`/dashboard/projects${path}`, makeUser('project_manager', permissions), inOrganization(ORG, {
    'GET /projects': list(project ? [project] : []), 'GET /metals': page([{ id: 1, symbol: 'Pb', name: 'Lead' }]), 'GET /attachments': page([]),
    ...(project ? { [`GET /projects/${project.id}`]: reply.success(project), [`GET /projects/${project.id}/members`]: reply.success(PEOPLE), [`GET /projects/${project.id}/milestones`]: reply.success([], { today: project.today }) } : {}), ...routes,
  }))
const sent = (app, key) => app.calls.filter((c) => c.key === key)
const click = async (name, scope = screen) => userEvent.click(await scope.findByRole('button', { name }))
const dialog = () => within(screen.getByRole('dialog'))
const at = () => window.location.pathname + window.location.search

beforeEach(() => localStorage.clear())

describe('calculations', () => {
  test('a bar covers its first and last day', () => {
    const { bars, months, position } = gantt([{ id: 1, start_date: '2026-01-01', due_date: '2026-01-10' }], { start_date: '2026-01-01', end_date: '2026-04-10' })
    expect(bars[0]).toMatchObject({ left: 0, width: 10 }) // 10 of 100 days
    expect(months.map((m) => m.month)).toEqual(['2026-01', '2026-02', '2026-03', '2026-04'])
    expect(position('2026-02-20')).toBe(50)
    expect(position('2025-12-31')).toBeNull()
  })

  test('the area of a boundary is measured on the Earth, without holes', () => {
    const square = (from, to) => [[from, from], [to, from], [to, to], [from, to], [from, from]]
    const full = boundaryArea({ type: 'Polygon', coordinates: [square(0, 1)] })
    expect(full).toBeGreaterThan(12300)
    expect(full).toBeLessThan(12400)
    expect(boundaryArea({ type: 'Feature', geometry: { type: 'Polygon', coordinates: [square(0, 1), square(0.25, 0.75)] } })).toBeCloseTo(full * 0.75, -1)
    expect(() => polygonsOf({ type: 'Point', coordinates: [90, 23] })).toThrow()
    const ring = toPolygon([{ lat: 23, lng: 90 }, { lat: 23, lng: 91 }, { lat: 24, lng: 91 }]).coordinates[0]
    expect(ring).toEqual([[90, 23], [91, 23], [91, 24], [90, 23]])
  })

  test('buttons say what happens', () => {
    expect(['draft', 'on_hold', 'completed'].map((from) => statusAction(from, 'active'))).toEqual(['Activate', 'Continue', 'Reopen'])
  })
})

describe('list', () => {
  test('cards by default, a table on request, and filters go to the API', async () => {
    const app = await open('', makeProject(7, 'Buriganga', { progress: { achieved: 1, counted: 4, dropped: 1, percent: 25 } }))
    expect((await screen.findByRole('link', { name: 'Buriganga' })).getAttribute('href')).toBe('/dashboard/projects/7')
    expect(screen.getByText('1 of 4 achieved')).toBeTruthy()
    await userEvent.selectOptions(screen.getByLabelText('Status'), 'on_hold')
    await userEvent.selectOptions(screen.getByLabelText('Sort by'), 'updated_at:desc')
    await userEvent.click(screen.getByLabelText('My projects'))
    await click('More filters')
    await userEvent.selectOptions(screen.getByLabelText('Environment'), 'sediment')
    await waitFor(() => expect(sent(app, 'GET /projects').at(-1).params).toMatchObject({ status: 'on_hold', sort: 'updated_at', direction: 'desc', mine: '1', environment: 'sediment', per_page: 12 }))
    expect(sent(app, 'GET /projects').at(-1).params).not.toHaveProperty('view')
    await click('Table')
    expect(await screen.findByRole('columnheader', { name: 'Objectives' })).toBeTruthy()
  })

  test('who may not create sees no button, and the page is closed', async () => {
    await open('', null, { 'GET /projects': list([], false) }, ['projects.view'])
    expect(await screen.findByText('A Project Manager adds you to a project.')).toBeTruthy()
    expect(screen.queryByRole('link', { name: 'New project' })).toBeNull()
  })

  test('the address of the form is closed without the permission', async () => {
    await open('/new', null, {}, ['projects.view'])
    expect(await screen.findByRole('heading', { name: 'Access denied' })).toBeTruthy()
  })
})

describe('create', () => {
  const draft = makeProject(8, 'Turag', { status: 'draft', start_date: null, end_date: null, missing: ['A start date.'], next_statuses: [{ status: 'active', needs_reason: false }] }, MANAGER)

  test('a title is enough, then step by step', async () => {
    const app = await open('/new', null, { 'POST /projects': reply.success(draft), 'GET /projects/8': reply.success(draft) })
    await userEvent.type(await screen.findByLabelText(/^Title/), 'Turag')
    await userEvent.type(screen.getByLabelText(/^Keywords/), 'river, , lead')
    await click('Save and continue')
    await waitFor(() => expect(at()).toBe('/dashboard/projects/8/setup?step=objectives'))
    expect(sent(app, 'POST /projects')[0].data).toMatchObject({ name: 'Turag', project_code: null, keywords: ['river', 'lead'], environments: [] })
    expect(screen.queryByRole('dialog')).toBeNull()
    await userEvent.click(await screen.findByRole('link', { name: 'Continue' }))
    expect(await screen.findByText(/No boundary yet/)).toBeTruthy()
    await userEvent.click(screen.getByRole('link', { name: /Review$/ }))
    expect(await screen.findByText('A start date.')).toBeTruthy()
    await click('Activate')
    expect(dialog().getByRole('button', { name: 'Activate' }).disabled).toBe(true)
  })

  test('mistakes stay next to their field', async () => {
    await open('/new', null, { 'POST /projects': reply.failure(422, 'Check the form.', { name: ['Give the project a title.'] }) })
    await click('Save and close')
    expect(await screen.findByText('Give the project a title.')).toBeTruthy()
    expect(at()).toBe('/dashboard/projects/new')
  })

  test('leaving with unsaved changes asks first', async () => {
    const app = await open('/new', null)
    await userEvent.type(await screen.findByLabelText(/^Title/), 'Turag')
    await click('Cancel')
    expect(dialog().getByText('The changes on this page are lost.')).toBeTruthy()
    await userEvent.click(dialog().getByRole('button', { name: 'Cancel' }))
    expect(screen.getByLabelText(/^Title/).value).toBe('Turag')
    await userEvent.click(screen.getAllByRole('button', { name: 'Cancel' })[0])
    await click('Leave', dialog())
    await waitFor(() => expect(at()).toBe('/dashboard/projects'))
    expect(sent(app, 'POST /projects')).toEqual([])
  })
})

describe('one project', () => {
  const objective = (id, title, status = 'not_started', extra = {}) => ({ id, title, description: null, position: id, status, owner: null, target_date: null, success_measure: null, version: 1, can: { report: false }, ...extra })
  const PLAN = makeProject(7, 'Buriganga', { objectives: [objective(1, 'Map lead', 'achieved'), objective(2, 'Find sources')], progress: { achieved: 1, counted: 2, dropped: 0, percent: 50 }, next_statuses: [{ status: 'on_hold', needs_reason: true }, { status: 'completed', needs_reason: false }] }, MANAGER)

  test('the overview shows real numbers, or says that there are none', async () => {
    await open('/7', PLAN, { 'GET /projects/7/progress': reply.success({ sites: 0, samples: 0, samples_received: 0, results: { pending: 0, signed_off: 0, approved: 0 }, qaqc_open: 0, tasks: { open: 0, done: 0, late: 0 } }) }, ['projects.view', 'projects.view_progress'])
    expect(await screen.findByRole('heading', { level: 1, name: 'Buriganga' })).toBeTruthy()
    expect(await screen.findByText('1 achieved ÷ 2 that were not dropped = 50 %.')).toBeTruthy()
    expect(await screen.findByText('0 approved, 0 to review')).toBeTruthy()
    expect(screen.getByText('No study area yet')).toBeTruthy()
    expect(screen.getByText('No milestones yet')).toBeTruthy()
    expect(await screen.findByText('Nadia Islam')).toBeTruthy()
  })

  test.each([[404, 'Project not found'], [403, 'Access denied']])('answer %i', async (status, title) => {
    await open('/7', PLAN, { 'GET /projects/7': reply.failure(status, 'No.') })
    expect(await screen.findByRole('heading', { name: title })).toBeTruthy()
  })

  test('putting on hold needs a reason', async () => {
    const app = await open('/7', PLAN, { 'POST /projects/7/status': reply.success({ ...PLAN, status: 'on_hold', next_statuses: [] }) })
    await click('Put on hold')
    await userEvent.click(dialog().getByRole('button', { name: 'Put on hold' }))
    expect(sent(app, 'POST /projects/7/status')).toEqual([])
    await userEvent.type(dialog().getByLabelText(/^Reason/), 'Floods')
    await userEvent.click(dialog().getByRole('button', { name: 'Put on hold' }))
    await waitFor(() => expect(sent(app, 'POST /projects/7/status')[0]?.data).toEqual({ status: 'on_hold', reason: 'Floods' }))
    expect(await screen.findByText('On hold')).toBeTruthy()
  })

  test('a completed project offers no changes', async () => {
    await open('/7/objectives', { ...PLAN, status: 'completed', can: { ...PLAN.can, update: false, change_status: false } })
    expect(await screen.findByText(/This project is completed: everything can be read/)).toBeTruthy()
    expect(screen.queryByRole('button', { name: /^(Add|Edit|Remove|Move)/ })).toBeNull()
  })

  test('without an active manager an admin can name one', async () => {
    const app = await open('/7/researchers', { ...PLAN, has_active_manager: false, can: { ...PLAN.can, update: false, change_status: false, manage_members: false, name_manager: true } }, { 'POST /projects/7/members': reply.success(null) })
    expect(await screen.findByText(/no active Project Manager/)).toBeTruthy()
    expect(screen.queryByRole('button', { name: /^Remove/ })).toBeNull()
    await click('Make Nadia Islam Project Manager')
    expect(dialog().getAllByRole('option').map((o) => o.textContent)).toEqual(['Project Manager'])
    await userEvent.click(dialog().getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(sent(app, 'POST /projects/7/members')[0]?.data).toMatchObject({ user_id: 2, member_role: 'manager' }))
  })

  test('objectives change their order, and an owner reports only the status', async () => {
    const app = await open('/7/objectives', PLAN, { 'PUT /projects/7/objectives/order': reply.success([]) })
    await click('Move Find sources up')
    await waitFor(() => expect(sent(app, 'PUT /projects/7/objectives/order')[0]?.data).toEqual({ ids: [2, 1] }))
  })

  test('the owner of an objective reports its status and nothing else', async () => {
    const own = { ...PLAN, objectives: [objective(1, 'Map lead', 'in_progress', { can: { report: true } }), objective(2, 'Find sources')], can: {} }
    const app = await open('/7/objectives', own, { 'PUT /projects/7/objectives/1/status': reply.success({}) })
    await userEvent.selectOptions(await screen.findByLabelText('Status of Map lead'), 'achieved')
    await waitFor(() => expect(sent(app, 'PUT /projects/7/objectives/1/status')[0]?.data).toEqual({ status: 'achieved' }))
    expect(screen.queryByLabelText('Status of Find sources')).toBeNull()
    expect(screen.queryByRole('button', { name: 'Edit Map lead' })).toBeNull()
  })

  test('a change of somebody else is not overwritten', async () => {
    const app = await open('/7/settings', PLAN, { 'PUT /projects/7': conflict('edit_conflict', 'Somebody else changed this project.') })
    await click('Edit basic details')
    const title = await screen.findByLabelText(/^Title/)
    await userEvent.type(title, ' 2')
    await click('Save')
    expect(await screen.findByText('Somebody else changed this project.')).toBeTruthy()
    expect(sent(app, 'PUT /projects/7')[0].data).toMatchObject({ name: 'Buriganga 2', version: 1 })
    expect(screen.getByLabelText(/^Title/).value).toBe('Buriganga 2')
    app.on('GET /projects/7', reply.success({ ...PLAN, name: 'Buriganga river', version: 2 }))
    await click(/Load the newest version/)
    expect(await screen.findByRole('heading', { level: 1, name: 'Buriganga river' })).toBeTruthy()
  })

  test('new dates show the milestones that would move before saving', async () => {
    const moved = [{ id: 5, title: 'Field work', start_date: '2026-10-01', due_date: '2026-11-30', new_start_date: '2026-09-01', new_due_date: '2026-10-31' }]
    const app = await open('/7/timeline', PLAN, { 'PUT /projects/7': (config) => (JSON.parse(config.data).adjust_milestones ? reply.success({ ...PLAN, end_date: '2026-10-31', version: 2 }) : conflict('milestones_outside_dates', 'One milestone is outside.', { milestones: moved })) })
    await click('Edit project dates')
    fireEvent.change(await screen.findByLabelText(/^End date/), { target: { value: '2026-10-31' } })
    await click('Save')
    expect(await dialog().findByText('Field work')).toBeTruthy()
    await userEvent.click(dialog().getByRole('button', { name: 'Save and move them' }))
    await waitFor(() => expect(sent(app, 'PUT /projects/7').at(-1).data).toMatchObject({ end_date: '2026-10-31', adjust_milestones: true }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
  })

  test('the timeline marks what is overdue, as a list and as a chart', async () => {
    const milestone = { id: 5, title: 'Field work', description: null, category: 'sampling', start_date: '2026-03-01', due_date: '2026-05-31', owner: PEOPLE[1], status: 'in_progress', is_overdue: true, version: 1, can: { report: false } }
    await open('/7/timeline', { ...PLAN, can: {} }, { 'GET /projects/7/milestones': reply.success([milestone], { today: '2026-06-15' }) })
    expect(await screen.findByText('Overdue')).toBeTruthy()
    await click('Chart')
    expect(screen.getByRole('img', { name: /Timeline with 1 milestones/ })).toBeTruthy()
    expect(screen.getByRole('cell', { name: 'Field work' })).toBeTruthy()
  })

  test('a file that is not a polygon is refused before it is sent', async () => {
    const app = await open('/7/study-area', PLAN)
    await click('Edit study area')
    const input = await screen.findByLabelText('Upload GeoJSON')
    await userEvent.upload(input, new File(['{"type":"Point","coordinates":[90,23]}'], 'a.geojson'))
    expect(await screen.findByText('This is not a GeoJSON file with a polygon.')).toBeTruthy()
    const ring = [[90, 23], [90.1, 23], [90.1, 23.1], [90, 23]]
    await userEvent.upload(input, new File([JSON.stringify({ type: 'Polygon', coordinates: [ring] })], 'b.geojson'))
    expect(await screen.findByText(/^Area: /)).toBeTruthy()
    expect(sent(app, 'PUT /projects/7/study-area')).toEqual([])
  })

  test('the activity shows old and new values', async () => {
    await open('/7/activity', PLAN, { 'GET /projects/7/activity': page([{ id: 1, created_at: '2026-02-01T10:00:00Z', user: 'Nadia Islam', action: 'project_updated', description: 'Details changed', reason: null, old_values: { funding_source: 'UGC' }, new_values: { funding_source: 'WHO' } }]) })
    expect(await screen.findByText('UGC')).toBeTruthy()
    expect(screen.getByText(/→ WHO/)).toBeTruthy()
  })

  test('a draft is deleted only with its code', async () => {
    const app = await open('/7/settings', { ...PLAN, status: 'draft', next_statuses: [], can: { ...PLAN.can, delete: true, archive: true } }, { 'DELETE /projects/7': reply.success(null) })
    await click('Delete')
    const confirm = dialog().getByRole('button', { name: 'Delete' })
    await userEvent.type(dialog().getByLabelText(/^Type/), 'MI-2026-00')
    expect(confirm.disabled).toBe(true)
    await userEvent.type(dialog().getByLabelText(/^Type/), '7')
    await userEvent.click(confirm)
    await waitFor(() => expect(sent(app, 'DELETE /projects/7')[0]?.data).toEqual({ code: 'MI-2026-007' }))
    await waitFor(() => expect(at()).toBe('/dashboard/projects'))
  })
})

describe('projects saved in this browser', () => {
  const SITES = [{ id: 's1', name: 'Old site' }]
  const save = (projects) => localStorage.setItem('metalindex.db', JSON.stringify({ sample: true, projects, sites: SITES, samples: [{ id: 'x' }] }))
  const saved = () => JSON.parse(localStorage.getItem('metalindex.db'))
  const answer = (config) => {
    const { projects, preview } = JSON.parse(config.data)
    return reply.success(projects.map((p, index) => (p?.name ? { index, id: p.id, result: preview ? 'ready' : 'imported', errors: [], project: preview ? null : { id: 20 + index, name: p.name, project_code: `MI-2026-02${index}` } } : { index, id: p?.id ?? null, result: 'invalid', errors: ['It has no title.'], project: null })))
  }

  test('are previewed, chosen, imported and only then removed on request', async () => {
    save([{ id: 'prj-1', name: 'Example river' }, { id: 'mine', name: 'My river', location: 'Savar' }, { id: 'broken' }])
    const app = await open('', null, { 'POST /projects/import': answer })
    expect(await screen.findByText(/2 projects are saved only in this browser/)).toBeTruthy()
    await click('Review and import')
    expect(await dialog().findByText('It has no title.')).toBeTruthy()
    expect(dialog().getByLabelText('Import My river').checked).toBe(true)
    expect(dialog().getByLabelText('Import Example river').checked).toBe(false)
    expect(dialog().getByLabelText('Import Record 3').disabled).toBe(true)
    await click('Import 1 project', dialog())
    expect(await dialog().findByText(/1 project was imported as a draft/)).toBeTruthy()
    expect(sent(app, 'POST /projects/import').at(-1).data).toEqual({ projects: [{ id: 'mine', name: 'My river', location: 'Savar' }], preview: false })
    expect(saved().projects).toHaveLength(3)
    await click('Remove 1 imported from this browser', dialog())
    expect(saved().projects.map((p) => p.id)).toEqual(['prj-1', 'broken'])
    expect(saved().sites).toEqual(SITES)
    expect(saved().samples).toHaveLength(1)
    expect(JSON.parse(localStorage.getItem('metalindex.imported-projects')).mine).toMatchObject({ project_code: 'MI-2026-020', organization_id: 1 })
  })

  test('stay when the import fails', async () => {
    save([{ id: 'mine', name: 'My river' }])
    await open('', null, { 'POST /projects/import': (config) => (JSON.parse(config.data).preview ? answer(config) : reply.failure(500, 'The server had a problem.')) })
    await click('Review and import')
    await click('Import 1 project', dialog())
    expect(await dialog().findByText('The server had a problem.')).toBeTruthy()
    expect(dialog().queryByRole('button', { name: /^Remove/ })).toBeNull()
    expect(saved().projects).toHaveLength(1)
  })

  test.each([['damaged data', '{oops'], ['only examples', JSON.stringify({ sample: true, projects: [{ id: 'prj-1', name: 'Example' }] })]])('nothing is offered for %s', async (_name, value) => {
    localStorage.setItem('metalindex.db', value)
    await open('', makeProject(7, 'Buriganga'))
    await screen.findByRole('link', { name: 'Buriganga' })
    expect(screen.queryByText(/saved only in this browser/)).toBeNull()
  })
})
