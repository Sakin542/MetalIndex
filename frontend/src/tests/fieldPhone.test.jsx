import 'fake-indexeddb/auto'
import { readFileSync } from 'node:fs'
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest'
import { act, renderHook, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { better, directionsUrl, far, placeOf, useGps, wayTo } from '../lib/field/gps.js'
import { store } from '../lib/field/app.js'
import { fmtSize } from '../lib/research.js'
import { inOrganization, makeOrganization, makeUser, renderApp, reply } from './app.jsx'

// The service worker is only in a build; e2e/field.mjs tests it in a browser.
vi.mock('../components/field/UpdatePrompt.jsx', () => ({ default: () => null }))

const HERE = { latitude: 23.7, longitude: 90.4 }

describe('a position', () => {
  let watch, stopped
  beforeEach(() => {
    vi.useFakeTimers()
    stopped = 0
    vi.stubGlobal('isSecureContext', true)
    vi.stubGlobal('navigator', Object.assign(Object.create(navigator), { geolocation: { watchPosition: (ok, fail) => { watch = { ok, fail }; return 1 }, clearWatch: () => { stopped++ } } }))
  })
  afterEach(() => { vi.unstubAllGlobals(); vi.useRealTimers() })
  const reading = (accuracy, more = {}) => act(() => watch.ok({ coords: { ...HERE, accuracy, altitude: null, ...more }, timestamp: Date.now() }))

  test('is looked for only after the press, and the best reading of a minute stays', () => {
    const { result } = renderHook(() => useGps())
    expect(watch).toBeUndefined()
    act(() => { result.current.start() })
    reading(40)
    reading(8)
    reading(25)
    expect([result.current.best.accuracy, result.current.last.accuracy]).toEqual([8, 25])
    act(() => vi.advanceTimersByTime(60000))
    expect([result.current.phase, stopped]).toEqual(['done', 1])
    expect(placeOf(result.current.best)).toMatchObject({ ...HERE, gps_accuracy: 8, gps_source: 'gps', gps_altitude: null })
  })

  test('is never made up: 0,0 is no position, and a refusal says what to do', () => {
    const { result } = renderHook(() => useGps())
    act(() => { result.current.start() })
    reading(5, { latitude: 0, longitude: 0 })
    expect(result.current.best).toBeNull()
    act(() => vi.advanceTimersByTime(60000))
    expect(result.current).toMatchObject({ phase: 'failed', best: null, problem: expect.stringContaining('60 seconds') })
    act(() => { result.current.start() })
    act(() => watch.fail({ code: 1 }))
    expect(result.current.problem).toContain('Allow it in the settings')
  })

  test('that is old does not win by its accuracy', () => {
    const old = { accuracy: 3, at: 0 }
    const next = { accuracy: 20, at: 60001 }
    expect(better(old, next, 60001)).toBe(next)
    expect(better(old, next, 30000)).toBe(old)
  })

  test('says how far and which way the site is', () => {
    expect(wayTo(HERE, { latitude: 23.71, longitude: 90.4 })).toMatchObject({ degrees: 0, wind: 'north' })
    expect(wayTo(HERE, { latitude: 23.7, longitude: 90.41 }).wind).toBe('east')
    expect(wayTo(HERE, { latitude: 23.7, longitude: 90.41 }).metres).toBeGreaterThan(1000)
    expect([far(999), far(1500), far(25000)]).toEqual(['999 m', '1.50 km', '25.0 km'])
  })

  test('opens the map app of each phone', () => {
    expect(directionsUrl(HERE, 'Android 15')).toBe('geo:23.7,90.4?q=23.7,90.4')
    expect(directionsUrl(HERE, 'iPhone')).toMatch(/^https:\/\/maps\.apple\.com/)
    expect(directionsUrl(HERE, 'Windows')).toContain('destination=23.7,90.4')
  })
})

test('sizes up to the free space of a phone', () => {
  expect([fmtSize(900), fmtSize(2048), fmtSize(5 * 1048576), fmtSize(3 * 1073741824)]).toEqual(['900 B', '2 KB', '5.0 MB', '3.0 GB'])
})

describe('Field Mode', () => {
  const ORG = makeOrganization(1, 'River Institute', 'member')
  const ME = makeUser('researcher', ['projects.view', 'field.collect'])
  const open = (path, routes = {}) => renderApp(path, ME, inOrganization(ORG, { 'GET /broadcasting/config': reply.success({ live: null }), 'GET /field/devices': reply.success([]), 'GET /sampling-visits': reply.success([]), 'POST /auth/logout': reply.success({}), ...routes }))
  const work = async () => {
    await store.savePackage(9, JSON.parse(readFileSync('../backend/tests/Fixtures/field-package.json', 'utf8')).package)
    await store.saveNote(9, crypto.randomUUID(), { body: 'Low water', written_at: '2026-06-15T07:00:00Z' })
  }

  beforeEach(async () => {
    localStorage.clear()
    await store.open()
    await store.setPerson({ id: ME.id, name: ME.name, organizationId: 1, organization: 'River Institute' })
    await store.clear()
  })

  test('a clock that is wrong is told on every screen', async () => {
    await store.setMeta('offset', 7 * 60000)
    await open('/field/phone')
    expect(await screen.findByText(/clock of this phone was 7 minutes ahead/)).toBeTruthy()
    await act(() => store.setMeta('offset', 1000))
    await waitFor(() => expect(screen.queryByText(/clock of this phone/)).toBeNull())
  })

  test('logging out does not delete work that was not sent without a clear yes', async () => {
    await store.setPerson({ id: ME.id, name: ME.name, organizationId: 1, organization: 'River Institute' })
    await work()
    const app = await open('/field/phone', { 'POST /sync/batch': () => { throw new Error('offline') } })
    await userEvent.click(await screen.findByRole('button', { name: 'Log out' }))
    const dialog = within(await screen.findByRole('dialog'))
    expect(dialog.getByRole('heading').textContent).toBe('1 field record is not on the server')
    expect(app.calls.some((c) => c.key === 'POST /auth/logout')).toBe(false)
    expect(store.records()).toHaveLength(1)
    await userEvent.click(dialog.getByRole('button', { name: 'Delete them and log out' }))
    await waitFor(() => expect(app.calls.some((c) => c.key === 'POST /auth/logout')).toBe(true))
    expect(store.records()).toHaveLength(0)
  })
})
