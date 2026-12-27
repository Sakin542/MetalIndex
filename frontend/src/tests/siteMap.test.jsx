import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import SiteMap from '../components/dashboard/SiteMap.jsx'
import { api } from '../lib/api.js'
import { dayBefore } from '../lib/recentPictures.js'

const POINTS = [{ id: 1, name: 'North bank', lat: 23.7, lng: 90.37 }]
const tiles = () => [...document.querySelectorAll('img.leaflet-tile')].map((t) => t.src)
const press = (name) => userEvent.click(screen.getByRole('button', { name }))
const choose = async (name) => {
  if (!screen.queryByRole('radio', { name })) await press('Map tools')
  await userEvent.click(screen.getByRole('radio', { name }))
}
const lines = (color) => document.querySelectorAll(`path[stroke="${color}"]`).length
// NASA sends a small transparent picture for a place that was not photographed on that day, and 404 for a day that is not ready.
const answer = (days) => vi.fn(async (url) => {
  const hit = days.some((d) => url.includes(`/${dayBefore(d)}/`))
  if (url.includes(`/${dayBefore(0)}/`)) return { ok: false, blob: async () => ({ size: 5000 }) }
  return { ok: true, blob: async () => ({ size: hit ? 90000 : 334 }) }
})

beforeEach(() => vi.stubGlobal('fetch', answer([4, 9])))
afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
})

describe('SiteMap background', () => {
  it('asks for satellite pictures only after they are chosen, and goes back', async () => {
    render(<SiteMap points={POINTS} />)
    expect(tiles().length).toBeGreaterThan(0)
    expect(tiles().every((url) => url.includes('openstreetmap.org'))).toBe(true)

    await choose('Satellite')
    expect(screen.getByRole('radio', { name: 'Satellite' }).checked).toBe(true)
    expect(tiles().every((url) => url.includes('World_Imagery'))).toBe(true)
    await press('Map credits')
    expect(screen.getByText(/Imagery: Esri/)).toBeTruthy()

    await choose('Street')
    expect(tiles().every((url) => url.includes('openstreetmap.org'))).toBe(true)
    expect(fetch).not.toHaveBeenCalled()
  })

  it('shows the newest picture with its day, and older and newer ones', async () => {
    render(<SiteMap points={POINTS} />)
    await choose('Latest')
    const day = (d) => new Date(`${dayBefore(d)}T00:00:00Z`).toLocaleDateString('en-GB', { timeZone: 'UTC' })
    expect(await screen.findByText(`Photo of ${day(4)}`)).toBeTruthy()
    expect(tiles().some((url) => url.includes('gibs.earthdata.nasa.gov') && url.includes(`/${dayBefore(4)}/`))).toBe(true)
    expect(screen.getByRole('button', { name: 'Newer photo' }).disabled).toBe(true)

    await press('Older photo')
    expect(await screen.findByText(`Photo of ${day(9)}`)).toBeTruthy()
    await press('Newer photo')
    expect(await screen.findByText(`Photo of ${day(4)}`)).toBeTruthy()
    await press('Older photo')
    await screen.findByText(`Photo of ${day(9)}`)
    await press('Older photo')
    expect(await screen.findByText('No older photo in the last 30 days.')).toBeTruthy()
  })

  it('says when there is no picture or no connection', async () => {
    vi.stubGlobal('fetch', answer([]))
    render(<SiteMap points={POINTS} />)
    await choose('Latest')
    expect(await screen.findByText('No photo of this place in the last 30 days.')).toBeTruthy()
    vi.stubGlobal('fetch', vi.fn(async () => { throw new TypeError('offline') }))
    await choose('Street')
    await choose('Latest')
    expect(await screen.findByText('The photos cannot be loaded now.')).toBeTruthy()
  })
})

describe('SiteMap tools', () => {
  it('shows borders and rivers under the sites, and can hide them', async () => {
    render(<SiteMap points={POINTS} />)
    await waitFor(() => expect(lines('#0f3445')).toBe(8))
    expect(lines('#3b7023')).toBe(64)
    expect(lines('#1a68c0')).toBeGreaterThan(5)
    await press('Map tools')
    await userEvent.click(screen.getByRole('checkbox', { name: 'Main rivers' }))
    expect(lines('#1a68c0')).toBe(0)
    expect(lines('#0f3445')).toBe(8)
    await press('Map tools')
    expect(screen.queryByRole('checkbox', { name: 'Main rivers' })).toBeNull()
  })

  it('goes to the place of the person only when asked, without choosing it as the site', async () => {
    const getCurrentPosition = vi.fn((found) => found({ coords: { latitude: 24.37, longitude: 88.6, accuracy: 20 }, timestamp: 1 }))
    vi.stubGlobal('navigator', Object.assign(Object.create(navigator), { geolocation: { getCurrentPosition } }))
    const onPick = vi.fn()
    render(<SiteMap points={POINTS} onPick={onPick} />)
    expect(getCurrentPosition).not.toHaveBeenCalled()
    await press('Go to my location')
    expect(getCurrentPosition).toHaveBeenCalledTimes(1)
    expect(document.querySelectorAll('path[fill="#f26b3a"]').length).toBe(1)
    expect(onPick).not.toHaveBeenCalled()
  })

  it('says when the browser refuses the location', async () => {
    vi.stubGlobal('navigator', Object.assign(Object.create(navigator), { geolocation: { getCurrentPosition: (_, failed) => failed({ code: 1, message: 'denied' }) } }))
    render(<SiteMap points={POINTS} />)
    await press('Go to my location')
    expect(screen.getByText('Your browser does not allow this page to use your location.')).toBeTruthy()
  })
})

describe('SiteMap popup', () => {
  const openPopup = () => fireEvent.click(document.querySelector('path.leaflet-interactive'))

  it('shows the uploaded cover', async () => {
    render(<SiteMap points={[{ ...POINTS[0], photo: { url: '/sites/1/photos/2/image?size=thumb', alt: 'North <b>bank</b>' } }]} />)
    vi.spyOn(api, 'get').mockResolvedValue({ data: new Blob(['x']) })
    openPopup()
    expect((await screen.findByRole('img', { name: 'North <b>bank</b>' })).src).toBe('blob:test')
  })

  it('says "No photo" for a site without one, and nothing for other points', async () => {
    const { rerender } = render(<SiteMap points={[{ ...POINTS[0], photo: null }]} />)
    openPopup()
    expect(await screen.findByText('No photo')).toBeTruthy()
    rerender(<SiteMap points={[...POINTS]} />)
    openPopup()
    await waitFor(() => expect(screen.queryByText('No photo')).toBeNull())
  })
})
