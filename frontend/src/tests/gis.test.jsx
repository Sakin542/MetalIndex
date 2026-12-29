import { beforeEach, describe, expect, test, vi } from 'vitest'
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { inOrganization, makeOrganization, makeProject, makeUser, page, renderApp, reply } from './app.jsx'
import { boundsOf, boxOf, creditsOf, readLayers, readOutline, readPlace, startBox, wideBoxOf, writeLayers, writeOutline, writePlace } from '../lib/gis.js'
import { configured } from '../lib/mapBases.js'
import { legendRows, scaleBar, wrap } from '../lib/mapPicture.js'
import { contentSecurityPolicy } from '../../csp.js'

// Every place in this file is made up for the tests.
const ORG = makeOrganization(1, 'Test University', 'owner')
const RESEARCHER = makeUser('researcher', ['projects.view', 'gis.view', 'sampling_sites.view', 'gis.layers.upload'])
const VIEWER = makeUser('viewer', ['projects.view', 'gis.view', 'sampling_sites.view'])
const site = (id, name, lat, lng, extra = {}) => ({ id, site_name: name, site_code: `TST-SW-00${id}`, site_type: 'river', site_status: 'active', latitude: lat, longitude: lng, project: { id: 1, name: 'River study' }, cover: null, ...extra })
const EAST = site(1, 'East <b>bank</b>', 23.71, 90.41)
const WEST = site(2, 'West bank', 23.7, 90.39, { site_type: 'tube_well', site_status: 'planned' })
const layer = (id, name, extra = {}) => ({
  id, code: null, name, kind: 'vector', category: 'water', geometry_type: 'line', source: 'Test source', source_url: null, license: 'CC0 1.0', license_url: null, attribution: `Credit of ${name}`, data_date: '2024', resolution: null, limitations: null,
  style: { color: '#1a68c0', classes: [] }, name_field: null, min_zoom: 0, max_zoom: 22, status: 'published', version: 1, version_id: 10 + id, version_number: 1, imported_at: '2026-06-01T00:00:00Z', features_count: 3, bounds: [90, 23, 91, 24], skipped: {}, upload: null,
  is_system: true, project: null, owner: null, can: { update: false, archive: false }, ...extra,
})
const RIVERS = layer(3, 'Rivers', { code: 'waterways' })
const PONDS = layer(4, 'Ponds', { code: 'water_bodies', min_zoom: 13 })
const markers = (sites, clusters = [], meta = {}) => reply.success({ sites, clusters }, { total: sites.length + clusters.reduce((sum, c) => sum + c.count, 0), shown: sites.length, truncated: false, ...meta })
const ROUTES = {
  'GET /projects': page([makeProject(1, 'River study')]),
  'GET /projects/1': reply.success(makeProject(1, 'River study')),
  'GET /projects/1/map/overlays': reply.success({ study_areas: [{ id: 1, name: 'Study area', project: { id: 1, name: 'River study' }, geometry: { type: 'Polygon', coordinates: [[[90.3, 23.6], [90.5, 23.6], [90.5, 23.8], [90.3, 23.6]]] } }], plans: [], points: [], points_total: 0, strata: [], exclusions: [] }),
  'GET /projects/1/map/extent': reply.success({ total: 2, bounds: [90.39, 23.7, 90.41, 23.71] }),
  'GET /projects/1/map/sites': markers([EAST, WEST]),
  'GET /projects/1/map/layers': reply.success([RIVERS, PONDS], { can_upload: true, limits: { upload_mb: 40, shapes: 20000 } }),
  'GET /map/layers/3/features': reply.success({ type: 'FeatureCollection', features: [] }, { shown: 0, truncated: false }),
  'GET /map/layers/4/features': reply.success({ type: 'FeatureCollection', features: [] }, { shown: 0, truncated: true }),
  'GET /sites': page([EAST, WEST]),
  'GET /map/areas': reply.success([{ code: '30', name: 'Dhaka', name_bn: null, parent_code: 'BD' }]),
  'GET /map/views': reply.success([], { can_share: false }),
}
const PATH = '/dashboard/project-map?project=1'
const open = async (routes = {}, path = PATH, user = RESEARCHER) => {
  const app = await renderApp(path, user, inOrganization(ORG, { ...ROUTES, ...routes }))
  await screen.findByRole('heading', { level: 1 }, { timeout: 8000 })
  return app
}
const mark = (name) => screen.findByRole('button', { name }, { timeout: 5000 })
const address = () => new URLSearchParams(window.location.search)
const asked = (app, key) => app.calls.filter((c) => c.key === key)

// jsdom draws nothing: every method of the canvas exists and does nothing.
beforeEach(() => { HTMLCanvasElement.prototype.getContext = () => new Proxy({}, { get: (all, key) => all[key] ?? (() => {}) }) })

describe('map state and geometry', () => {
  test('boxes are west,south,east,north and stay on the Earth', () => {
    expect(boxOf({ west: 90.123456, south: 23, east: 91, north: 24 })).toBe('90.12346,23,91,24')
    expect(boxOf({ west: -200, south: -89, east: 200, north: 89 })).toBe('-180,-85,180,85')
    const [w, s, e, n] = wideBoxOf({ west: 90.1, south: 23.1, east: 90.2, north: 23.2 }, 10).split(',').map(Number)
    expect(w <= 90.1 && s <= 23.1 && e >= 90.2 && n >= 23.2).toBe(true)
    expect(e - w).toBeLessThan(1.1) // at most a tile more on each side
  })
  test('position, layers and outline survive the address; nonsense is ignored', () => {
    expect(readPlace(writePlace({ lat: 23.71, lng: 90.4 }, 11))).toEqual({ lat: 23.71, lng: 90.4, zoom: 11 })
    for (const wrong of ['', 'a,b,c', '91,0,3', '23,190,3', '23,90', null]) expect(readPlace(wrong)).toBeNull()
    expect(readLayers(writeLayers([{ id: 7, opacity: 0.6 }, { id: 3, opacity: 1 }]), [])).toEqual([{ id: 7, opacity: 0.6 }, { id: 3, opacity: 1 }])
    expect(readLayers('-', [RIVERS])).toEqual([])
    expect(readLayers('', [RIVERS, PONDS])).toEqual([{ id: 3, opacity: 1 }])
    expect(writeOutline([{ lat: 23.7, lng: 90.4 }])).toBe('90.400000,23.700000') // longitude first, like the API
    expect(readOutline('90.4,23.7;91,24')).toEqual([{ lat: 23.7, lng: 90.4 }, { lat: 24, lng: 91 }])
  })
  test('bounds go around every part of every shape', () => {
    expect(boundsOf([{ type: 'Point', coordinates: [90, 23] }, null, { type: 'MultiPolygon', coordinates: [[[[88, 21], [89, 25], [88, 21]]]] }])).toEqual([88, 21, 90, 25])
    expect(boundsOf([])).toBeNull()
  })
  test('a map provider needs a public https address and a credit', () => {
    const url = 'https://tiles.example.org/{z}/{x}/{y}.png'
    expect(configured(url, 'Example')).toMatchObject({ url, credit: 'Example' })
    for (const bad of ['http://tiles.example.org/{z}/{x}/{y}', 'https://localhost/{z}/{x}/{y}', 'https://10.0.0.1/{z}/{x}/{y}', 'https://maps.internal/{z}/{x}/{y}', 'https://tiles.example.org/{z}', 'x']) expect(configured(bad, 'Example')).toBeNull()
    expect(configured(url, '')).toBeNull()
  })
  test('the policy of the built page names only the map servers that are used', () => {
    const policy = contentSecurityPolicy({ VITE_API_URL: 'https://api.example.org/api/v1', VITE_MAP_SATELLITE_URL: 'https://{s}.sat.example.org/{z}/{x}/{y}?key=1' })
    expect(policy).toContain("script-src 'self' 'wasm-unsafe-eval';")
    expect(policy).toMatch(/connect-src 'self' https:\/\/api\.example\.org https:\/\/gibs/)
    expect(policy).toMatch(/img-src [^;]*https:\/\/\*\.sat\.example\.org/)
    expect(contentSecurityPolicy({ VITE_API_URL: '/api/v1' })).toMatch(/connect-src 'self' https:\/\/gibs/)
  })
})

describe('exported picture', () => {
  test('the scale bar has a round length that fits', () => {
    expect(scaleBar(10)).toEqual([1000, 100])
    expect(scaleBar(1.2, 140)).toEqual([100, 100 / 1.2])
  })
  test('the legend names marks, layers and overlays that are shown; credits are not repeated', () => {
    const rows = legendRows({ marks: { sites: [EAST, { ...EAST, id: 9 }, WEST], clusters: [] }, overlays: { study_areas: [{}] }, layers: [{ layer: RIVERS }] })
    expect(rows.map((r) => r.label)).toEqual(['River, active', 'Tube well, planned', 'Study area', 'Rivers'])
    expect(creditsOf({ credit: '&copy; <a href="#">OSM</a>' }, [RIVERS, RIVERS])).toEqual(['© OSM', 'Credit of Rivers'])
    expect(wrap((t) => t.length, 'aa bb cc', 5)).toEqual(['aa bb', 'cc'])
  })
})

describe('project map', () => {
  test('starts at the study area, asks only for the shown part, and shows the credits of its layers', async () => {
    const app = await open()
    await mark('East <b>bank</b>, River, Active')
    const { params } = asked(app, 'GET /projects/1/map/sites').at(-1)
    // A map in jsdom has no size, so its box is its centre: that of the study area.
    const [w, s] = params.bbox.split(',').map(Number)
    expect([w, s]).toEqual([expect.closeTo(90.4, 1), expect.closeTo(23.7, 1)])
    expect(params.zoom).toBeGreaterThanOrEqual(0)
    expect(readPlace(address().get('at')).lat).toBeCloseTo(23.7, 1)
    await waitFor(() => expect(document.querySelector('.leaflet-control-attribution').textContent).toMatch(/(?=.*OpenStreetMap)(?=.*Credit of Rivers)/))
    expect(asked(app, 'GET /map/layers/3/features')[0].params.v).toBe(13)
    expect(document.body.textContent).not.toMatch(/safe|unsafe/i)
  })

  test('a mark opens name, code, type, status and link as text, and is highlighted in the list; a row does the same', async () => {
    await open()
    fireEvent.click(await mark('East <b>bank</b>, River, Active'))
    const popup = document.querySelector('.leaflet-popup-content')
    expect(popup.textContent).toContain('East <b>bank</b>')
    expect(popup.textContent).toMatch(/TST-SW-001.*River, active.*23\.71000, 90\.41000/)
    expect(popup.querySelector('a').getAttribute('href')).toBe('/dashboard/sampling-sites/1')
    const list = screen.getByRole('tabpanel')
    const east = await within(list).findByRole('button', { name: /East/ })
    const west = within(list).getByRole('button', { name: /West/ })
    expect(east.getAttribute('aria-current')).toBe('true')
    await userEvent.click(west)
    expect(west.getAttribute('aria-current')).toBe('true')
    expect(east.getAttribute('aria-current')).toBe('false')
    await waitFor(() => expect(document.querySelector('.leaflet-popup-content').textContent).toContain('West bank'))
  })

  test('a group shows its number; sites at one place are spread out', async () => {
    await open({ 'GET /projects/1/map/sites': markers([], [{ count: 2, latitude: 23.7, longitude: 90.4, bounds: [90.4, 23.7, 90.4, 23.7], sites: [EAST, WEST] }, { count: 4120, latitude: 23.65, longitude: 90.45, bounds: [90.4, 23.6, 90.5, 23.7], sites: null }]) })
    expect((await mark('4120 sites. Zoom in')).textContent).toContain('4120')
    expect(screen.getByText('4,122 sites in view')).toBeTruthy()
    fireEvent.click(await mark('2 sites. Spread them out'))
    expect(await mark('West bank, Tube well, Planned')).toBeTruthy()
    expect(await mark('East <b>bank</b>, River, Active')).toBeTruthy()
  })

  test('filters go to the map, the list and the address together', async () => {
    const app = await open()
    await userEvent.click(await screen.findByRole('tab', { name: 'Filters' }))
    await userEvent.selectOptions(screen.getByLabelText('Type'), 'river')
    await waitFor(() => expect(asked(app, 'GET /projects/1/map/sites').at(-1).params.site_type).toBe('river'))
    expect(address().get('site_type')).toBe('river')
    await userEvent.click(screen.getByRole('tab', { name: 'Filters (1)' }))
    await userEvent.click(screen.getByRole('tab', { name: 'Sites' }))
    await waitFor(() => expect(asked(app, 'GET /sites').at(-1).params).toMatchObject({ site_type: 'river', project_id: 1 }))
  })

  test('an area can be drawn without a mouse', async () => {
    const app = await open()
    await userEvent.click(await screen.findByRole('tab', { name: 'Filters' }))
    await userEvent.click(screen.getByRole('button', { name: 'Draw an area' }))
    const use = screen.getByRole('button', { name: 'Use this area' })
    expect(use.disabled).toBe(true)
    for (let i = 0; i < 3; i += 1) await userEvent.click(screen.getByRole('button', { name: 'Add centre of map' }))
    await userEvent.click(use)
    await waitFor(() => expect(asked(app, 'GET /projects/1/map/sites').at(-1).params.drawn.split(';')).toHaveLength(3))
  })

  test('layers can be shown, moved, and say when the zoom hides them or shapes are missing', async () => {
    const app = await open({}, `${PATH}&at=23.7,90.4,11`)
    await userEvent.click(await screen.findByRole('tab', { name: 'Layers' }))
    await userEvent.click(await screen.findByRole('checkbox', { name: 'Ponds' }))
    expect(await screen.findByText('Zoom in to see this layer.')).toBeTruthy()
    expect(asked(app, 'GET /map/layers/4/features')).toHaveLength(0)
    expect(address().get('l')).toBe('4:100,3:100')
    await userEvent.click(screen.getByRole('button', { name: 'Move Ponds down' }))
    await waitFor(() => expect(address().get('l')).toBe('3:100,4:100'))
    await userEvent.click(screen.getByRole('button', { name: 'About Rivers' }))
    const facts = screen.getByRole('dialog', { name: 'Rivers' })
    for (const text of ['Test source', 'CC0 1.0', '2024']) expect(within(facts).getByText(text)).toBeTruthy()
  })

  test('cut off layers say so', async () => {
    await open({}, `${PATH}&at=23.7,90.4,14&l=4:50`)
    await userEvent.click(await screen.findByRole('tab', { name: 'Layers' }))
    expect(await screen.findByText(/Too many shapes for this view/)).toBeTruthy()
    expect(screen.getByLabelText('Opacity of Ponds').value).toBe('50')
  })

  test('own records are searched while typing; the outside service only on request, and gets only the text', async () => {
    const nothing = { coordinates: null, sites: [], projects: [], areas: [], places: [] }
    const app = await open({
      'GET /map/search': reply.success({ ...nothing, sites: [{ id: 1, name: 'East bank', detail: 'TST-SW-001', latitude: 23.71, longitude: 90.41 }] }, { outside_search: true }),
      'GET /map/places': reply.success([{ name: 'Test bazar', detail: 'Test district', latitude: 23.5, longitude: 90.2, bounds: null }], { attribution: 'Search by Test' }),
    })
    await userEvent.type(await screen.findByRole('searchbox', { name: 'Search the map' }), 'bank')
    expect(await screen.findByRole('button', { name: /East bank/ })).toBeTruthy()
    expect(asked(app, 'GET /map/places')).toHaveLength(0)
    expect(screen.getByText(/Only this search text is sent/)).toBeTruthy()
    await userEvent.click(screen.getByRole('button', { name: 'Search OpenStreetMap' }))
    expect(await screen.findByRole('button', { name: /Test bazar/ })).toBeTruthy()
    expect(asked(app, 'GET /map/places').map((c) => c.params)).toEqual([{ q: 'bank' }])
    expect(screen.getByText('Search by Test')).toBeTruthy()
  })

  test('coordinates that look exchanged come with a warning and the other order', async () => {
    await open({ 'GET /map/search': reply.success({ coordinates: { latitude: 90.4, longitude: 23.7, warning: 'Latitude and longitude look exchanged.', other: { latitude: 23.7, longitude: 90.4 } }, sites: [], projects: [], areas: [], places: [] }, { outside_search: true }) })
    await userEvent.type(await screen.findByRole('searchbox', { name: 'Search the map' }), '90.4, 23.7')
    expect(await screen.findByText('Latitude and longitude look exchanged.')).toBeTruthy()
    await userEvent.click(screen.getByRole('button', { name: /Exchange them/ }))
    await waitFor(() => expect(readPlace(address().get('at'))).toMatchObject({ lat: 23.7, lng: 90.4 }))
  })

  test('if the outside search fails, the own results stay', async () => {
    await open({
      'GET /map/search': reply.success({ coordinates: null, sites: [{ id: 1, name: 'East bank', detail: 'TST-SW-001', latitude: 23.71, longitude: 90.41 }], projects: [], areas: [], places: [] }, { outside_search: true }),
      'GET /map/places': reply.failure(503, 'The place search does not answer.'),
    })
    await userEvent.type(await screen.findByRole('searchbox', { name: 'Search the map' }), 'bank')
    await screen.findByRole('button', { name: /East bank/ })
    await userEvent.type(screen.getByRole('searchbox', { name: 'Search the map' }), '{Enter}')
    expect(await screen.findByText('The place search does not answer.')).toBeTruthy()
    expect(screen.getByRole('button', { name: /East bank/ })).toBeTruthy()
  })

  test('a view keeps position, layers and filters, and opens them again', async () => {
    const saved = { id: 5, name: 'North', project_id: 1, is_shared: true, is_own: false, owner: 'Karim', can_change: false, state: { latitude: 24.1, longitude: 90.2, zoom: 12, base: 'none', layers: [{ id: 4, opacity: 0.5 }], overlays: [], filters: { site_status: 'planned' }, group: false } }
    const app = await open({ 'GET /map/views': reply.success([saved], { can_share: false }), 'POST /map/views': reply.success({}) })
    await mark('West bank, Tube well, Planned')
    await userEvent.click(screen.getByRole('tab', { name: 'Views' }))
    expect(screen.queryByLabelText('Share it with the project')).toBeNull()
    await userEvent.type(screen.getByRole('textbox', { name: 'Save what the map shows now' }), 'Mine')
    await userEvent.click(screen.getByRole('button', { name: 'Save view' }))
    await waitFor(() => expect(asked(app, 'POST /map/views')).toHaveLength(1))
    expect(asked(app, 'POST /map/views')[0].data).toMatchObject({ name: 'Mine', project_id: 1, state: { base: 'street', layers: [{ id: 3, opacity: 1 }], group: true, filters: {} } })
    await userEvent.click(await screen.findByRole('button', { name: /North/ }))
    await waitFor(() => expect(asked(app, 'GET /projects/1/map/sites').at(-1).params).toMatchObject({ site_status: 'planned', group: 0, zoom: 12 }))
    expect(Object.fromEntries(address())).toMatchObject({ base: 'none', l: '4:50', o: '-', group: '0', site_status: 'planned', project: '1' })
  })

  test('failed requests are explained, and the rest of the map stays', async () => {
    await open({ 'GET /projects/1/map/layers': reply.failure(500, 'Server error.'), 'GET /projects/1/map/sites': reply.failure(403, 'You may not see the sites of this project.') })
    expect(await screen.findByText(/You may not see the sites/)).toBeTruthy()
    expect(await screen.findByText(/map layers could not be loaded/)).toBeTruthy()
    expect(screen.getByRole('application', { name: 'River study' })).toBeTruthy()
  })

  test('a project of others is not found', async () => {
    await open({ 'GET /projects/7': reply.failure(404, 'Not found.') }, '/dashboard/project-map?project=7')
    expect(await screen.findByText('Project not found')).toBeTruthy()
  })
})

test('the organization map asks for all projects and can filter by one', async () => {
  const app = await open({
    'GET /map/overlays': reply.success({ study_areas: [], plans: [], points: [], points_total: 0, strata: [], exclusions: [] }), 'GET /map/extent': reply.success({ total: 0, bounds: null }),
    'GET /map/sites': markers([]), 'GET /map/layers': reply.success([RIVERS], { can_upload: false, limits: {} }), 'GET /sites': page([]),
  }, '/dashboard/organization-map')
  expect(await screen.findByText('No sites here')).toBeTruthy()
  await userEvent.click(screen.getByRole('tab', { name: 'Filters' }))
  await userEvent.selectOptions(screen.getByLabelText('Project'), '1')
  await waitFor(() => expect(asked(app, 'GET /map/sites').at(-1).params.project_id).toBe('1'))
})

describe('map layers', () => {
  const DRAFT = layer(8, 'Factory survey', { is_system: false, project: { id: 1, name: 'River study' }, owner: 'Rahim', status: 'draft', license: null, can: { update: true, archive: false }, upload: { number: 1, status: 'ready', progress: 100, file_name: 'survey.geojson', message: null, features_count: 3, skipped: { 'Outline crosses itself': 2 }, fields: ['name', 'kind'] } })
  const LAYER = { 'GET /map/layers/8': reply.success(DRAFT), 'GET /map/layers/8/features': reply.success({ type: 'FeatureCollection', features: [] }, { shown: 0, truncated: false }) }

  test('a file is uploaded with its source', async () => {
    const app = await open({ ...LAYER, 'POST /projects/1/map/layers': reply.success(DRAFT) }, '/dashboard/map-layers/new?project_id=1')
    await userEvent.upload(await screen.findByLabelText(/^File/), new File(['{}'], 'factory_survey.geojson'))
    expect(screen.getByLabelText(/^Name/).value).toBe('factory survey')
    await userEvent.selectOptions(screen.getByLabelText(/^Category/), 'industry')
    await userEvent.type(screen.getByLabelText(/^License/), 'CC0 1.0')
    expect(screen.getByLabelText('Web address of the license').value).toBe('https://creativecommons.org/publicdomain/zero/1.0/')
    await userEvent.click(screen.getByRole('button', { name: 'Upload and check' }))
    expect(await screen.findByRole('heading', { name: 'Factory survey' }, { timeout: 5000 })).toBeTruthy()
    const body = asked(app, 'POST /projects/1/map/layers')[0].data
    expect(body.get('file').name).toBe('factory_survey.geojson')
    expect(body.get('category')).toBe('industry')
    expect(body.has('project_id')).toBe(false)
  })

  test('a draft shows what was left out and cannot be published without a license', async () => {
    const app = await open({ ...LAYER, 'PUT /map/layers/8': reply.success({ ...DRAFT, license: 'Own survey', version: 2 }) }, '/dashboard/map-layers/8')
    expect(await screen.findByText('2: Outline crosses itself')).toBeTruthy()
    expect(screen.getByText('Before it can be published, this layer needs: license.')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Publish' }).disabled).toBe(true)
    await userEvent.type(screen.getByLabelText(/^License/), 'Own survey')
    await userEvent.selectOptions(screen.getByLabelText(/^Field with the names/), 'kind')
    await userEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(screen.getByRole('button', { name: 'Publish' }).disabled).toBe(false))
    expect(asked(app, 'PUT /map/layers/8')[0].data).toMatchObject({ license: 'Own survey', name_field: 'kind', version: 1 })
  })

  test('a viewer sees the layers and no buttons to change them', async () => {
    await open({ 'GET /map/layers': reply.success([RIVERS, { ...DRAFT, status: 'published' }], { can_upload: false, limits: {} }), 'GET /map/layers/8': reply.success({ ...DRAFT, status: 'published', can: { update: false, archive: false } }), 'GET /map/layers/8/features': LAYER['GET /map/layers/8/features'] }, '/dashboard/map-layers', VIEWER)
    await userEvent.click(await screen.findByRole('link', { name: 'Factory survey' }))
    expect(await screen.findByRole('heading', { name: 'Factory survey' })).toBeTruthy()
    for (const name of ['Save', 'Archive', 'Replace file', 'Upload a layer']) expect(screen.queryByRole('button', { name })).toBeNull()
  })

  test('a platform administrator hides a system layer after a question', async () => {
    const admin = makeUser('admin', ['projects.view', 'gis.view', 'gis.system_layers.manage'])
    const app = await open({ 'GET /map/layers': reply.success([RIVERS], { limits: {} }), 'GET /system-map-layers': reply.success([RIVERS]), 'PUT /system-map-layers/waterways': reply.success({ ...RIVERS, status: 'archived' }) }, '/dashboard/map-layers', admin)
    await userEvent.click(await screen.findByRole('button', { name: 'Hide Rivers' }))
    await userEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Hide' }))
    expect(await screen.findByRole('button', { name: 'Show Rivers' })).toBeTruthy()
    expect(asked(app, 'PUT /system-map-layers/waterways')[0].data).toEqual({ status: 'archived' })
  })
})

test('surroundings: "No data" is something else than "none", and every value has its source', async () => {
  const from = { id: 3, name: 'Rivers', source: 'Test source', license: 'CC0', attribution: 'x', data_date: '2024', imported_at: '2026-06-01' }
  const { default: SiteSurroundings } = await import('../components/gis/SiteSurroundings.jsx')
  const { render } = await import('@testing-library/react')
  const { MemoryRouter, Outlet, Route, Routes } = await import('react-router-dom')
  const { api } = await import('../lib/api.js')
  const calls = []
  const row = (key, label, extra) => ({ key, label, state: 'found', distance_m: 420.4, name: null, kind: 'x', within: 0, inside: [], layer: from, ...extra })
  const data = {
    radius_m: 1000, covered: true, measured_at: '2026-06-15T10:00:00Z', areas: [{ key: 'district', label: 'District', state: 'found', name: 'Testpur', name_bn: null, code: '3026', layer: from }],
    land_use: { state: 'none', class: null, source_class: null, layer: from }, land_cover: { state: 'no_data', class: null, layer: null, shares: [] },
    nearest: [row('river', 'River', { name: 'Test river', within: 1, inside: [{ kind: 'river', count: 1, distance_m: 420, names: ['Test river'] }] }), row('road', 'Road', { state: 'no_data', distance_m: null, within: null, inside: null, layer: null }), row('canal', 'Canal', { within: 9, inside: [{ kind: 'canal', count: 2, distance_m: 420, names: ['Test canal'] }, { kind: 'living_street', count: 6, distance_m: 500, names: [] }, { kind: 'drain', count: 1, distance_m: 600, names: [] }] }), row('industrial', 'Industrial area', { state: 'none', distance_m: null })], project_layers: [],
  }
  api.defaults.adapter = async (config) => { calls.push(config); return { status: 200, headers: {}, config, data: { success: true, data: config.url.includes('surroundings') ? data : [] } } }
  const context = { workspace: { data: { organization: ORG } }, current: {}, user: RESEARCHER }
  render(<MemoryRouter><Routes><Route element={<Outlet context={context} />}><Route index element={<SiteSurroundings site={EAST} />} /></Route></Routes></MemoryRouter>)
  const cells = async (name) => within((await screen.findByRole('rowheader', { name })).closest('tr')).getAllByRole('cell').map((c) => c.textContent)
  expect(await cells('River')).toEqual(['420 m, Test river', '1 river (Test river)', 'Test source2024'])
  expect(await cells('Road')).toEqual(['No data', 'No data', 'No layer'])
  expect(await cells('Industrial area')).toEqual(['None within 100 km', 'None', 'Test source2024'])
  expect(await cells('Land use')).toEqual(['Not mapped here', '–', 'Test source2024'])
  expect((await cells('Canal'))[1]).toBe('6 living street, 2 canalAll')
  await userEvent.click(screen.getByRole('button', { name: 'All of Canal within 1 km' }))
  expect(within(screen.getByRole('dialog')).getAllByRole('row')).toHaveLength(4)
  expect(within(screen.getByRole('dialog')).getByText('Test canal')).toBeTruthy()
  await userEvent.keyboard('{Escape}')
  expect(screen.getByText(/not where a pollution comes from/)).toBeTruthy()
  await userEvent.click(screen.getByRole('button', { name: '5 km' }))
  await waitFor(() => expect(calls.at(-1).params.radius ?? calls.find((c) => c.params?.radius === 5000)?.params.radius).toBe(5000))
  vi.restoreAllMocks()
})

test('a project starts at its study area, the map of all projects shows every site', () => {
  expect(startBox([90, 23, 91, 24], [88, 23.5, 90.5, 26], false)).toEqual([90, 23, 91, 24])
  expect(startBox([90, 23, 91, 24], [88, 23.5, 90.5, 26], true)).toEqual([88, 23, 91, 26])
  expect(startBox(null, [88, 23.5, 90.5, 26], true)).toEqual([88, 23.5, 90.5, 26])
  expect(startBox(null, null, true)).toBeNull()
})
