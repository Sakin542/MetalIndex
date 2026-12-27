import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { inOrganization, makeOrganization, makeProject, makeUser, page, renderApp, reply } from './app.jsx'

const ORG = makeOrganization(1, 'River Institute', 'member')
const PROJECT = makeProject(7, 'Buriganga', {}, { add_sites: true })
const CLOSED = makeProject(8, 'Finished', { status: 'completed' }, { add_sites: false })
const NO = { update: false, archive: false, restore: false, delete: false }
const ALL = { update: true, archive: true, restore: false, delete: true }
const makeSite = (extra = {}, can = ALL) => ({
  id: 5, site_code: 'MI-2026-007-S001', field_code: null, site_name: 'Sadarghat', project: { id: 7, name: 'Buriganga', project_code: 'MI-2026-007' }, site_type: 'river', type_description: null, sampling_environment: 'water',
  details: { water_name: 'Buriganga' }, purpose: 'impact', site_status: 'active', description: null, pollution_sources: null, land_use: null, access_directions: 'By boat', sees_internal: true, latitude: 23.7104123, longitude: 90.4074423, elevation: null,
  coordinate_source: 'manual', coordinate_accuracy: null, coordinates_captured_at: null, country: 'BD', division: 'Dhaka', district: 'Dhaka', subdistrict: null, union_ward: null, village: null, postal_code: null, address: null,
  depths: [], cover: null, photos_count: 0, samples_count: 0, created_by: 'Rahim Uddin', created_at: '2026-01-05T10:00:00+06:00', updated_at: '2026-01-05T10:00:00+06:00', version: 3, warnings: [], ...extra, can,
})
const list = (rows, can_create = true) => { const { status, body } = page(rows); return { status, body: { ...body, meta: { ...body.meta, can_create } } } }
const PERMISSIONS = ['projects.view', 'sampling_sites.view', 'sampling_sites.create']
const open = (path, routes = {}, permissions = PERMISSIONS) => renderApp(`/dashboard/sampling-sites${path}`, makeUser('researcher', permissions), inOrganization(ORG, {
  'GET /projects': page([PROJECT, CLOSED]), 'GET /projects/7': reply.success(PROJECT), 'GET /sites': list([makeSite()]), 'GET /sites/points': page([makeSite()]), 'GET /sites/5': reply.success(makeSite()),
  'GET /sites/5/photos': reply.success([], { max: 20, max_kb: 10240 }), 'GET /sites/5/notes': page([]), 'GET /sites/5/history': page([]), 'GET /projects/7/sites/check': reply.success({ warnings: [] }), ...routes,
}))
const sent = (app, key) => app.calls.filter((c) => c.key === key)
const click = async (name, scope = screen) => userEvent.click(await scope.findByRole('button', { name }))
const dialog = () => within(screen.getByRole('dialog'))
const at = () => window.location.pathname + window.location.search
const put = async (label, value) => fireEvent.change(await screen.findByLabelText(label), { target: { value } })
const pick = async (type) => userEvent.click(await screen.findByRole('radio', { name: type }))
const fill = async () => {
  await screen.findByRole('option', { name: 'Buriganga (MI-2026-007)' })
  await userEvent.selectOptions(screen.getByLabelText('Project'), '7')
  await put(/^Name \*/, 'Sadarghat')
  await pick('River')
  await put(/^Latitude/, '23°42\'37.5"N')
  await put(/^Longitude/, '90.4074423')
}

beforeEach(() => localStorage.clear())
afterEach(() => { delete navigator.geolocation; delete window.isSecureContext })

describe('list', () => {
  test('filters, sorting and the map ask the API', async () => {
    const app = await open('')
    expect((await screen.findByRole('link', { name: 'Sadarghat' })).getAttribute('href')).toBe('/dashboard/sampling-sites/5')
    await userEvent.selectOptions(screen.getByLabelText('Type'), 'river')
    await userEvent.selectOptions(screen.getByLabelText('Status'), 'archived')
    await userEvent.selectOptions(screen.getByLabelText('Sort by'), 'site_code:asc')
    await click('More filters')
    await put('Area', 'Savar')
    await waitFor(() => expect(sent(app, 'GET /sites').at(-1).params).toMatchObject({ site_type: 'river', site_status: 'archived', area: 'Savar', sort: 'site_code', direction: 'asc' }))
    await waitFor(() => expect(sent(app, 'GET /sites/points').at(-1).params).toMatchObject({ site_type: 'river', site_status: 'archived', area: 'Savar' }))
  })

  test('shows the uploaded cover or "No photo", never an example', async () => {
    await open('', { 'GET /sites': list([makeSite(), makeSite({ id: 6, site_name: 'Bridge', cover: { id: 9, caption: 'North bank' } })]), 'GET /sites/6/photos/9/image': { status: 200, body: new Blob(['x']) } })
    const row = async (name) => within((await screen.findByRole('link', { name })).closest('tr'))
    expect((await row('Sadarghat')).getByText('No photo')).toBeTruthy()
    expect((await row('Bridge')).getByRole('img', { name: 'North bank' })).toBeTruthy()
    expect(document.querySelector('img[src*="site-types"]')).toBeNull()
  })

  test('who may only read sees no buttons to add, and the addresses are closed', async () => {
    await open('', { 'GET /sites': list([], false) }, ['sampling_sites.view'])
    expect(await screen.findByText('No sampling sites yet')).toBeTruthy()
    expect(screen.queryByRole('link', { name: /Register site|Import CSV/ })).toBeNull()
  })

  test.each(['/new', '/import'])('%s is closed without the permission', async (path) => {
    await open(path, {}, ['sampling_sites.view'])
    expect(await screen.findByRole('heading', { name: 'Access denied' })).toBeTruthy()
  })
})

describe('register', () => {
  test('sends what was typed, and opens the site', async () => {
    const app = await open('/new', { 'POST /projects/7/sites': reply.success(makeSite()) })
    await fill()
    expect(screen.queryByRole('option', { name: /Finished/ })).toBeNull()
    expect(screen.getByText(/^23.7104167 = 23°42'37.50"N$/)).toBeTruthy()
    await put(/^Name of the water/, 'Buriganga')
    await click('Add a depth interval')
    await put('To', '1.5')
    await click('Register site')
    await waitFor(() => expect(at()).toBe('/dashboard/sampling-sites/5'))
    const body = sent(app, 'POST /projects/7/sites')[0].data
    expect(body).toMatchObject({ site_name: 'Sadarghat', site_type: 'river', details: { water_name: 'Buriganga' }, latitude: '23°42\'37.5"N', longitude: '90.4074423', coordinate_source: 'manual', depths: [{ measured_from: 'water', min_depth: '0', max_depth: '1.5', unit: 'm' }] })
    expect(body).not.toHaveProperty('note_body')
    expect(body).not.toHaveProperty('project_id')
    expect(screen.queryByRole('dialog')).toBeNull()
  })

  test('save and add another keeps the project and starts again', async () => {
    const app = await open('/new?project_id=7', { 'POST /projects/7/sites': reply.success(makeSite()) })
    await fill()
    await click('Save and add another')
    expect(await screen.findByText(/MI-2026-007-S001 \(Sadarghat\) is registered/)).toBeTruthy()
    expect(screen.getByLabelText(/^Name \*/).value).toBe('')
    expect(screen.getByLabelText('Project').value).toBe('7')
    expect(sent(app, 'POST /projects/7/sites')).toHaveLength(1)
  })

  test('without a project nothing is sent, and mistakes stand next to their field', async () => {
    const app = await open('/new', { 'POST /projects/7/sites': reply.failure(422, 'Check.', { 'depths.0.max_depth': ['Fill in this field.'] }) })
    await click('Register site')
    expect((await screen.findAllByText('Choose a project.')).length).toBeGreaterThan(0)
    expect(sent(app, 'POST /projects/7/sites')).toEqual([])
    await fill()
    await click('Add a depth interval')
    await click('Register site')
    expect((await screen.findAllByText('Fill in this field.')).length).toBeGreaterThan(0)
    await waitFor(() => expect(document.activeElement).toBe(screen.getByLabelText(/^To/)))
  })

  test('warnings do not stop anybody, and values are exchanged only on request', async () => {
    await open('/new', { 'GET /projects/7/sites/check': reply.success({ warnings: [{ code: 'swapped', message: 'Latitude and longitude look exchanged.' }] }) })
    await fill()
    expect(await screen.findByText('Latitude and longitude look exchanged.', {}, { timeout: 3000 })).toBeTruthy()
    expect(screen.getByLabelText(/^Longitude/).value).toBe('90.4074423')
    await click('Exchange latitude and longitude')
    expect(screen.getByLabelText(/^Latitude/).value).toBe('90.4074423')
  })

  test('the types are one radio group with example photos, and a refused type gets the focus', async () => {
    await open('/new', { 'POST /projects/7/sites': reply.failure(422, 'Check.', { site_type: ['Choose a type.'] }) })
    const group = within(await screen.findByRole('radiogroup', { name: /^Site type/ }))
    const radios = group.getAllByRole('radio')
    expect(radios).toHaveLength(16)
    expect(new Set(radios.map((r) => r.name)).size).toBe(1)
    const pictures = group.getAllByRole('img')
    expect(pictures).toHaveLength(15)
    expect(pictures[0].getAttribute('alt')).toMatch(/^Example of a site type/)
    expect([pictures[0].getAttribute('loading'), pictures[0].getAttribute('width'), pictures[0].getAttribute('height')]).toEqual(['lazy', '1280', '857'])
    expect(group.getByText('No photo')).toBeTruthy() // Other
    expect(group.getByRole('link', { name: /^Photo credits/ }).getAttribute('href')).toBe('/photo-credits')
    await fill()
    await click('Register site')
    expect(await group.findByText('Choose a type.')).toBeTruthy()
    await waitFor(() => expect(document.activeElement).toBe(radios[0]))
  })

  test('0, 0 asks for a confirmation', async () => {
    await open('/new')
    await fill()
    await put(/^Latitude/, '0')
    await put(/^Longitude/, '0')
    expect(screen.getByLabelText(/The site really is there/).checked).toBe(false)
  })

  test('another type warns before it removes values, without sending the form', async () => {
    const app = await open('/new')
    await fill()
    await put(/^Name of the water/, 'Buriganga')
    await pick('Tube well')
    expect(dialog().getByText('Name of the water: Buriganga')).toBeTruthy()
    expect(screen.getByRole('radio', { name: 'River' }).checked).toBe(true)
    await click('Change type', dialog())
    await waitFor(() => expect(screen.getByRole('radio', { name: 'Tube well' }).checked).toBe(true))
    expect(screen.queryByLabelText(/^Name of the water/)).toBeNull()
    expect(sent(app, 'POST /projects/7/sites')).toEqual([])
  })

  test('the area is suggested, and only used after a click', async () => {
    await open('/new')
    await fill()
    const use = await screen.findByRole('button', { name: 'Use this area' }, { timeout: 5000 })
    expect(screen.getByLabelText('Division or state').value).toBe('')
    await userEvent.click(use)
    expect(screen.getByLabelText('District').value).toBe('Dhaka')
    await userEvent.selectOptions(screen.getByLabelText('Sub-district or upazila'), 'Not in this list')
    await put('Sub-district or upazila, typed', 'New upazila')
    expect(screen.getByLabelText('Sub-district or upazila, typed').value).toBe('New upazila')
  })

  test('photos and the first note follow after the site, and what fails can be sent again', async () => {
    let tries = 0
    const app = await open('/new', {
      'POST /projects/7/sites': reply.success(makeSite()), 'POST /sites/5/notes': reply.success({}), 'POST /sites/5/photos': () => (++tries === 1 ? reply.failure(503, 'Connection lost.') : reply.success({ id: 9 })),
    })
    await fill()
    await put(/^First note/, 'Ask at the ghat.')
    await userEvent.upload(screen.getByLabelText('Choose photos'), [new File(['a'], 'river.jpg', { type: 'image/jpeg' }), new File(['b'], 'note.pdf', { type: 'application/pdf' })], { applyAccept: false })
    expect(screen.getByText('note.pdf is not a JPG, PNG or WebP picture.')).toBeTruthy()
    await put('Caption', 'North bank')
    await click('Register site')
    expect(await screen.findByText('Connection lost.')).toBeTruthy()
    await click('Try again')
    await waitFor(() => expect(at()).toBe('/dashboard/sampling-sites/5'))
    expect(sent(app, 'POST /projects/7/sites')).toHaveLength(1)
    expect(sent(app, 'POST /sites/5/notes').map((c) => c.data)).toEqual([{ category: 'general', body: 'Ask at the ghat.' }])
    expect(sent(app, 'POST /sites/5/photos').at(-1).data.get('caption')).toBe('North bank')
  })
})

describe('position of the device', () => {
  const device = (answer) => {
    window.isSecureContext = true
    Object.defineProperty(navigator, 'geolocation', { configurable: true, value: { getCurrentPosition: vi.fn(answer) } })
  }

  test('fills in the coordinates and warns when it is not exact', async () => {
    device((ok) => ok({ coords: { latitude: 23.71, longitude: 90.4, accuracy: 45, altitude: null }, timestamp: Date.parse('2026-02-01T10:00:00Z') }))
    await open('/new')
    await click('Use the position of this device')
    expect(await screen.findByText(/Accurate to 45 m only/)).toBeTruthy()
    expect(screen.getByLabelText(/^Latitude/).value).toBe('23.7100000')
    expect(screen.getByLabelText('Where the coordinates come from').value).toBe('phone')
    expect(screen.getByLabelText(/^Accuracy/).value).toBe('45.0')
    expect(screen.getByRole('button', { name: 'Measure again' })).toBeTruthy()
    await put(/^Latitude/, '23.72')
    expect(screen.getByLabelText('Where the coordinates come from').value).toBe('manual')
  })

  test.each([[1, /may not use the location/], [2, /No GPS signal/], [3, /took too long/]])('error %i has its own message', async (code, message) => {
    device((_ok, fail) => fail({ code }))
    await open('/new')
    await click('Use the position of this device')
    expect(await screen.findByText(message)).toBeTruthy()
  })

  test('needs a secure page', async () => {
    device(() => {})
    window.isSecureContext = false
    await open('/new')
    await click('Use the position of this device')
    expect(await screen.findByText(/only available over HTTPS or on localhost/)).toBeTruthy()
  })
})

describe('one site', () => {
  test('shows both kinds of coordinates and the buttons that are allowed', async () => {
    await open('/5', { 'GET /sites/5': reply.success(makeSite({ sees_internal: false, access_directions: null }, NO)) })
    expect(await screen.findByText('23.7104123, 90.4074423')).toBeTruthy()
    expect(screen.getByText('23°42\'37.48"N 90°24\'26.79"E')).toBeTruthy()
    expect(screen.queryByText('How to get there')).toBeNull()
    expect(screen.queryByRole('button', { name: /^(Archive|Restore|Delete|Add note)/ })).toBeNull()
    expect(screen.queryByRole('link', { name: 'Edit' })).toBeNull()
  })

  test.each([[404, 'Site not found'], [403, 'Access denied']])('answer %i', async (status, title) => {
    await open('/5', { 'GET /sites/5': reply.failure(status, 'No.') })
    expect(await screen.findByRole('heading', { name: title })).toBeTruthy()
  })

  test('is deleted only with its ID, and archived with a reason if wanted', async () => {
    const app = await open('/5', { 'DELETE /sites/5': reply.success(null), 'POST /sites/5/archive': reply.success(makeSite({ site_status: 'archived' }, { ...NO, restore: true, delete: true })) })
    await click('Archive')
    await click('Archive', dialog())
    expect(await screen.findByText(/This site is archived/)).toBeTruthy()
    await click('Delete')
    const confirm = dialog().getByRole('button', { name: 'Delete' })
    expect(confirm.disabled).toBe(true)
    await userEvent.type(dialog().getByLabelText(/^Type/), 'MI-2026-007-S001')
    await userEvent.click(confirm)
    await waitFor(() => expect(sent(app, 'DELETE /sites/5')[0]?.data).toEqual({ code: 'MI-2026-007-S001' }))
    await waitFor(() => expect(at()).toBe('/dashboard/sampling-sites'))
  })

  test('notes are shown as text, marked when edited, and have the buttons of the API', async () => {
    const note = (id, extra, can) => ({ id, category: 'safety', body: '<img src=x onerror=alert(1)>', is_pinned: true, author: 'Nadia Islam', created_at: '2026-02-01T10:00:00Z', edited_at: null, ...extra, can: { update: false, pin: false, delete: false, ...can } })
    const app = await open('/5', { 'GET /sites/5/notes': page([note(1, {}, { delete: true }), note(2, { body: 'Mine', author: 'Rahim Uddin', edited_at: '2026-02-02T10:00:00Z' }, { update: true })]), 'POST /sites/5/notes': reply.success({}), 'DELETE /sites/5/notes/1': reply.success(null) })
    expect(await screen.findByText('<img src=x onerror=alert(1)>')).toBeTruthy()
    expect(screen.getByText(/· edited/)).toBeTruthy()
    expect(screen.getAllByRole('button', { name: /^Edit: / })).toHaveLength(1)
    await click('Add note')
    await userEvent.type(dialog().getByLabelText(/^Note/), 'Slippery')
    await click('Save', dialog())
    await waitFor(() => expect(sent(app, 'POST /sites/5/notes')[0]?.data).toEqual({ category: 'general', body: 'Slippery' }))
    await click(/^Remove: Safety note of Nadia/)
    await click('Remove', dialog())
    await waitFor(() => expect(sent(app, 'DELETE /sites/5/notes/1')).toHaveLength(1))
  })

  test('without photos it says so and shows a labelled example of the type', async () => {
    await open('/5')
    expect(await screen.findByText('No photos of this site yet')).toBeTruthy()
    const example = within(screen.getByText('Example of a river, not this site').closest('figure'))
    expect(example.getByRole('img').getAttribute('alt')).toBe('Example of a site type (Surface Water, River): Boat on a wide river under a cloudy sky')
    expect(example.getByText(/Ronju65/)).toBeTruthy()
    expect(example.getByRole('link', { name: /^CC BY 4.0/ }).getAttribute('href')).toBe('https://creativecommons.org/licenses/by/4.0')
    expect(example.getByRole('link', { name: /^Source/ }).getAttribute('href')).toMatch(/^https:\/\/commons\.wikimedia\.org/)
    expect(screen.queryByLabelText('Choose photos')).toBeNull()
    await click('Add photo')
    expect(screen.getByLabelText('Choose photos')).toBeTruthy()
  })

  test('who may not add photos sees no button, and a type without a photo has no example', async () => {
    await open('/5', { 'GET /sites/5': reply.success(makeSite({ site_type: 'other', type_description: 'Spring', details: {} }, NO)) })
    expect(await screen.findByText('No photos of this site yet')).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Add photo' })).toBeNull()
    expect(screen.queryByText(/^Example of/)).toBeNull()
  })

  test('photos use their caption as alternative text and say when they were taken elsewhere', async () => {
    const photo = { id: 3, caption: 'North bank', direction: 'north', taken_on: null, is_cover: false, name: 'a.jpg', size: 1000, uploaded_by: 'Nadia Islam', distance_m: 2400, far: true, can: { update: true, delete: false } }
    const app = await open('/5', { 'GET /sites/5/photos': reply.success([photo], { max: 20 }), 'GET /sites/5/photos/3/image': { status: 200, body: new Blob(['x']) }, 'PUT /sites/5/photos/3': reply.success({}) })
    expect(await screen.findByRole('img', { name: 'North bank' })).toBeTruthy()
    expect(screen.getByText(/Taken 2.4 km away/)).toBeTruthy()
    expect(screen.queryByText(/^Example of|No photos of this site/)).toBeNull()
    expect(document.querySelector('img[src*="site-types"]')).toBeNull()
    expect(screen.queryByRole('button', { name: /^Delete: / })).toBeNull()
    await click('Use as cover: North bank')
    await waitFor(() => expect(sent(app, 'PUT /sites/5/photos/3')[0]?.data).toEqual({ is_cover: true }))
  })
})

describe('edit', () => {
  test('new coordinates of a site with samples need a reason', async () => {
    const app = await open('/5/edit', { 'GET /sites/5': reply.success(makeSite({ samples_count: 4 })), 'PUT /sites/5': reply.success(makeSite()) })
    await screen.findByLabelText(/^Latitude/)
    expect(screen.queryByLabelText(/^Why do the coordinates change/)).toBeNull()
    await put(/^Latitude/, '23.72')
    await put(/^Why do the coordinates change/, 'Measured again')
    await click('Save')
    await waitFor(() => expect(sent(app, 'PUT /sites/5')[0]?.data).toMatchObject({ latitude: '23.72', reason: 'Measured again', version: 3, details: { water_name: 'Buriganga' } }))
    await waitFor(() => expect(at()).toBe('/dashboard/sampling-sites/5'))
  })

  test('a change of somebody else is not overwritten', async () => {
    const app = await open('/5/edit', { 'PUT /sites/5': { status: 409, body: { success: false, code: 'edit_conflict', message: 'Somebody else changed this site.' } } })
    await put(/^Name \*/, 'Sadarghat 2')
    await click('Save')
    expect(await screen.findByText('Somebody else changed this site.')).toBeTruthy()
    app.on('GET /sites/5', reply.success(makeSite({ site_name: 'New name', version: 4 })))
    await click(/Load the newest version/)
    await waitFor(() => expect(screen.getByLabelText(/^Name \*/).value).toBe('New name'))
  })

  test('is closed for who may not change the site', async () => {
    await open('/5/edit', { 'GET /sites/5': reply.success(makeSite({}, NO)) })
    await waitFor(() => expect(at()).toBe('/dashboard/sampling-sites/5'))
  })
})

const row = (n, result, extra = {}) => ({ row: n, id: null, result, errors: [], warnings: [], name: `Site ${n}`, latitude: 23.7, longitude: 90.4, site: null, ...extra })

test('a CSV file: choose the columns, see the mistakes, then import', async () => {
  const base = { header: ['Station', 'Lat', 'Long', 'Kind'], fields: ['site_name', 'site_type', 'latitude', 'longitude'], required: ['site_name', 'site_type', 'latitude', 'longitude'] }
  const app = await open('/import?project_id=7', {
    'POST /projects/7/sites/import': ({ data }) => {
      const columns = Object.fromEntries(base.fields.flatMap((f) => (data.get(`columns[${f}]`) ? [[f, data.get(`columns[${f}]`)]] : [])))
      if (!Object.keys(columns).length) return reply.success({ ...base, columns: { site_name: 'Station', latitude: 'Lat', longitude: 'Long' }, rows: [], counts: null })
      const result = data.get('preview') ? 'ready' : 'imported'
      return reply.success({ ...base, columns, rows: [row(2, result), row(3, 'invalid', { latitude: null, longitude: null, errors: ['Enter the latitude.'] })], counts: { ready: 0, imported: 0, exists: 0, invalid: 1, [result]: 1 } })
    },
  })
  await userEvent.upload(await screen.findByLabelText(/^CSV file/), new File(['x'], 'sites.csv', { type: 'text/csv' }))
  await click('Check the file')
  await userEvent.selectOptions(await screen.findByLabelText(/^Site type/), 'Kind')
  await click('Check again')
  expect(await screen.findByText('Enter the latitude.')).toBeTruthy()
  expect(screen.getByText(/1 site can be imported/)).toBeTruthy()
  await click('Import 1 site')
  await click('Import', dialog())
  expect(await screen.findByText(/1 site imported into Buriganga/)).toBeTruthy()
  const last = sent(app, 'POST /projects/7/sites/import').at(-1).data
  expect(last.get('preview')).toBeNull()
  expect(last.get('columns[site_type]')).toBe('Kind')
})

describe('sites saved in this browser', () => {
  const save = (sites) => localStorage.setItem('metalindex.db', JSON.stringify({ sample: true, projects: [{ id: 'old', name: 'Old river' }], sites, samples: [{ id: 'x', siteId: 'mine' }] }))
  const saved = () => JSON.parse(localStorage.getItem('metalindex.db'))
  const answer = (config) => {
    const { sites, preview } = JSON.parse(config.data)
    return reply.success({ counts: {}, rows: sites.map((s, i) => (s.name ? row(i + 1, preview ? 'ready' : 'imported', { id: s.id, name: s.name, site: preview ? null : { id: 30 + i, site_code: `MI-2026-007-S00${i + 2}`, site_name: s.name } }) : row(i + 1, 'invalid', { id: s.id, name: null, latitude: null, longitude: null, errors: ['Give the site a name.'] }))) })
  }
  const SITES = [{ id: 'site-1', name: 'Example', projectId: 'old' }, { id: 'mine', name: 'My bank', projectId: 'old', lat: 23.7, lng: 90.4 }, { id: 'bad', projectId: 'old' }]

  test('go into the project that was chosen, and are removed only on request', async () => {
    save(SITES)
    localStorage.setItem('metalindex.imported-projects', JSON.stringify({ old: { name: 'Old river', project_code: PROJECT.project_code, organization_id: 1 } }))
    const app = await open('', { 'POST /projects/7/sites/import': answer })
    expect(await screen.findByText(/2 sites are saved only in this browser/)).toBeTruthy()
    await click('Review and import')
    await screen.findByText('Give the site a name.')
    expect(dialog().getByLabelText('Import into the project').value).toBe('7') // it was imported before
    expect(dialog().getByLabelText('Import Example').checked).toBe(false)
    await click('Import 1 site', dialog())
    expect(await dialog().findByText(/1 site was imported/)).toBeTruthy()
    expect(sent(app, 'POST /projects/7/sites/import').at(-1).data).toEqual({ sites: [SITES[1]], preview: false })
    expect(saved().sites).toHaveLength(3)
    await click('Remove 1 imported from this browser', dialog())
    expect(saved().sites.map((s) => s.id)).toEqual(['site-1', 'bad'])
    expect(saved().samples).toHaveLength(1)
    expect(saved().projects).toHaveLength(1)
    expect(JSON.parse(localStorage.getItem('metalindex.imported-sites')).mine).toMatchObject({ id: 30, organization_id: 1 })
  })

  test('stay when the import fails', async () => {
    save([SITES[1]])
    await open('', { 'POST /projects/7/sites/import': (config) => (JSON.parse(config.data).preview ? answer(config) : reply.failure(500, 'The server had a problem.')) })
    await click('Review and import')
    await userEvent.selectOptions(await dialog().findByLabelText('Import into the project'), '7')
    await click('Import 1 site', dialog())
    expect(await dialog().findByText('The server had a problem.')).toBeTruthy()
    expect(dialog().queryByRole('button', { name: /^Remove/ })).toBeNull()
    expect(saved().sites).toHaveLength(1)
  })
})
