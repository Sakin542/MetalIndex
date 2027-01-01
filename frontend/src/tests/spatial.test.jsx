import { beforeEach, describe, expect, test, vi } from 'vitest'
import { act, fireEvent, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { inOrganization, makeOrganization, makeProject, makeUser, page, renderApp, reply } from './app.jsx'
import { contentSecurityPolicy } from '../../csp.js'
import { cellAt, classIn, daysOf, drawingOf, projection, quantiles, ramp, roundSteps } from '../lib/spatial.js'
import { variogramAt } from '../components/spatial/charts.jsx'
import { changedSites } from '../pages/spatial/SpatialDetails.jsx'
import { pictureLines } from '../components/spatial/ExportDialog.jsx'

// Every place and number in this file is made up for the tests.
const socket = vi.hoisted(() => ({ made: [] }))
vi.mock('pusher-js', () => ({ default: class {} }))
vi.mock('laravel-echo', () => ({
  default: class {
    constructor(options) {
      this.options = options
      this.channels = {}
      this.left = []
      this.joins = new Set() // the channels are joined again with each connection
      this.state = null
      this.connector = { pusher: { connection: { state: 'connecting', bind: (_, fn) => { this.state = (change) => { fn(change); if (change.current === 'connected') this.joins.forEach((joined) => joined()) } }, unbind: () => { this.state = null } } } }
      socket.made.push(this)
    }
    private(name) { return { subscription: { subscribed: false, bind: (_, fn) => this.joins.add(fn), unbind: (_, fn) => this.joins.delete(fn) }, listen: (event, fn) => { this.channels[name] = [event, fn] }, stopListening: () => {} } }
    leave(name) { this.left.push(name); delete this.channels[name] }
    disconnect() {}
  },
}))

const ORG = makeOrganization(1, 'Test University', 'owner')
const MANAGER = makeUser('project_manager', ['projects.view', 'gis.view', 'gis.analyze'])
const VIEWER = makeUser('viewer', ['projects.view', 'gis.view'])
const ALL = { update: true, run: true, cancel: false, share: true, archive: true, snapshot: true, export: true }
const NOTHING = Object.fromEntries(Object.keys(ALL).map((k) => [k, false]))
const analysis = (extra = {}) => ({
  id: 5, name: 'Arsenic in wells', kind: 'distribution', project: { id: 1, name: 'River study', project_code: 'TST-1' }, environment: 'groundwater', subject: 'As', subject_name: 'Arsenic', mode: 'live', state: 'live', status: 'ready', progress: 0, message: null, reasons: null,
  result_version: 1, sites_count: 3, results_count: 4, calculated_at: '2026-06-01T10:00:00Z', is_preliminary: false, is_shared: false, archived_at: null, created_by: 'Rahim Uddin', created_at: '2026-06-01T09:00:00Z', version: 1, can: ALL, filters: {}, settings: { classes: 'quantile' }, seed: 1, source: null, ...extra,
})
const site = (id, value, extra = {}) => ({ id, site_ids: [id], name: `Well ${id}`, code: `W-${id}`, lng: 90.4 + id / 100, lat: 23.7, value, below: false, n: 1, date: '2026-01-15', series: [['2026-01-15', value, false]], results: [[id * 10, value, false]], ...extra })
const result = (number = 1, last = 30, extra = {}) => ({
  number, reason: number === 1 ? 'Created' : 'Results changed', created_at: '2026-06-01T10:00:00Z', created_by: null, sites_count: 3, results_count: 4, duration_ms: 800, is_kept: false, is_preliminary: false, filters: { accepted: ['fraction'] }, settings: { classes: 'quantile' }, seed: 1, software: {},
  data: { subject: { type: 'metal', symbol: 'As', name: 'Arsenic' }, environment: 'Groundwater', unit: 'mg/L', limit: null, counts: { results: 4, samples: 4, sites: 3 }, found: { dates: ['2026-01-15', '2026-02-20'], depths: null, methods: [] }, mixes: [{ code: 'fraction', message: 'Dissolved or total is not recorded.' }], notes: ['1 result is below the detection limit.'], outliers: [], layers: {}, projection: { name: 'Test projection', centre: [90.42, 23.7] }, area: null },
  inputs: [site(1, 10), site(2, 5, { below: true }), site(3, last, { series: [['2026-01-15', 20, false], ['2026-02-20', last, false]] })],
  result: {
    summary: { count: 3, min: 5, max: last, mean: 15, median: 10, sd: 13.2, cv: 0.88, above_limit: null, share_above: null }, breaks: [8, 15], classes: [1, 0, 2], histogram: { edges: [0, 15, 30], counts: [2, 1], bins: [0, 0, 1] }, box: { q1: 7.5, median: 10, q3: 20, low: 5, high: last, outliers: [] },
    moran: { refused: 'All sites are too far apart.' },
  }, ...extra,
})
const row = (id, name, extra) => ({ ...analysis(extra), id, name })
const ROUTES = {
  'GET /broadcasting/config': reply.success({ live: null }), 'GET /projects': page([makeProject(1, 'River study')]), 'GET /projects/1': reply.success(makeProject(1, 'River study')),
  'GET /spatial-analyses': reply.success([row(5, 'Arsenic in wells'), row(6, 'June result', { mode: 'snapshot', state: 'snapshot' })], { current_page: 1, last_page: 1, per_page: 15, total: 2, from: 1, to: 2, can_create: true }),
  'GET /spatial-analyses/5': reply.success(analysis()), 'GET /spatial-analyses/5/result': (config) => reply.success(result(Number(config.params?.version ?? 1), Number(config.params?.version) === 2 ? 90 : 30)), 'GET /spatial-analyses/5/versions': page([{ ...result(), result: undefined }]),
}
const open = async (path = '/dashboard/spatial/5', user = MANAGER, routes = {}) => {
  const app = await renderApp(path, user, inOrganization(ORG, { ...ROUTES, ...routes }))
  await screen.findByRole('heading', { level: 1 }, { timeout: 8000 })
  return app
}
const asked = (app, key) => app.calls.filter((c) => c.key === key)

beforeEach(() => {
  HTMLCanvasElement.prototype.getContext = () => new Proxy({}, { get: (all, key) => all[key] ?? (() => {}) })
  socket.made.length = 0
})

describe('drawing a result', () => {
  test('a value at the end of a class belongs to the lower class, as in the API', () => {
    expect([5, 8, 8.1, 15, 99].map((v) => classIn(v, [8, 15]))).toEqual([0, 0, 1, 1, 2])
    expect(quantiles([1, 2, 3, 4, 5], 5)).toHaveLength(4)
    expect(quantiles([3, 3, 3])).toEqual([]) // equal values make one class
    expect(roundSteps([0, 10, null], 5)).toEqual([2, 4, 6, 8])
    expect(new Set(ramp(6)).size).toBe(6)
  })
  test('the projection is in metres from its centre, and a cell without an estimate stays empty', () => {
    const { forward } = projection([90.42, 23.7])
    expect(forward(90.42, 23.7).map((v) => Math.round(v) + 0)).toEqual([0, 0])
    expect(forward(90.42, 23.71)[1]).toBeGreaterThan(1106) // one degree of latitude here: 110.75 km on WGS 84
    expect(forward(90.42, 23.71)[1]).toBeLessThan(1109)
    const grid = { x0: 0, y0: 0, cell: 10, nx: 2, ny: 2, shown: [1, null, 3, 4] }
    expect([cellAt(grid, 5, 5), cellAt(grid, 15, 5), cellAt(grid, 5, 15), cellAt(grid, -1, 5), cellAt(grid, 25, 5)]).toEqual([1, null, 3, null, null])
  })
  test('the time slider shows only the value of that day and keeps the scale', () => {
    const v = result()
    expect(daysOf(v.inputs)).toEqual(['2026-01-15', '2026-02-20'])
    const all = drawingOf('distribution', v, {}, { surface: 'values', sites: true, over: true, breaks: null, day: null })
    const day = drawingOf('distribution', v, {}, { surface: 'values', sites: true, over: true, breaks: null, day: '2026-02-20' })
    expect([all.marks.length, day.marks.length]).toEqual([3, 1])
    expect(day.ends).toEqual(all.ends)
    expect(all.legend.some((r) => r.hollow)).toBe(true) // below the limit is marked
  })
  test('the variogram reaches its sill at the range', () => {
    expect(variogramAt({ model: 'spherical', nugget: 1, sill: 5, range: 100 }, 100)).toBe(5)
    expect(variogramAt({ model: 'exponential', nugget: 1, sill: 5, range: 100 }, 0)).toBe(1)
  })
  test('changed sites are those with another value or place', () => {
    const old = { inputs: [site(1, 1), site(2, 2), site(3, 3)] }
    expect(changedSites(old, { inputs: [site(1, 1), site(2, 2.5), site(4, 4)] })).toEqual({ changed: [2, 4], gone: 1 })
  })
  test('an exported picture says what a zone is and what is preliminary', () => {
    const lines = pictureLines(analysis({ kind: 'zones' }), result(1, 30, { settings: { method: 'idw', idw: { power: 2 } }, result: { method: 'idw', notes: [], validation: {}, zones: [] } }), {}).join(' ')
    expect(lines).toMatch(/not an official declaration/)
    expect(lines).toMatch(/Dissolved or total is not recorded/)
    expect(lines).toMatch(/3 sites, 4 results/)
  })
})

test('the browser may connect only to the WebSocket server of the settings', () => {
  const connect = (env) => contentSecurityPolicy(env).match(/connect-src[^;]*/)[0]
  expect(connect({ VITE_LIVE_URL: 'wss://live.example.org' })).toContain('wss://live.example.org')
  for (const wrong of [undefined, '', '*', 'https://x.org', "wss://x.org; script-src *"]) expect(connect({ VITE_LIVE_URL: wrong })).not.toMatch(/wss|script|\*/)
})

describe('the metals of the form', () => {
  const metal = (id, symbol, name, extra) => ({ id, symbol, name, name_bn: null, state: 'active', is_standard: true, favourite: false, verified: true, cas_number: null, ...extra })
  const LIST = [metal(4, 'As', 'Arsenic', { favourite: true }), metal(1, 'Pb', 'Lead'), metal(8, 'Zn', 'Zinc', { state: 'archived' }), metal(9, 'Cu', 'Copper', { state: 'archived' }), metal(40, 'MeX', 'Own metal', { is_standard: false, verified: false })]
  const count = (id, approved, pending = 0) => ({ id, symbol: 'X', name: `Metal ${id}`, approved, pending })
  const choices = (metals) => reply.success({ environments: [{ value: 'groundwater', label: 'Groundwater', surface: true }], metals, indices: [{ id: 3, metal: 'Pb', code: 'CF', name: 'Contamination factor of Pb' }], methods: [], dates: null, plans: [], layers: [], limits: [], seasons: [], has_area: false, may_preview: true, kinds: [], limits_of_use: { points: 100, cells: 100, least_sites: {} } })
  const form = (routes) => open('/dashboard/spatial/new?project_id=1', MANAGER, { 'GET /organization-metals/options': reply.success({ metals: LIST, groups: [] }), 'GET /projects/1/spatial-options': choices([count(4, 12, 2), count(8, 3)]), ...routes })
  const shown = () => [...screen.getByLabelText(/Metal or index/).querySelectorAll('optgroup')].map((g) => [g.label, [...g.children].map((o) => `${o.disabled ? '- ' : ''}${o.textContent}`)])

  test('are those of the shared list, with the results of this project', async () => {
    const app = await form()
    await waitFor(() => expect(shown()).toEqual([
      ['Favourites', ['Arsenic (As), 12 approved, 2 not approved']],
      ['Standard metals', ['- Lead (Pb), no results', 'Zinc (Zn), archived, 3 approved']],
      ['Your organization', ['- Own metal (MeX), custom, not verified, no results']],
      ['Pollution indices', ['Contamination factor of Pb']],
    ]), { timeout: 5000 })
    await userEvent.selectOptions(screen.getByLabelText(/Metal or index/), 'm4')
    await waitFor(() => expect(asked(app, 'GET /projects/1/spatial-options').at(-1).params.metal_id).toBe(4))
    expect(screen.getByLabelText(/Metal or index/).value).toBe('m4')
  })
  test('follow the environment, which can be changed and cleared again', async () => {
    const both = choices([count(4, 12, 2)])
    both.body.data.environments.push({ value: 'soil', label: 'Soil', surface: true })
    const app = await form({ 'GET /projects/1/spatial-options': both })
    const last = () => asked(app, 'GET /projects/1/spatial-options').at(-1).params
    await screen.findByRole('option', { name: /^Arsenic/ }, { timeout: 5000 })
    await userEvent.selectOptions(screen.getByLabelText(/Metal or index/), 'm4')
    for (const environment of ['groundwater', 'soil']) {
      await userEvent.selectOptions(screen.getByLabelText(/^Environment/), environment)
      await waitFor(() => expect(last()).toEqual({ environment, metal_id: 4 }))
    }
    await userEvent.selectOptions(screen.getByLabelText(/^Environment/), '')
    expect(screen.getByLabelText(/^Environment/).value).toBe('')
    await waitFor(() => expect(last()).toEqual({ metal_id: 4 }))
  })
  test('can still be chosen when the shared list does not load', async () => {
    await form({ 'GET /organization-metals/options': reply.failure(503, 'The service is unavailable.') })
    await waitFor(() => expect(shown()[0]).toEqual(['Metals', ['Metal 4 (X), 12 approved, 2 not approved', 'Metal 8 (X), 3 approved']]), { timeout: 5000 })
  })
})

describe('pages', () => {
  test('the list links to the analyses and offers what the person may do', async () => {
    const app = await open('/dashboard/spatial')
    expect((await screen.findByRole('link', { name: 'Arsenic in wells' })).getAttribute('href')).toBe('/dashboard/spatial/5')
    expect(screen.getByRole('link', { name: 'New analysis' })).toBeTruthy()
    fireEvent.change(screen.getByLabelText('Live or snapshot'), { target: { value: 'snapshot' } })
    await waitFor(() => expect(asked(app, 'GET /spatial-analyses').at(-1).params.mode).toBe('snapshot'))
  })
  test('a viewer sees no button to make or change an analysis', async () => {
    await open('/dashboard/spatial', VIEWER, { 'GET /spatial-analyses': reply.success([], { current_page: 1, last_page: 1, total: 0, can_create: false }) })
    expect(await screen.findByText('No spatial analyses yet')).toBeTruthy()
    expect(screen.queryByRole('link', { name: 'New analysis' })).toBeNull()
  })
  test('without gis.analyze the form is closed', async () => {
    await renderApp('/dashboard/spatial/new', VIEWER, inOrganization(ORG, ROUTES))
    expect(await screen.findByRole('heading', { name: 'Access denied' }, { timeout: 8000 })).toBeTruthy()
  })
  test('a result shows its facts, warnings, legend and table; a bar of the histogram picks its sites', async () => {
    await open()
    const map = (await screen.findByRole('region', { name: 'State' }, { timeout: 5000 }))
    expect(within(map).getByText('Live')).toBeTruthy()
    expect(await screen.findByText('Dissolved or total is not recorded.')).toBeTruthy()
    expect(screen.getByRole('list', { name: 'Legend' })).toBeTruthy()
    expect(screen.getByText(/All sites are too far apart/)).toBeTruthy()
    const bar = screen.getByRole('button', { name: /^0 to 15 mg\/L: 2 sites/ })
    await userEvent.click(bar)
    expect(bar.getAttribute('aria-pressed')).toBe('true')
  })
  test('a viewer reads a shared analysis without any way to change it', async () => {
    await open('/dashboard/spatial/5', VIEWER, { 'GET /spatial-analyses/5': reply.success(analysis({ can: NOTHING, is_shared: true })) })
    await screen.findByRole('list', { name: 'Legend' })
    for (const name of ['Share', 'Snapshot', 'Archive', 'Export', 'Calculate again', 'Stop sharing']) expect(screen.queryByRole('button', { name })).toBeNull()
  })
  test('an analysis of another project does not exist', async () => {
    await renderApp('/dashboard/spatial/5', VIEWER, inOrganization(ORG, { ...ROUTES, 'GET /spatial-analyses/5': reply.failure(404, 'Not found here.') }))
    expect(await screen.findByText('Not found here.', {}, { timeout: 8000 })).toBeTruthy()
  })
  test('a failed calculation says why and keeps the last good result', async () => {
    await open('/dashboard/spatial/5', MANAGER, { 'GET /spatial-analyses/5': reply.success(analysis({ state: 'failed', message: 'All values are equal.' })) })
    expect(await screen.findByText('All values are equal.')).toBeTruthy()
    expect(await screen.findByRole('list', { name: 'Legend' })).toBeTruthy()
  })
  test('a snapshot gets a name', async () => {
    const app = await open('/dashboard/spatial/5', MANAGER, { 'POST /spatial-analyses/5/snapshot': reply.success({ id: 6 }), 'GET /spatial-analyses/6': reply.success(analysis({ id: 6, state: 'snapshot', mode: 'snapshot' })), 'GET /spatial-analyses/6/result': reply.success(result()), 'GET /spatial-analyses/6/versions': page([]) })
    await screen.findByRole('list', { name: 'Legend' })
    await userEvent.click(screen.getByRole('button', { name: 'Snapshot' }))
    await userEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(asked(app, 'POST /spatial-analyses/5/snapshot')[0].data).toEqual({ name: 'Arsenic in wells, version 1' }))
    await waitFor(() => expect(window.location.pathname).toBe('/dashboard/spatial/6'))
  })
})

describe('live updates', () => {
  const LIVE = { 'GET /broadcasting/config': reply.success({ live: { key: 'k', host: 'localhost', port: 8090, scheme: 'http' } }) }
  const connected = async (routes = {}) => {
    const app = await open('/dashboard/spatial/5', MANAGER, { ...LIVE, ...routes })
    await screen.findByRole('list', { name: 'Legend' })
    await waitFor(() => expect(socket.made.at(-1)?.state).toBeTruthy())
    const echo = socket.made.at(-1)
    act(() => echo.state({ current: 'connected' }))
    return { app, echo }
  }
  const newer = (app) => app.on('GET /spatial-analyses/5', reply.success(analysis({ result_version: 2 })))

  test('a message on the own channel of the project loads the new version and says what changed', async () => {
    const { app, echo } = await connected()
    expect(await screen.findByText('Updates by itself')).toBeTruthy()
    expect(Object.keys(echo.channels)).toEqual(['project.1.1.1']) // organization, project, person
    newer(app)
    act(() => echo.channels['project.1.1.1'][1]({ id: 5, version: 2, status: 'ready', outdated: false }))
    expect(await screen.findByText(/Updated to version 2: Results changed\. 1 site changed\./)).toBeTruthy()
  })
  test('messages about other analyses load nothing', async () => {
    const { app, echo } = await connected()
    await waitFor(() => expect(asked(app, 'GET /spatial-analyses/5')).toHaveLength(2)) // the page, and once more when the channel was joined
    const before = asked(app, 'GET /spatial-analyses/5').length
    act(() => echo.channels['project.1.1.1'][1]({ id: 99, version: 2, status: 'ready', outdated: false }))
    await new Promise((r) => { setTimeout(r, 50) })
    expect(asked(app, 'GET /spatial-analyses/5')).toHaveLength(before)
  })
  test('after a lost connection the newest result is loaded', async () => {
    const { app, echo } = await connected()
    act(() => echo.state({ current: 'unavailable' }))
    expect(await screen.findByText('Checked every 30 seconds')).toBeTruthy()
    newer(app)
    act(() => echo.state({ current: 'connected' }))
    expect(await screen.findByText(/Updated to version 2/)).toBeTruthy()
  })
  test('a paused page keeps its version and says that there is a newer one', async () => {
    const { app, echo } = await connected()
    await userEvent.click(screen.getByRole('button', { name: 'Pause updates' }))
    newer(app)
    act(() => echo.channels['project.1.1.1'][1]({ id: 5, version: 2, status: 'ready', outdated: false }))
    expect(await screen.findByText(/Paused\. Version 1 is shown, version 2 is the newest/)).toBeTruthy()
    expect(screen.queryByText(/Updated to version 2/)).toBeNull()
    await userEvent.click(screen.getByRole('button', { name: 'Show the newest' }))
    await waitFor(() => expect(screen.queryByText(/Paused\./)).toBeNull())
  })
})

describe('the map on the dashboard', () => {
  const onDashboard = (user, routes) => open('/dashboard', user, routes)
  const panel = () => screen.findByRole('heading', { name: 'Spatial analysis' }, { timeout: 5000 }).then((h) => h.closest('section'))

  test('every role that may see maps gets the newest live result, and can choose another one', async () => {
    const app = await onDashboard(VIEWER, { 'GET /spatial-analyses': reply.success([row(9, 'Not calculated yet', { result_version: null, state: 'updating' }), row(6, 'June result', { mode: 'snapshot', state: 'snapshot' }), row(5, 'Arsenic in wells')]), 'GET /spatial-analyses/6/result': reply.success(result()) })
    const box = within(await panel())
    expect(await box.findByRole('list', { name: 'Legend' })).toBeTruthy()
    expect(box.getByRole('link', { name: /Open/ }).getAttribute('href')).toBe('/dashboard/spatial/5')
    await userEvent.selectOptions(box.getByLabelText('Analysis shown'), 'June result')
    await waitFor(() => expect(box.getByRole('link', { name: /Open/ }).getAttribute('href')).toBe('/dashboard/spatial/6'))
    await waitFor(() => expect(asked(app, 'GET /spatial-analyses/6/result').length).toBeGreaterThan(0))
  })
  test('a message brings the new version without a reload of the page', async () => {
    const app = await onDashboard(MANAGER, { 'GET /broadcasting/config': reply.success({ live: { key: 'k', host: 'localhost', port: 8090, scheme: 'http' } }) })
    await within(await panel()).findByRole('list', { name: 'Legend' })
    await waitFor(() => expect(socket.made.at(-1)?.channels['project.1.1.1']).toBeTruthy())
    app.on('GET /spatial-analyses', reply.success([row(5, 'Arsenic in wells', { result_version: 2 })]))
    act(() => socket.made.at(-1).channels['project.1.1.1'][1]({ id: 5, version: 2, status: 'ready', outdated: false }))
    await waitFor(() => expect(asked(app, 'GET /spatial-analyses/5/result').at(-1).params.version).toBe(2))
  })
  test('without an analysis it says so', async () => {
    await onDashboard(VIEWER, { 'GET /spatial-analyses': reply.success([]) })
    expect(await within(await panel()).findByText('No spatial analyses yet')).toBeTruthy()
  })
  test('without gis.view there is no map', async () => {
    const app = await onDashboard(makeUser('viewer', ['projects.view']), {})
    await waitFor(() => expect(asked(app, 'GET /research/overview').length).toBeGreaterThan(0))
    expect(asked(app, 'GET /spatial-analyses')).toHaveLength(0)
  })
})
