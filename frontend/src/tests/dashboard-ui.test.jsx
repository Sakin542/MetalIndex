import { describe, expect, test } from 'vitest'
import { render, screen } from '@testing-library/react'
import { DataTable } from '../components/dashboard/ui.jsx'
import { makeUser, renderApp, reply } from './app.jsx'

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

describe('what your role includes', () => {
  const permission = (name, available = false) => ({ slug: name, name, description: '', is_available: available })
  const groups = [
    { key: 'reference_data', label: 'Reference data', permissions: [permission('View standards', true)] },
    { key: 'sampling', label: 'Sampling', permissions: ['One', 'Two', 'Three', 'Four', 'Five'].map((n) => permission(n)) },
  ]

  test('separates what works now from what comes later', async () => {
    await renderApp('/dashboard', makeUser('researcher', []), { 'GET /auth/access': reply.success({ groups }) })
    const now = (await screen.findByRole('heading', { name: 'Available now' })).parentElement
    expect(now.textContent).toMatch(/Reference data.*View standards/)
    expect(now.textContent).not.toMatch(/Sampling/)
    expect(screen.getByRole('heading', { name: 'Coming later' }).parentElement.textContent).toMatch(/SamplingOne, Two, Three, Four, Five/)
  })
})
