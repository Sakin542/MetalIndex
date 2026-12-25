import { describe, expect, test } from 'vitest'
import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderApp, reply } from './app.jsx'

const limit = (id, metal, medium, value, unit, extra = {}) => ({
  id, metal, heavy_metal_id: metal.id, environmental_medium: medium, limit_value: value, minimum_value: null, maximum_value: null, unit, notes: null, ...extra,
})
const LEAD = { id: 1, symbol: 'Pb', name: 'Lead', atomic_number: 82, chemical_group: 'Post-transition metal' }
const CHROMIUM = { id: 3, symbol: 'Cr', name: 'Chromium', atomic_number: 24, chemical_group: 'Transition metal' }
const ZINC = { id: 8, symbol: 'Zn', name: 'Zinc', atomic_number: 30, chemical_group: 'Transition metal' }
const standard = (id, name, extra) => ({ id, name, issuing_authority: 'WHO', standard_type_label: 'Drinking Water', publication_year: 2022, version: null, description: 'Text.', reference_document: `${name} document`, status: 'active', limits: [], ...extra })
const WHO = standard(1, 'WHO water', { limits: [limit(1, LEAD, 'water', '0.0100000000', 'mg/L'), limit(2, CHROMIUM, 'water', '0.0500000000', 'mg/L', { notes: 'Total chromium' })] })
const SHALE = standard(2, 'Average shale', { limits: [limit(3, LEAD, 'solid', '20.0000000000', 'mg/kg'), limit(4, ZINC, 'solid', '95.0000000000', 'mg/kg')] })
const OLD = standard(3, 'Old rules', { status: 'superseded', limits: [limit(5, ZINC, 'water', '7.0000000000', 'mg/L')] })

const API = { 'GET /metals': reply.success([CHROMIUM, LEAD, ZINC]), 'GET /standards': reply.success([WHO, SHALE, OLD]) }
const row = async (name) => (await screen.findByRole('rowheader', { name: new RegExp(name) })).closest('tr')

describe('data page', () => {
  test('lists every metal with its limits, units and notes', async () => {
    await renderApp('/data', null, API)
    expect((await row('Lead')).textContent).toMatch(/0\.01 mg\/L.*20 mg\/kg/)
    expect((await row('Chromium')).textContent).toMatch(/0\.05 mg\/L.*Total chromium/)
    expect((await row('Zinc')).textContent).toMatch(/No limit stored.*95 mg\/kg/)
  })

  test('names the standards in use with their source, and leaves out replaced ones', async () => {
    await renderApp('/data', null, API)
    const card = (await screen.findByRole('heading', { name: 'WHO water' })).closest('li')
    expect(card.textContent).toMatch(/2 limits/)
    expect(card.textContent).toMatch(/WHO water document/)
    expect(screen.queryByText(/Old rules/)).toBeNull()
    expect((await row('Zinc')).textContent).not.toMatch(/7 mg\/L/)
  })

  test('says so when the data cannot be loaded, and can try again', async () => {
    const app = await renderApp('/data', null, { ...API, 'GET /standards': reply.failure(503, 'The service is unavailable.') })
    expect((await screen.findByRole('alert')).textContent).toMatch(/service is unavailable/i)
    app.on('GET /standards', API['GET /standards'])
    await userEvent.click(screen.getByRole('button', { name: /try again/i }))
    expect(await row('Lead')).toBeTruthy()
  })
})

describe('navigation', () => {
  test('Data opens its page and Projects is now How it works', async () => {
    await renderApp('/data', null, API)
    const nav = screen.getByRole('navigation', { name: 'Main' })
    const data = within(nav).getAllByRole('link', { name: 'Data' })[0]
    expect(data.getAttribute('href')).toBe('/data')
    expect(data.getAttribute('aria-current')).toBe('page')
    expect(screen.queryByRole('link', { name: 'Projects' })).toBeNull()
    for (const link of screen.getAllByRole('link', { name: 'How it works' })) expect(link.getAttribute('href')).toBe('/#how-it-works')
  })

  test('How it works leads to the section on the home page', async () => {
    await renderApp('/', null)
    expect(document.getElementById('how-it-works')).toBeTruthy()
  })
})
