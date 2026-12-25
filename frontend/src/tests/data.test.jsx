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
const standard = (id, name, extra) => ({ id, name, issuing_authority: 'WHO', country: null, standard_type: 'drinking_water', standard_type_label: 'Drinking Water', publication_year: 2022, version: null, description: 'Text.', reference_document: `${name} document`, status: 'active', limits: [], ...extra })
const WHO = standard(1, 'WHO water', { limits: [limit(1, LEAD, 'water', '0.0100000000', 'mg/L'), limit(2, CHROMIUM, 'water', '0.0500000000', 'mg/L', { notes: 'Total chromium' })] })
const SHALE = standard(2, 'Average shale', { standard_type: 'geochemical_background', limits: [limit(3, LEAD, 'solid', '20.0000000000', 'mg/kg'), limit(4, ZINC, 'solid', '95.0000000000', 'mg/kg')] })
const BD = standard(4, 'Rules 2023', { issuing_authority: 'Department of Environment', country: 'BD', reference_document: 'Gazette 2023. https://example.test/gazette.pdf', limits: [limit(6, LEAD, 'water', '0.0100000000', 'mg/L'), limit(7, ZINC, 'water', '1.0000000000', 'mg/L', { minimum_value: '0.3000000000', maximum_value: '1.0000000000' })] })
const EU = standard(5, 'Directive', { issuing_authority: 'European Union', country: 'EU', limits: [limit(8, LEAD, 'water', '5.0000000000', 'ug/L')] })
const FARM = standard(6, 'Farm water', { issuing_authority: 'FAO', standard_type: 'water_quality', limits: [limit(9, ZINC, 'water', '2.0000000000', 'mg/L')] })
const OLD = standard(3, 'Old rules', { status: 'superseded', limits: [limit(5, ZINC, 'water', '7.0000000000', 'mg/L')] })

const API = { 'GET /metals': reply.success([CHROMIUM, LEAD, ZINC]), 'GET /standards': reply.success([EU, WHO, SHALE, FARM, OLD, BD]) }
const row = async (name) => (await screen.findByRole('rowheader', { name: new RegExp(name) })).closest('tr')

describe('data page', () => {
  test('compares drinking water limits in one unit, Bangladesh first', async () => {
    await renderApp('/data', null, API)
    const cells = within(await row('Lead')).getAllByRole('cell').map((c) => c.textContent)
    expect(cells).toEqual(['0.01', '0.01', '0.005'])
    const heads = screen.getAllByRole('columnheader').map((h) => h.textContent)
    expect(heads[1]).toMatch(/^Bangladesh/)
    expect(heads[2]).toMatch(/^WHO/)
    expect(heads[3]).toMatch(/^European Union/)
    expect((await row('Chromium')).textContent).toMatch(/0\.05.*Total chromium/)
    const zinc = within(await row('Zinc')).getAllByRole('cell')
    expect(zinc[0].textContent).toBe('0.3 – 1')
    expect(zinc[1].textContent).toMatch(/no limit/i)
  })

  test('switches to river and farm water, and to soil and sediment', async () => {
    await renderApp('/data', null, API)
    await row('Lead')
    await userEvent.click(screen.getByRole('button', { name: /rivers & farming/i }))
    expect(within(await row('Zinc')).getAllByRole('cell').map((c) => c.textContent)).toEqual(['2'])
    await userEvent.click(screen.getByRole('button', { name: /soil & sediment/i }))
    expect(within(await row('Zinc')).getAllByRole('cell').map((c) => c.textContent)).toEqual(['95'])
  })

  test('has the survey results with links, and no page intro', async () => {
    await renderApp('/data', null, API)
    await row('Lead')
    expect(screen.getByRole('heading', { level: 1 }).textContent).toBe('Metals and their limits')
    expect(screen.queryByText(/heavy metal data/i)).toBeNull()
    const surveys = screen.getByRole('region', { name: /what surveys found/i })
    expect(surveys.textContent).toMatch(/10\.7%/)
    for (const link of within(surveys).getAllByRole('link')) expect(link.getAttribute('href')).toMatch(/^https:/)
  })

  test('names the standards in use with their source, and leaves out replaced ones', async () => {
    await renderApp('/data', null, API)
    const card = (await screen.findByRole('heading', { name: 'WHO water' })).closest('li')
    expect(card.textContent).toMatch(/2 limits/)
    expect(card.textContent).toMatch(/WHO water document/)
    expect(screen.getByRole('heading', { name: 'Average shale' }).closest('li').textContent).toMatch(/2 values/)
    expect(screen.queryByText(/Old rules/)).toBeNull()
    expect((await row('Zinc')).textContent).not.toMatch(/7/)
    const rules = screen.getByRole('heading', { name: 'Rules 2023' }).closest('li')
    expect(within(rules).getByRole('link', { name: /source/i }).getAttribute('href')).toBe('https://example.test/gazette.pdf')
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
