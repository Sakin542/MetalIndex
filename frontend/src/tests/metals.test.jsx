import { beforeEach, describe, expect, test, vi } from 'vitest'
import { act, fireEvent, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { inOrganization, makeOrganization, makeProject, makeUser, page, renderApp, reply } from './app.jsx'
import { differences, flatForm, formOf, mergeForm, metalBody, optionText } from '../lib/metals.js'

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
const tell = (message) => act(async () => { wires.list.filter((w) => w.event === '.metals.changed').forEach((w) => w.fn(message)) })
const listening = () => waitFor(() => expect(wires.list.some((w) => w.event === '.metals.changed')).toBe(true))

const ORG = makeOrganization(1, 'River Institute', 'member')
const PROJECT = makeProject(7, 'Buriganga 2026')
const SOURCE = { source_name: 'Test source', source_url: 'https://example.test/source', source_version: '2024', checked_on: '2026-06-01', checked_by: 'Salma Soil' }
const value = (field, text, extra = {}) => ({ field, subject: '', value: text, unit: null, note: null, ...SOURCE, ...extra })
const NO = { update: false, accept: false, verify: false, archive: false, restore: false, delete: false }
const metal = (id, symbol, name, extra = {}, can = {}) => ({
  id, symbol, name, name_bn: null, type: 'metal', atomic_number: id, is_form: false, parent: null, chemical_group: null, is_standard: true, state: 'active', verified: false, version: 1, locked: false, favourite: false, cas_number: null,
  values: [], missing: [], default_units: { groundwater: { unit: 'mg/L', basis: null } }, counts: { projects: 0, samples: 0, results: 0 }, settings: { is_favourite: false, position: null, display_units: {}, version: 0 }, ...extra, can: { ...NO, ...can },
})
const LEAD = metal(1, 'Pb', 'Lead', { name_bn: 'সীসা', cas_number: '7439-92-1', values: [value('cas_number', '7439-92-1')] })
const CHROMIUM = metal(3, 'Cr', 'Chromium (total)')
const CRVI = metal(13, 'CrVI', 'Chromium VI', { atomic_number: null, is_form: true, parent: { id: 3, name: 'Chromium (total)', symbol: 'Cr' } })
const OWN = metal(40, 'MeX', 'Own metal', { is_standard: false, atomic_number: null, is_form: true, parent: { id: 1, name: 'Lead', symbol: 'Pb' } }, { update: true })
const TYPES = [{ value: 'groundwater', label: 'Groundwater', water: true, units: ['mg/L', 'ug/L'] }, { value: 'soil', label: 'Soil', water: false, units: ['mg/kg'] }]
const options = (metals, can = {}, groups = []) => reply.success({
  metals, groups, sample_types: TYPES, types: [{ value: 'metal', label: 'Metal' }, { value: 'metalloid', label: 'Metalloid' }], bases: { dry: 'dry weight', wet: 'wet weight' },
  roles: { essential: 'Essential' }, iarc_groups: [{ value: '1', label: 'Carcinogenic' }], fields: [{ value: 'cas_number', label: 'CAS number' }, { value: 'atomic_weight', label: 'Atomic weight', unit: 'g/mol' }],
  can: { create: false, propose: false, manage_settings: false, ...can },
})
const LIVE = { 'GET /broadcasting/config': reply.success({ live: { key: 'k', host: 'localhost', port: 8090, scheme: 'http' } }) }
const open = (path, routes = {}, permissions = []) => renderApp(`/dashboard/${path}`, makeUser('researcher', ['projects.view', 'samples.view', 'standards.view', 'measurements.view', ...permissions]), inOrganization(ORG, {
  'GET /projects': page([PROJECT]), 'GET /projects/7': reply.success(PROJECT), 'GET /organization-metals/options': options([LEAD, CHROMIUM, CRVI, OWN]), 'GET /organization-metals/elements': reply.success([{ number: 51, symbol: 'Sb', name: 'Antimony' }]), ...routes,
}))
const list = (rows, can = {}) => reply.success(rows, { ...page(rows).body.meta, can: { create: false, propose: false, manage_settings: false, ...can } })
const sent = (app, key) => app.calls.filter((c) => c.key === key).map((c) => c.data)
const click = async (name) => userEvent.click(await screen.findByRole('button', { name }))
const conflict = { status: 409, body: { success: false, message: 'Somebody else changed this.', errors: {}, code: 'edit_conflict' } }

beforeEach(() => { localStorage.clear(); wires.list = [] })

describe('two people changed the same metal', () => {
  const start = formOf(OWN, TYPES)
  const mine = { ...start, name: 'Mine', chemical_group: 'typed' }
  const theirs = { ...start, name: 'Theirs', values: [{ ...value('cas_number', '1-2-3') }] }

  test('only what both changed has to be decided', () => {
    expect(Object.fromEntries(differences(flatForm(start), flatForm(mine), flatForm(theirs)).map((d) => [d.key, d.choice]))).toEqual({ name: null, chemical_group: 'mine', 'value:cas_number:': 'theirs' })
  })
  test('the form takes over the chosen parts and nothing else', () => {
    const merged = mergeForm(mine, theirs, ['name', 'value:cas_number:'])
    expect([merged.name, merged.chemical_group, merged.values.length]).toEqual(['Theirs', 'typed', 1])
    expect(mergeForm(theirs, start, ['value:cas_number:']).values).toEqual([])
  })
})

test('a form is sent with its parent and never with an atomic number; units without a choice are left out', () => {
  const body = metalBody(formOf(OWN, TYPES))
  expect(body.parent_id).toBe(1)
  expect(body).not.toHaveProperty('atomic_number')
  expect(body.default_units).toEqual({ groundwater: { unit: 'mg/L', basis: null } })
  expect(optionText(OWN)).toBe('Own metal (MeX), custom, not verified')
})

describe('list', () => {
  test('filters are in the address, and a message loads the list again, an older one does not', async () => {
    const app = await open('metals?list=custom', { ...LIVE, 'GET /organization-metals': list([OWN]) })
    await screen.findByRole('link', { name: 'Own metal' })
    const loads = () => app.calls.filter((c) => c.key === 'GET /organization-metals')
    expect(loads()[0].params).toMatchObject({ list: 'custom' })
    await userEvent.selectOptions(screen.getByLabelText('Type'), 'metalloid')
    await waitFor(() => expect(window.location.search).toContain('type=metalloid'))
    await listening()
    app.on('GET /organization-metals', list([{ ...OWN, name: 'Renamed' }]))
    await tell({ kind: 'metal', id: 40, type: 'updated', version: 3 })
    await screen.findByRole('link', { name: 'Renamed' })
    const before = loads().length
    await tell({ kind: 'metal', id: 40, type: 'updated', version: 2 })
    await tell({ kind: 'metal', id: 40, type: 'updated', version: 3 })
    await new Promise((done) => { setTimeout(done, 250) })
    expect(loads().length).toBe(before)
  })

  test('who may only read gets no buttons', async () => {
    await open('metals', { 'GET /organization-metals': list([LEAD]) })
    await screen.findByRole('link', { name: 'Lead' })
    expect(screen.getByText('সীসা')).toBeTruthy()
    expect(screen.queryByRole('link', { name: /Add metal|Propose metal/ })).toBeNull()
    expect(screen.queryByRole('button', { name: /^Favourite:/ })).toBeNull()
  })
  test('the page for a new metal is refused without the permission', async () => {
    await open('metals/new')
    await waitFor(() => expect(screen.queryAllByText(/do not have|access/i).length).toBeGreaterThan(0))
    expect(screen.queryByRole('button', { name: 'Add metal' })).toBeNull()
  })
})

describe('form of a metal', () => {
  const edit = (routes) => open('metals/40/edit', { ...LIVE, 'GET /organization-metals/40': reply.success(OWN), ...routes }, ['metals.create'])

  test('somebody else saves: told from the message alone, decides, and saves on top of the new version', async () => {
    const app = await edit({ 'PUT /organization-metals/40': conflict })
    fireEvent.change(await screen.findByLabelText(/^Name/), { target: { value: 'Mine' } })
    fireEvent.change(screen.getByLabelText(/^Reason/), { target: { value: 'Because' } })
    await listening()
    const loaded = app.calls.filter((c) => c.key === 'GET /organization-metals/40').length
    await tell({ kind: 'metal', id: 40, type: 'updated', version: 2 })
    await screen.findByText(/Somebody else changed this metal just now/)
    expect(app.calls.filter((c) => c.key === 'GET /organization-metals/40').length).toBe(loaded)
    app.on('GET /organization-metals/40', reply.success({ ...OWN, name: 'Theirs', version: 2 }))
    await click('Save')
    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByRole('button', { name: 'Use these choices' }).disabled).toBe(true)
    await userEvent.click(within(dialog).getByRole('radio', { name: /Yours/ }))
    await userEvent.click(within(dialog).getByRole('button', { name: 'Use these choices' }))
    app.on('PUT /organization-metals/40', reply.success({ ...OWN, version: 3 }))
    await click('Save')
    await waitFor(() => expect(sent(app, 'PUT /organization-metals/40').map((b) => [b.version, b.name])).toEqual([[1, 'Mine'], [2, 'Mine']]))
  })

  test('an identity that is in use is locked', async () => {
    await edit({ 'GET /organization-metals/40': reply.success({ ...OWN, locked: true }) })
    expect((await screen.findByLabelText(/^Symbol/)).disabled).toBe(true)
    expect(screen.getByLabelText(/^Name/).disabled).toBe(false)
  })

  test('a metal that is there already is offered instead', async () => {
    const app = await open('metals/new', { 'GET /organization-metals/options': options([LEAD, CHROMIUM], { create: true }), 'POST /organization-metals': { status: 409, body: { success: false, message: 'This metal is there already.', errors: {}, code: 'metal_exists', data: { matches: [{ ...LEAD, same: ['symbol'] }] } } } }, ['metals.create'])
    await userEvent.selectOptions(await screen.findByLabelText(/^Element/), '51')
    expect(screen.getByLabelText(/^Name/).value).toBe('Antimony')
    await click('Add metal')
    expect((await screen.findByRole('link', { name: 'Lead (Pb)' })).getAttribute('href')).toBe('/dashboard/metals/1')
    expect(sent(app, 'POST /organization-metals')[0]).toMatchObject({ symbol: 'Sb', atomic_number: 51, parent_id: null, state: 'active' })
  })
})

describe('target metals', () => {
  const target = (m, warnings = []) => ({ ...m, uses: { samples: 0, results: 2, analyses: 0, transfers: 0 }, warnings })
  const answer = (metals, version = 1) => ({ project: { id: 7, version }, metals, sample_types: [{ value: 'groundwater', label: 'Groundwater' }], can_update: true })
  const url = '/projects/7/target-metals'
  const targets = (routes) => open('projects/7/target-metals', { ...LIVE, [`GET ${url}`]: reply.success(answer([target(LEAD), target(CRVI, [{ kind: 'holding', text: 'Holding time not set for groundwater' }])])), ...routes })

  test('warnings are shown, and a metal with results only leaves after the person has seen what uses it', async () => {
    const app = await targets({ [`PUT ${url}`]: ({ data }) => (JSON.parse(data).confirm_removal ? reply.success(answer([target(CRVI)], 2)) : { status: 409, body: { success: false, message: 'In use.', errors: {}, code: 'target_metals_in_use', data: { metals: [target(LEAD)] } } }) })
    await screen.findByText('Holding time not set for groundwater')
    await click('Change target metals')
    await userEvent.click(await screen.findByRole('checkbox', { name: /^Lead \(Pb\)/ }))
    await click('Save target metals')
    const dialog = await screen.findByRole('dialog')
    expect(dialog.textContent).toContain('Lead (Pb): 2 results')
    expect(dialog.textContent).toContain('Nothing is deleted')
    await userEvent.click(within(dialog).getByRole('button', { name: 'Save without them' }))
    await waitFor(() => expect(sent(app, `PUT ${url}`)).toEqual([{ metal_ids: [13], version: 1 }, { metal_ids: [13], version: 1, confirm_removal: true }]))
  })

  test('a metal that is archived meanwhile leaves the list at once; one that was just chosen stays with a message', async () => {
    const app = await targets()
    await click('Change target metals')
    await userEvent.click(await screen.findByRole('checkbox', { name: /^Own metal/ }))
    await listening()
    const release = app.hold('GET /organization-metals/options') // the message alone is enough
    await tell({ kind: 'metal', id: 40, type: 'archived', version: 2 })
    expect((await screen.findByRole('alert')).textContent).toContain('Own metal (MeX) was archived just now')
    expect(screen.getByRole('checkbox', { name: /^Own metal.*archived/ }).checked).toBe(true)
    await tell({ kind: 'metal', id: 3, type: 'archived', version: 2 })
    expect(screen.queryByRole('checkbox', { name: /^Chromium \(total\)/ })).toBeNull()
    await tell({ kind: 'metal', id: 3, type: 'restored', version: 3 })
    expect(screen.getByRole('checkbox', { name: /^Chromium \(total\)/ })).toBeTruthy()
    release()
  })
})

test('order: another order saved meanwhile is shown, and nothing is overwritten without a decision', async () => {
  const placed = (order) => list([LEAD, CHROMIUM].map((m) => ({ ...m, settings: { ...m.settings, position: order.indexOf(m.id) < 0 ? null : order.indexOf(m.id) + 1 } })), { manage_settings: true })
  const app = await open('metals/order', { ...LIVE, 'GET /organization-metals': placed([1, 3]), 'PUT /organization-metals/order': reply.success([]) })
  await click('Move Lead (Pb) down')
  await listening()
  app.on('GET /organization-metals', placed([3, 1]))
  await tell({ kind: 'settings', id: null, type: 'updated', version: null })
  await screen.findByText('Somebody else saved another order in the meantime.')
  expect(screen.getByRole('button', { name: 'Save order' }).disabled).toBe(true)
  await click('Keep mine')
  await click('Save order')
  await waitFor(() => expect(sent(app, 'PUT /organization-metals/order')).toEqual([{ ids: [3, 1], before: [3, 1] }]))
})

test('the form of a spatial analysis follows new results and archived metals, and keeps what was chosen', async () => {
  const choices = (...metals) => reply.success({ environments: [{ value: 'groundwater', label: 'Groundwater', surface: true }], metals: metals.map(([m, approved]) => ({ id: m.id, symbol: m.symbol, name: m.name, approved, pending: 0 })), indices: [], methods: [], dates: null, plans: [], layers: [], limits: [], seasons: [], has_area: false, may_preview: false, kinds: [], limits_of_use: { points: 100, cells: 100 } })
  const app = await open('spatial/new?project_id=7', { ...LIVE, 'GET /projects/7/spatial-options': choices([CRVI, 4]) }, ['gis.view', 'gis.analyze'])
  const option = (text) => screen.findByRole('option', { name: text }, { timeout: 5000 })
  expect((await option('Lead (Pb), no approved results')).disabled).toBe(true)
  const select = screen.getByLabelText(/Metal or index/)
  await userEvent.selectOptions(select, 'm13')
  await waitFor(() => expect(wires.list.filter((w) => w.event === '.metals.changed').length).toBeGreaterThan(1))
  app.on('GET /projects/7/spatial-options', choices([LEAD, 1], [CRVI, 4]))
  await tell({ kind: 'usage', id: null, type: 'results', version: null })
  expect((await option('Lead (Pb), 1 approved')).disabled).toBe(false)
  const release = app.hold('GET /organization-metals/options')
  await tell({ kind: 'metal', id: 13, type: 'archived', version: 2 })
  await tell({ kind: 'metal', id: 3, type: 'archived', version: 2 })
  expect((await option('Chromium VI (CrVI), archived, 4 approved')).disabled).toBe(false) // its old results can still be used
  expect(screen.queryByRole('option', { name: /^Chromium \(total\)/ })).toBeNull()
  expect(select.value).toBe('m13')
  release()
})
