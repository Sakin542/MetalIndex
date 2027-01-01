import { describe, expect, test, vi } from 'vitest'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { renderApp, reply } from './app.jsx'
import { dayBefore } from '../lib/recentPictures.js'
import { areaKm2, distanceKm, formatArea, formatCoords, formatDistance, findLimit, formatValue, legendFor, placeName } from '../lib/geo.js'

const limit = (medium, value, unit, standard) => ({ id: value, environmental_medium: medium, environmental_medium_label: medium, limit_value: value, unit, exposure_basis: 'Guideline value', standard: { id: 1, standard_type: 'drinking_water', name: standard } })
const LEAD = { id: 1, symbol: 'Pb', name: 'Lead', standard_limits: [limit('water', '0.0100000000', 'mg/L', 'WHO water'), limit('solid', '20.0000000000', 'mg/kg', 'Average shale')] }
const ZINC = { id: 8, symbol: 'Zn', name: 'Zinc', standard_limits: [limit('solid', '95.0000000000', 'mg/kg', 'Average shale')] }
const ROUTES = {
  'GET /metals': reply.success([{ id: 1, symbol: 'Pb', name: 'Lead' }, { id: 8, symbol: 'Zn', name: 'Zinc' }]),
  'GET /metals/1': reply.success(LEAD),
  'GET /metals/8': reply.success(ZINC),
}
const openMap = async (routes = ROUTES) => {
  const app = await renderApp('/map', null, routes)
  await screen.findByRole('heading', { name: 'Map of Bangladesh' }, { timeout: 5000 })
  return app
}

describe('map calculations', () => {
  test('distance follows the surface of the earth', () => {
    // One degree of latitude is about 111.2 km.
    expect(distanceKm([{ lat: 23, lng: 90 }, { lat: 24, lng: 90 }])).toBeCloseTo(111.19, 1)
    expect(distanceKm([{ lat: 23, lng: 90 }, { lat: 24, lng: 90 }, { lat: 23, lng: 90 }])).toBeCloseTo(222.39, 1)
    expect(distanceKm([{ lat: 23, lng: 90 }])).toBe(0)
  })

  test('area does not depend on the drawing direction', () => {
    const square = [{ lat: 0, lng: 0 }, { lat: 0, lng: 1 }, { lat: 1, lng: 1 }, { lat: 1, lng: 0 }]
    expect(areaKm2(square)).toBeCloseTo(12364, -1)
    expect(areaKm2([...square].reverse())).toBeCloseTo(areaKm2(square), 6)
    expect(areaKm2(square.slice(0, 2))).toBe(0)
  })

  test('finds the area that contains a point, holes excluded', () => {
    const ring = (a, b) => [[a, a], [b, a], [b, b], [a, b], [a, a]]
    const features = [
      { properties: { name: 'With hole' }, geometry: { type: 'Polygon', coordinates: [ring(0, 10), ring(4, 6)] } },
      { properties: { name: 'Two parts' }, geometry: { type: 'MultiPolygon', coordinates: [[ring(4, 6)], [ring(20, 21)]] } },
    ]
    expect(placeName(features, { lat: 1, lng: 1 })).toBe('With hole')
    expect(placeName(features, { lat: 5, lng: 5 })).toBe('Two parts')
    expect(placeName(features, { lat: 20.5, lng: 20.5 })).toBe('Two parts')
    expect(placeName(features, { lat: 50, lng: 50 })).toBeNull()
  })

  test('formats values for people', () => {
    expect(formatDistance(0.4567)).toBe('457 m')
    expect(formatDistance(12.345)).toBe('12.35 km')
    expect(formatArea(0.05)).toBe('5 ha')
    expect(formatArea(78.5398)).toBe('78.54 km²')
    expect(formatCoords({ lat: 23.7809123, lng: 90.2793 })).toBe('23.78091, 90.27930')
    expect(formatValue('0.0100000000')).toBe('0.01')
    expect(formatValue('47200.0000000000')).toBe('47,200')
  })

  test('the drinking water limit is never an irrigation limit; WHO comes first, then Bangladesh', () => {
    const water = (value, standard) => ({ environmental_medium: 'water', limit_value: value, unit: 'mg/L', standard })
    const farm = water('5', { standard_type: 'water_quality', issuing_authority: 'FAO', country: null })
    const bd = water('0.05', { standard_type: 'drinking_water', issuing_authority: 'DoE', country: 'BD' })
    const who = water('0.01', { standard_type: 'drinking_water', issuing_authority: 'WHO', country: null })
    expect(findLimit([farm], 'water')).toBeNull()
    expect(findLimit([farm, bd], 'water')).toBe(bd)
    expect(findLimit([farm, bd, who], 'water')).toBe(who)
  })

  test('soil is compared with average shale, whatever else is stored', () => {
    const solid = (value, issuing_authority) => ({ environmental_medium: 'solid', limit_value: value, unit: 'mg/kg', standard: { standard_type: 'geochemical_background', issuing_authority } })
    const crust = solid('17', 'Rudnick & Gao (2003)')
    const shale = solid('20', 'Turekian & Wedepohl (1961)')
    expect(findLimit([crust, shale], 'solid')).toBe(shale)
    expect(findLimit([crust], 'solid')).toBe(crust)
  })

  test('legend classes come from the limits of the metal', () => {
    const legend = legendFor(LEAD.standard_limits)
    expect(legend.water.map((c) => [c.label, c.range])).toEqual([['Within the limit', 'up to 0.01'], ['Above the limit', 'over 0.01']])
    expect(legend.solid.map((c) => [c.label, c.range])).toEqual([['Low', 'under 20'], ['Moderate', '20 – 60'], ['Considerable', '60 – 120'], ['Very high', '120 or more']])
    expect(legendFor(ZINC.standard_limits).water).toBeNull()
  })
})

describe('map page', () => {
  test('the navbar opens the map page', async () => {
    await renderApp('/', null, ROUTES)
    const nav = await screen.findByRole('navigation', { name: 'Main' })
    await userEvent.click(within(nav).getByRole('link', { name: 'Map' }))
    await screen.findByRole('heading', { name: 'Map of Bangladesh' }, { timeout: 5000 })
    expect(window.location.pathname).toBe('/map')
    expect(within(nav).getByRole('link', { name: 'Map' }).getAttribute('aria-current')).toBe('page')
  })

  test('the map offers only active metals', async () => {
    const api = await openMap()
    await userEvent.click(screen.getByRole('tab', { name: 'Limits' }))
    await screen.findByRole('button', { name: 'Pb Lead' })
    expect(api.calls.find((c) => c.key === 'GET /metals').params.state).toBe('active')
  })

  test('the home page shows the metals instead of the map', async () => {
    await renderApp('/', null)
    expect(await screen.findByRole('heading', { name: /know your metals/i })).toBeTruthy()
    expect(document.querySelector('.leaflet-container')).toBeNull()
    expect(screen.getByRole('link', { name: /open the map/i }).getAttribute('href')).toBe('/map')
  })

  test('districts can be chosen without a mouse', async () => {
    await openMap()
    const picker = screen.getByRole('combobox', { name: /district/i })
    expect(within(picker).getAllByRole('option')).toHaveLength(65)
    expect(within(picker).getAllByRole('group')).toHaveLength(8)
    await userEvent.selectOptions(picker, 'Dhaka')
    expect(screen.getByRole('status').textContent).toMatch(/Dhaka district.*Dhaka Division/)
  })

  test('shows limits and legend of the chosen metal, also when there is no water limit', async () => {
    await openMap()
    await userEvent.click(screen.getByRole('tab', { name: 'Limits' }))
    expect(await screen.findByText('WHO water')).toBeTruthy()
    await userEvent.click(screen.getByRole('button', { name: 'Zn Zinc' }))
    expect(await screen.findByText(/no drinking-water limit/i)).toBeTruthy()
    expect(screen.queryByText('WHO water')).toBeNull()
  })

  test('explains when the limits cannot be loaded', async () => {
    await openMap({ 'GET /metals': reply.failure(503, 'The service is unavailable.') })
    await userEvent.click(screen.getByRole('tab', { name: 'Limits' }))
    expect(await screen.findByText(/the service is unavailable/i)).toBeTruthy()
    expect(screen.getByRole('button', { name: /try again/i })).toBeTruthy()
  })

  test('search asks only on submit and lists the places', async () => {
    const app = await openMap({ ...ROUTES, 'GET /map/places': reply.success([{ name: 'Savar', detail: 'Savar, Dhaka, Bangladesh', latitude: 23.85, longitude: 90.26, bounds: [90.1, 23.7, 90.4, 23.9] }]) })
    const asked = () => app.calls.filter((c) => c.key === 'GET /map/places')
    await userEvent.type(screen.getByRole('searchbox', { name: /search/i }), 'Savar')
    expect(asked()).toHaveLength(0)
    await userEvent.keyboard('{Enter}')
    await userEvent.click(await screen.findByRole('button', { name: /Savar, Dhaka/ }))
    expect(asked().map((c) => c.params)).toEqual([{ q: 'Savar' }])
    expect(screen.getByRole('status').textContent).toMatch(/23\.85000, 90\.26000/)

    app.on('GET /map/places', reply.success([]))
    await userEvent.type(screen.getByRole('searchbox', { name: /search/i }), 'zzz{Enter}')
    expect(await screen.findByText(/no place found/i)).toBeTruthy()
    app.on('GET /map/places', reply.failure(503, 'The place search does not answer.'))
    await userEvent.keyboard('{Enter}')
    expect(await screen.findByText('The place search does not answer.')).toBeTruthy()
  })

  test('the side panels describe the map and show known places on it', async () => {
    await openMap()
    const facts = screen.getByRole('complementary', { name: /at a glance/i })
    expect(facts.textContent).toMatch(/districts\s*64/i)
    const places = screen.getByRole('complementary', { name: /places to know/i })
    expect(places.textContent).toMatch(/not MetalIndex measurements/i)
    await userEvent.click(within(places).getByRole('button', { name: /Hazaribagh/ }))
    expect(screen.getByRole('status').textContent).toMatch(/Hazaribagh.*Dhaka district/)
  })

  test('the credits open with a button, and the street map has the address OpenStreetMap asks for', async () => {
    await openMap()
    expect(document.querySelector('.leaflet-control-attribution').textContent).toMatch(/OpenStreetMap.*geoBoundaries/)
    const button = screen.getByRole('button', { name: 'Map credits' })
    const credits = document.querySelector('.leaflet-control-attribution')
    expect([credits.hidden, button.getAttribute('aria-expanded')]).toEqual([true, 'false'])
    await userEvent.click(button)
    expect([credits.hidden, button.getAttribute('aria-expanded')]).toEqual([false, 'true'])
    expect([...document.querySelectorAll('img.leaflet-tile')].every((t) => t.src.startsWith('https://tile.openstreetmap.org/'))).toBe(true)
  })

  test('measures by adding the centre of the map', async () => {
    await openMap()
    await userEvent.click(screen.getByRole('tab', { name: 'Measure' }))
    await userEvent.click(screen.getByRole('button', { name: 'Circle' }))
    await userEvent.click(screen.getByRole('button', { name: /add centre of map/i }))
    await waitFor(() => expect(screen.getByText('78.54 km²')).toBeTruthy())
    // Leaflet keeps its own classes on the element; a re-render must not remove them.
    expect(screen.getByRole('application').classList.contains('leaflet-container')).toBe(true)
    await userEvent.click(screen.getByRole('button', { name: 'Clear' }))
    expect(screen.queryByText('78.54 km²')).toBeNull()
  })
})

test('the newest satellite photo can be shown on the public map', async () => {
  const fetchMock = vi.fn(async (url) => ({ ok: true, blob: async () => ({ size: url.includes(`time=${dayBefore(4)}`) ? 826 : 75 }) }))
  vi.stubGlobal('fetch', fetchMock)
  try {
    await openMap()
    if (!screen.queryByRole('radio', { name: 'Latest' })) await userEvent.click(screen.getByRole('button', { name: /Map tools/ }))
    expect(fetchMock).not.toHaveBeenCalled()
    await userEvent.click(screen.getByRole('radio', { name: 'Latest' }))
    expect(await screen.findByText(/^Photo of /)).toBeTruthy()
    const tiles = () => [...document.querySelectorAll('img.leaflet-tile')].map((t) => t.src)
    expect(tiles().some((url) => url.includes(`time=${dayBefore(4)}`))).toBe(true)
    expect(document.querySelector('.leaflet-control-attribution').textContent).toContain('NASA')
    await userEvent.click(screen.getByRole('radio', { name: 'Street' }))
    expect(screen.queryByText(/^Photo of /)).toBeNull()
    expect(tiles().every((url) => url.includes('openstreetmap.org'))).toBe(true)
  } finally {
    vi.unstubAllGlobals()
  }
})
