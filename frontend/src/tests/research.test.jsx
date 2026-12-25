import { describe, expect, test } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { fmtConcentration, fmtNumber } from '../lib/research.js'
import { ticks } from '../components/research/charts.jsx'
import { inOrganization, makeOrganization, makeUser, page, renderApp, reply } from './app.jsx'

const ORG = { ...makeOrganization(1, 'River Institute', 'member'), preferences: { timezone: 'UTC', language: 'en', date_format: 'YYYY-MM-DD', number_format: 'comma_dot', water_unit: 'ug/L', soil_sediment_unit: 'mg/kg' } }
const creatable = (rows, can = true) => {
  const answer = page(rows)
  return { ...answer, body: { ...answer.body, meta: { ...answer.body.meta, can_create: can } } }
}
const PROJECT = { id: 7, name: 'Buriganga 2026', project_code: 'P-0001', status: 'active', start_date: '2026-01-01', end_date: null, description: 'Metals', objectives: null, manager: { id: 1, name: 'Rahim Uddin' }, can: { update: false, delete: false, manage_members: false } }
const SAMPLE = { id: 3, sample_code: 'S-0003', sample_type: 'surface_water', status: 'received', collection_date: '2026-02-01', project_id: 7, project: { id: 7, name: PROJECT.name }, sampling_site: { id: 2, site_name: 'Sadarghat', site_code: 'ST-0002' }, can: { update: true, delete: true } }
const RESULT = {
  id: 9, sample_id: 3, sample: { id: 3, sample_code: 'S-0003' }, heavy_metal: { id: 1, symbol: 'Pb', name: 'Lead' }, laboratory: { id: 1, name: 'Main laboratory' }, value_qualifier: null, measured_value: '0.0123', unit: 'mg/L',
  measurement_date: '2026-02-03', measurement_status: 'completed', validation_status: 'pending', can: { update: false, delete: false, sign_off: false, approve: true, flag: true },
}
const open = (path, permissions, routes) => renderApp(`/dashboard/${path}`, makeUser('researcher', permissions), inOrganization(ORG, { 'GET /projects': creatable([PROJECT]), 'GET /metals': page([{ id: 1, symbol: 'Pb', name: 'Lead' }]), 'GET /standards': page([]), 'GET /attachments': page([]), ...routes }))
const calls = (app, key) => app.calls.filter((c) => c.key === key)

describe('numbers', () => {
  test('follow the format and unit of the person, and keep small values', () => {
    expect(fmtNumber('1234567.891', { number_format: 'dot_comma' })).toBe('1.234.567,891')
    expect(fmtNumber('1234567.891', { number_format: 'south_asian' })).toBe('12,34,567.891')
    expect(fmtNumber('0.00000123')).toBe('0.00000123')
    expect(fmtConcentration(0.0123, 'mg/L', { water_unit: 'ug/L' })).toBe('12.3 µg/L')
    expect(fmtConcentration(0.0123, 'mg/L', { water_unit: 'mg/L' })).toBe('0.0123 mg/L')
    expect(fmtConcentration(null, 'mg/L')).toBe('–')
  })

  test('an axis reaches the highest value in round steps', () => {
    expect(ticks(0.034)).toEqual([0, 0.01, 0.02, 0.03, 0.04])
    expect(ticks(100)).toEqual([0, 25, 50, 75, 100])
    expect(ticks(0)).toEqual([0, 1])
  })
})

describe('lists of records', () => {
  test('create, and show the mistakes the API found', async () => {
    const app = await open('projects', ['projects.view'], { 'POST /projects': reply.failure(422, 'Check the form.', { name: ['The name is taken.'] }) })
    await screen.findByRole('link', { name: 'Buriganga 2026' })
    await userEvent.click(screen.getByRole('button', { name: 'New project' }))
    const form = within(screen.getByRole('dialog'))
    await userEvent.type(form.getByLabelText(/^Name/), 'Turag')
    await userEvent.type(form.getByLabelText(/^Description/), 'Sediment')
    await userEvent.click(form.getByRole('button', { name: 'Save' }))
    expect(await form.findByText('The name is taken.')).toBeTruthy()
    const { data, org } = calls(app, 'POST /projects')[0]
    expect(org).toBe('1')
    expect(data).toMatchObject({ name: 'Turag', description: 'Sediment', project_code: null, status: 'planning' })
    expect(data).not.toHaveProperty('organization_id')
  })

  test('offer only what the API allows', async () => {
    await open('projects', ['projects.view'], { 'GET /projects': creatable([PROJECT], false) })
    await screen.findByRole('link', { name: 'Buriganga 2026' })
    expect(screen.queryByRole('button', { name: 'New project' })).toBeNull()
    expect(screen.queryByRole('button', { name: /^(Edit|Archive)/ })).toBeNull()
  })

  test('archive after asking', async () => {
    const app = await open('samples', ['samples.view'], { 'GET /samples': creatable([SAMPLE]), 'DELETE /samples/3': reply.success(null) })
    await userEvent.click(await screen.findByRole('button', { name: 'Archive S-0003' }))
    expect(calls(app, 'DELETE /samples/3')).toHaveLength(0)
    await userEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Archive' }))
    await waitFor(() => expect(calls(app, 'DELETE /samples/3')).toHaveLength(1))
  })

  test('open details with files', async () => {
    const app = await open('samples', ['samples.view'], { 'GET /samples': creatable([SAMPLE]), 'GET /samples/3': reply.success({ ...SAMPLE, transfers: [] }) })
    await userEvent.click(await screen.findByRole('button', { name: 'S-0003' }))
    expect(await within(screen.getByRole('dialog')).findByText('Sadarghat (ST-0002)')).toBeTruthy()
    await waitFor(() => expect(calls(app, 'GET /attachments')[0].params).toEqual({ type: 'sample', id: 3 }))
  })

  test('review a signed off result with a decision', async () => {
    const app = await open('measurements', ['measurements.view'], { 'GET /measurements': creatable([RESULT], false), 'POST /measurements/9/review': reply.success(RESULT) })
    expect(await screen.findByText('0.0123 mg/L')).toBeTruthy()
    expect(screen.queryByRole('button', { name: /^Flag/ })).toBeNull()
    await userEvent.click(screen.getByRole('button', { name: 'Review Pb in S-0003' }))
    const form = within(screen.getByRole('dialog'))
    await userEvent.selectOptions(form.getByLabelText(/^Decision/), 'rejected')
    await userEvent.type(form.getByLabelText(/^Reason/), 'Blank too high')
    await userEvent.click(form.getByRole('button', { name: 'Save review' }))
    await waitFor(() => expect(calls(app, 'POST /measurements/9/review')[0]?.data).toEqual({ decision: 'rejected', reason: 'Blank too high' }))
  })
})

test('nobody opens a research page without its permission', async () => {
  const app = await open('measurements', ['projects.view'], {})
  expect(await screen.findByRole('heading', { name: 'Access denied' })).toBeTruthy()
  expect(calls(app, 'GET /measurements')).toEqual([])
})

test('sample labels carry a barcode, or say why not', async () => {
  await open('samples/labels', ['samples.view', 'samples.print_labels'], { 'GET /samples': page([SAMPLE, { ...SAMPLE, id: 4, sample_code: 'নমুনা-৪' }]) })
  expect(await screen.findByRole('img', { name: 'Barcode S-0003' })).toBeTruthy()
  expect(screen.getByText(/No barcode/)).toBeTruthy()
})

test('a project shows its progress and people', async () => {
  await open('projects/7', ['projects.view', 'projects.view_progress', 'samples.view'], {
    'GET /projects/7': reply.success({ ...PROJECT, can: { update: true, manage_members: true } }), 'GET /projects/7/members': reply.success([{ id: 1, name: 'Rahim Uddin', member_role: 'manager' }]),
    'GET /projects/7/progress': reply.success({ sites: 2, samples: 5, samples_received: 4, results: { pending: 1, signed_off: 2, approved: 6 }, qaqc_open: 1, tasks: { open: 3, done: 1, late: 1 } }),
  })
  expect(await screen.findByRole('heading', { name: 'Buriganga 2026' })).toBeTruthy()
  expect(await screen.findByText('6 approved, 2 to review')).toBeTruthy()
  expect(await screen.findByRole('button', { name: 'Remove Rahim Uddin' })).toBeTruthy()
})

describe('analyses', () => {
  const base = { id: 5, name: 'Lead over time', analysis_code: 'A-0001', project: { name: PROJECT.name }, status: 'completed', description: null, can: { run: true } }
  const analysis = (type, output, parameters) => {
    const version = { version: 1, created_at: '2026-03-01T10:00:00Z', by: 'Rahim Uddin', inputs: 6, output }
    return { 'GET /analyses/5': reply.success({ ...base, analysis_type: type, analysis_parameters: { medium: 'water', metal: 'Pb', ...parameters }, output, version: 1, versions: [version] }) }
  }

  test('a prediction shows its range and its limits', async () => {
    await open('analyses/5', ['analyses.view'], analysis('regression', {
      unit: 'mg/L', inputs: 6, n: 3, points: [{ date: '2026-01-01', value: 0.01, n: 2 }, { date: '2026-01-11', value: 0.02, n: 2 }, { date: '2026-01-21', value: 0.03, n: 2 }], slope_per_day: 0.001, slope_per_year: 0.365, intercept: 0.01, r_squared: 1,
      forecast: [{ date: '2026-02-01', value: 0.041, low: 0.03, high: 0.05 }],
    }))
    expect(await screen.findByRole('img', { name: /Pb over time, µg\/L/ })).toBeTruthy()
    expect(screen.getByText(/Rises by about 365 µg\/L a year/)).toBeTruthy()
    expect(screen.getByText('Prediction with its 95 % range')).toBeTruthy()
    expect(screen.getByRole('cell', { name: '2026-02-01' })).toBeTruthy()
    expect(document.querySelector('svg[role=img]').innerHTML).not.toMatch(/NaN/)
  })

  test('statistics, correlation and hotspots', async () => {
    const metal = (name, mean) => ({ metal: name, n: 3, mean, median: mean, sd: 0, min: mean, max: mean, cv: 0, below_limit: 0 })
    const app = await open('analyses/5', ['analyses.view'], analysis('descriptive_statistics', { unit: 'mg/L', inputs: 6, groups: [{ name: 'Sadarghat', metals: [metal('Pb', 0.02)] }, { name: 'Turag', metals: [metal('Pb', 0.01)] }] }, { group_by: 'site' }))
    expect((await screen.findAllByText('Sadarghat')).length).toBeGreaterThan(1)
    expect(app.calls.some((c) => c.key === 'GET /analyses/5')).toBe(true)
  })

  test('a correlation is written in every cell', async () => {
    await open('analyses/5', ['analyses.view'], analysis('correlation', { unit: 'mg/L', inputs: 6, metals: ['Cd', 'Pb'], pairs: [{ a: 'Cd', b: 'Pb', r: -0.456, n: 5 }] }))
    expect(await screen.findAllByText('-0.46')).toHaveLength(2)
  })
})

test('the map says when a site is above the reference', async () => {
  await open('gis', ['gis.view'], { 'GET /gis': reply.success({ unit: 'mg/L', reference: { name: 'WHO', value: 0.01 }, sites: [{ site_id: 2, site: 'Sadarghat', project: PROJECT.name, latitude: 23.7, longitude: 90.4, n: 3, mean: 0.025, max: 0.03, last_date: '2026-02-01', ratio: 2.5 }] }) })
  expect(await screen.findByText('More than twice')).toBeTruthy()
  expect(screen.getByRole('cell', { name: '2.5' })).toBeTruthy()
  expect(screen.queryByRole('button', { name: 'Find hotspots' })).toBeNull()
})

test('a paper is saved as a citation of a project', async () => {
  const app = await open('papers?query=lead', ['ai.documents.search', 'citations.manage'], {
    'GET /papers': reply.success([{ title: 'Lead in rivers', year: 2020, cited_by: 12, authors: 'A. Author', journal: 'Water', doi: '10.1/x' }]), 'POST /citations': reply.success({ id: 1 }),
  })
  await userEvent.click(await screen.findByRole('button', { name: 'Save as citation: Lead in rivers' }))
  const form = within(screen.getByRole('dialog'))
  await form.findByRole('option', { name: 'Buriganga 2026' })
  await userEvent.selectOptions(form.getByLabelText('Project'), '7')
  await userEvent.click(form.getByRole('button', { name: 'Save' }))
  await waitFor(() => expect(calls(app, 'POST /citations')[0]?.data).toMatchObject({ project_id: 7, title: 'Lead in rivers', publication_year: 2020, doi: '10.1/x' }))
})

test('a report shows its numbers in the chosen unit', async () => {
  await open('reports/4', ['reports.view'], {
    'GET /reports/4': reply.success({
      id: 4, title: 'Year report', report_code: 'R-0001', report_type: 'research_report', status: 'draft', description: null, creator: { id: 1, name: 'Rahim Uddin' }, can: { submit: true, export: true },
      content: {
        project: { name: PROJECT.name, code: 'P-0001', description: 'Metals', objectives: null, start_date: '2026-01-01', end_date: null }, generated_at: '2026-03-01T10:00:00Z', counts: { sites: 1, samples: 2, results: 3 }, references: { water: 'WHO', solid: null },
        metals: [{ medium: 'water', metal: 'Pb', unit: 'mg/L', n: 3, mean: 0.02, median: 0.02, sd: 0, min: 0.01, max: 0.03, cv: 0, reference: 0.01, above: 2 }], sites: [], indices: [], quality: { pass: 2 }, citations: [], method: 'Approved results only.',
      },
    }),
  })
  expect(await screen.findByText('Mean (µg/L)')).toBeTruthy()
  expect(screen.getByRole('button', { name: 'Submit Year report' })).toBeTruthy()
  expect(screen.queryByRole('button', { name: 'Review Year report' })).toBeNull()
})

test.each([
  ['reviews', ['measurements.approve', 'reports.approve'], 'Reviews'], ['anomalies', ['anomalies.review'], 'Unusual results'], ['notifications', ['notifications.update_preferences'], 'Notifications'], ['indices', ['indices.view', 'analyses.view'], 'Pollution indices'],
  ['compare', ['analyses.compare'], 'Compare data'], ['predictions', ['ai.predictions.run'], 'Predictions'], ['analyses', ['analyses.view', 'analyses.run'], 'Analyses'], ['standards', ['standards.view'], 'Standards'], ['laboratories', ['laboratories.view'], 'Laboratories'],
  ['sampling-sites', ['sampling_sites.view'], 'Sampling sites'], ['qaqc', ['qaqc.view'], 'QA/QC'], ['research-notes', ['research_notes.view'], 'Research notes'], ['citations', ['citations.manage'], 'Citations'], ['datasets', ['datasets.view'], 'Datasets'],
  ['reports', ['reports.view'], 'Reports'], ['tasks', ['projects.view'], 'Tasks'], ['ai', ['ai.assistant.use'], 'AI assistant'], ['request-role', ['role_requests.create'], 'Request a higher role'],
])('/dashboard/%s opens without data', async (path, permissions, title) => {
  await open(path, permissions, {
    'GET /anomalies': reply.success([]), 'GET /auth/notification-preferences': reply.success({ muted: [], kinds: [{ kind: 'task_assigned', label: 'A task was assigned to me' }] }), 'GET /compare': reply.success({ unit: 'mg/L', groups: [] }),
    ...Object.fromEntries(['index-results', 'analyses', 'laboratories', 'sampling-sites', 'qaqc-records', 'research-notes', 'citations', 'datasets', 'reports', 'tasks'].map((m) => [`GET /${m}`, creatable([])])),
  })
  expect(await screen.findByRole('heading', { level: 1, name: title })).toBeTruthy()
  await waitFor(() => expect(screen.queryByText('Loading…')).toBeNull())
  expect(screen.queryByText('This could not be loaded')).toBeNull()
})
