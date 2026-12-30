import { act, renderHook } from '@testing-library/react'
import { beforeEach, expect, it, vi } from 'vitest'
import { useLive } from '../hooks/useLive.js'

const wire = vi.hoisted(() => ({ state: null, channels: {} }))
vi.mock('laravel-echo', () => ({
  default: class {
    connector = { pusher: { connection: { state: 'connecting', bind: (_name, fn) => { wire.state = fn }, unbind: () => {} } } }
    private(name) {
      const channel = (wire.channels[name] ??= { subscribed: false, on: {}, bind: (event, fn) => { channel.on[event] = fn }, unbind: (event) => { delete channel.on[event] } })
      return { subscription: channel, listen: (_event, fn) => { channel.message = fn }, stopListening: () => {} }
    }
    leave() {}
    disconnect() {}
  },
}))
vi.mock('pusher-js', () => ({ default: class {} }))
vi.mock('../lib/api.js', () => ({ api: { get: async () => ({ data: { data: { live: { key: 'k', host: 'localhost', port: 1, scheme: 'http' } } } }) } }))
vi.mock('../lib/workspace.js', () => ({ currentOrganization: () => 1 }))

const connection = (current) => act(async () => wire.state({ current }))
const joined = (project) => act(async () => { const c = wire.channels[`project.1.${project}.5`]; c.subscribed = true; c.on['pusher:subscription_succeeded']() })
beforeEach(() => { wire.channels = {} })

it('is live only when every channel is joined, and then asks once for what came before', async () => {
  const change = vi.fn()
  const { result, unmount } = renderHook(() => useLive([7, 8], 5, 'field', change))
  await vi.waitFor(() => expect(Object.keys(wire.channels)).toHaveLength(2))
  await connection('connected')
  await joined(7)
  expect([result.current.state, change.mock.calls]).toEqual(['checking', []])
  await joined(8)
  expect([result.current.state, change.mock.calls]).toEqual(['live', [[null]]])

  // After a lost connection the messages stay away until the channels are joined again.
  await connection('connecting')
  expect(result.current.state).toBe('reconnecting')
  await connection('connected')
  await joined(7)
  expect([result.current.state, change.mock.calls.length]).toEqual(['reconnecting', 1])
  await joined(8)
  expect([result.current.state, change.mock.calls.length]).toEqual(['live', 2])
  unmount()
})
