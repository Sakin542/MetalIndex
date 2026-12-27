import { describe, expect, test } from 'vitest'
import { render, screen, waitFor, within } from '@testing-library/react'
import { DataTable } from '../components/dashboard/ui.jsx'
import { inOrganization, makeOrganization, makeUser, page, renderApp, reply } from './app.jsx'

describe('tables on a phone', () => {
  const table = (rows) => (
    <DataTable>
      <thead><tr><th>Name</th><th>Role</th></tr></thead>
      <tbody>{rows.map(([name, role]) => <tr key={name}><td>{name}</td><td>{role}</td></tr>)}</tbody>
    </DataTable>
  )

  test('every value knows its column name, also after the rows change', () => {
    const { rerender } = render(table([['Rahim', 'Owner']]))
    expect(screen.getByText('Owner').dataset.label).toBe('Role')
    rerender(table([['Lamia', 'Member']]))
    expect(screen.getByText('Member').dataset.label).toBe('Role')
  })

  test('a message over all columns gets no label', () => {
    render(<DataTable><thead><tr><th>Name</th><th>Role</th></tr></thead><tbody><tr><td colSpan={2}>Nothing here</td></tr></tbody></DataTable>)
    expect(screen.getByText('Nothing here').dataset.label).toBeUndefined()
  })
})

describe('charts of the dashboard', () => {
  const overview = {
    months: Array.from({ length: 12 }, (_, i) => ({ month: `2026-${String(i + 1).padStart(2, '0')}`, samples: i === 8 ? 7 : 0, results: i === 8 ? 28 : 0 })),
    results: { sign_off: 3, review: 5, approved: 40, flagged: 1, rejected: 0 },
    samples: { collected: 1, in_transit: 2, received: 4, in_analysis: 6, analyzed: 9, rejected: 0, archived: 0 },
    metals: { medium: 'water', unit: 'mg/L', reference: 'WHO', rows: [{ metal: 'Pb', n: 20, mean: 0.02, limit: 0.01, ratio: 2, above: 12 }, { metal: 'Cd', n: 20, mean: 0.001, limit: 0.003, ratio: 0.33, above: 0 }] },
    projects: [{ id: 4, name: 'River study', status: 'active', samples: 10, results: 40, approved: 30 }],
  }
  const open = (role, permissions, data = overview) => renderApp('/dashboard', makeUser(role, ['projects.view', 'samples.view', 'measurements.view', 'unapproved_data.view', ...permissions]), inOrganization(makeOrganization(1, 'River', 'member'), { 'GET /research/overview': reply.success(data) }))
  const box = async (title) => (await screen.findByRole('heading', { name: title })).closest('section')

  test('shows months, states of results, metals and projects', async () => {
    await open('researcher', [])
    expect(within(await within(await box('Samples and results by month')).findByRole('table')).getByRole('row', { name: 'September 2026 7 28' })).toBeTruthy()
    expect(within(await box('State of the results')).getByRole('link', { name: /In review 5/ }).getAttribute('href')).toBe('/dashboard/measurements?validation_status=pending&measurement_status=completed')
    expect((await box('Metals compared with their limit')).textContent).toMatch(/Pb2 × 12 of 20 aboveCd0.33 × 0 of 20 above/)
    expect((await box('Projects')).textContent).toMatch(/River study10 samples, 40 results.*75 %/)
  })

  test.each(['researcher', 'lab_analyst', 'viewer', 'project_manager', 'admin'])('shows the sampling sites on a map to a %s', async (role) => {
    const site = { id: 5, site_code: 'MI-2026-001-S001', site_name: 'North bank', site_type: 'river', type_description: null, latitude: 23.7, longitude: 90.37 }
    const user = makeUser(role, ['projects.view', 'sampling_sites.view'])
    await renderApp('/dashboard', user, inOrganization(makeOrganization(1, 'River', 'member'), { 'GET /sites/points': page([site]) }))
    const section = await box('Map of the sampling sites')
    await within(section).findByRole('application')
    await waitFor(() => expect(section.querySelectorAll('path[fill="#1d6fa8"]').length).toBe(1))
    expect(within(section).getByRole('button', { name: 'Map tools' })).toBeTruthy()
  })

  test('shows the map without sites to someone who is not in an organization', async () => {
    const app = await renderApp('/dashboard', makeUser('researcher', ['sampling_sites.view']))
    await within(await box('Map of the sampling sites')).findByRole('application')
    expect(app.calls.some((c) => c.key === 'GET /sites/points')).toBe(false)
  })

  test('starts with the way of the samples for a lab analyst', async () => {
    await open('lab_analyst', [])
    expect((await screen.findByRole('link', { name: /In analysis ?6/ })).getAttribute('href')).toBe('/dashboard/samples?status=in_analysis')
  })

  test('leaves out what the role may not see', async () => {
    await open('viewer', [], { ...overview, results: null, samples: null })
    await screen.findByText('River study')
    expect(screen.queryByRole('heading', { name: 'State of the results' })).toBeNull()
  })
})
