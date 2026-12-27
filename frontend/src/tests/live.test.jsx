import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import { act, renderHook } from '@testing-library/react'
import { AxiosError } from 'axios'
import { api } from '../lib/api.js'
import { IDLE_MS, LIVE_MS, useApi } from '../hooks/useApi.js'

let answer
let calls
let hidden = false
const wait = (ms) => act(() => vi.advanceTimersByTimeAsync(ms))
const show = (value) => {
  hidden = !value
  return act(async () => { document.dispatchEvent(new Event('visibilitychange')) })
}

beforeEach(() => {
  vi.useFakeTimers()
  hidden = false
  calls = 0
  answer = { status: 200, data: [1] }
  Object.defineProperty(document, 'hidden', { configurable: true, get: () => hidden })
  api.defaults.adapter = async (config) => {
    calls += 1
    const { status, data, delay } = answer
    if (delay) await new Promise((resolve) => { setTimeout(resolve, delay) })
    const response = { status, data: { data, message: 'No.' }, headers: {}, config }
    if (status >= 400) throw new AxiosError('No.', 'ERR', config, null, response)
    return response
  }
})
afterEach(() => {
  delete document.hidden
  vi.useRealTimers()
})

async function start(options) {
  const seen = []
  const hook = renderHook(() => {
    const request = useApi('/sites', {}, null, options)
    seen.push(request.loading)
    return request
  })
  await wait(0)
  seen.length = 0
  return { ...hook, seen, now: () => hook.result.current }
}

test('new data of others appears by itself, without a loading state', async () => {
  const { now, seen } = await start()
  expect(now().data).toEqual([1])
  answer = { status: 200, data: [1, 2] }
  await wait(LIVE_MS)
  expect(now().data).toEqual([1, 2])
  expect(seen).not.toContain(true)
})

test('the same answer changes nothing on the page', async () => {
  const { now } = await start()
  const before = now().data
  await wait(LIVE_MS)
  expect(calls).toBe(2)
  expect(now().data).toBe(before)
})

test('a hidden tab rests and catches up when it is opened again', async () => {
  const { now } = await start()
  await show(false)
  answer = { status: 200, data: [2] }
  await wait(LIVE_MS * 5)
  expect(calls).toBe(1)
  await show(true)
  await wait(0)
  expect(now().data).toEqual([2])
})

test('a tab nobody uses does not keep the session alive', async () => {
  await start()
  await act(async () => { window.dispatchEvent(new Event('pointerdown')) })
  await wait(IDLE_MS + LIVE_MS)
  const rested = calls
  await wait(LIVE_MS * 5)
  expect(calls).toBe(rested)
  await act(async () => { window.dispatchEvent(new Event('pointerdown')) })
  await wait(0)
  expect(calls).toBe(rested + 1)
})

test('a short failure keeps what is shown, lost access does not', async () => {
  const { now } = await start()
  answer = { status: 500 }
  await wait(LIVE_MS)
  expect(now()).toMatchObject({ data: [1], error: null })
  answer = { status: 404 }
  await wait(LIVE_MS)
  expect(now().error.status).toBe(404)
})

test('an older answer does not undo what was just saved', async () => {
  const { now } = await start()
  answer = { status: 200, data: ['old'], delay: 500 }
  await wait(LIVE_MS)
  act(() => now().mutate(() => ['saved']))
  await wait(500)
  expect(now().data).toEqual(['saved'])
})

test('live: false loads once', async () => {
  await start({ live: false })
  await wait(LIVE_MS * 3)
  expect(calls).toBe(1)
})
