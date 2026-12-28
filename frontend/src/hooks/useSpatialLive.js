import { useEffect, useRef, useState } from 'react'
import { api } from '../lib/api.js'
import { currentOrganization } from '../lib/workspace.js'

/** Without the WebSocket the page asks this often. */
export const CHECK_MS = 30000

let connection = null // { echo, users } for all pages

async function connect() {
  const { data } = await api.get('/broadcasting/config')
  const { live } = data.data
  if (!live) return null
  const [{ default: Echo }, { default: Pusher }] = await Promise.all([import('laravel-echo'), import('pusher-js')])
  return new Echo({
    broadcaster: 'reverb', key: live.key, wsHost: live.host, wsPort: live.port, wssPort: live.port, forceTLS: live.scheme === 'https', enabledTransports: ['ws', 'wss'], Pusher,
    // The API signs every channel with the same checks as its other answers.
    authorizer: ({ name }) => ({
      authorize: (socket, done) => api.post('/broadcasting/auth', { socket_id: socket, channel_name: name }).then((r) => done(null, r.data.data), (err) => done(err, null)),
    }),
  })
}

function join() {
  connection ??= { echo: connect().catch(() => null), users: 0 }
  const mine = connection
  mine.users += 1
  return {
    ready: mine.echo,
    leave: () => {
      mine.users -= 1
      // Leaving one page for the next keeps the connection.
      setTimeout(() => {
        if (mine.users > 0 || connection !== mine) return
        connection = null
        mine.echo.then((echo) => echo?.disconnect())
      }, 2000)
    },
  }
}

/**
 * Live messages about the spatial analyses of some projects.
 * onChange(message or null): null after a lost connection came back, and at every check without one; then load the newest.
 * Returns 'live' (WebSocket), 'checking' (asks every 30 seconds) or 'offline' (the API does not answer).
 */
export function useSpatialLive(projects, userId, onChange) {
  const [state, setState] = useState('checking')
  const change = useRef(onChange)
  change.current = onChange
  const list = [...new Set(projects)].sort((a, b) => a - b).join(',')

  useEffect(() => {
    if (!list || !userId) return undefined
    let gone = false
    let connected = false
    let lost = false
    let echo = null
    const { ready, leave } = join()
    const names = list.split(',').map((project) => `spatial.${currentOrganization()}.${project}.${userId}`)

    const check = async () => {
      if (gone || connected || document.hidden) return
      try {
        await api.get('/broadcasting/config')
        if (gone || connected) return
        setState('checking')
        change.current(null)
      } catch (err) {
        if (!gone && !err.response) setState('offline')
      }
    }
    const follow = ({ current }) => {
      connected = current === 'connected'
      if (connected) {
        setState('live')
        if (lost) change.current(null) // what was missed in between
        lost = false
      } else if (['unavailable', 'failed', 'disconnected'].includes(current)) {
        lost = true
        setState((s) => (s === 'live' ? 'checking' : s))
      }
    }
    ready.then((made) => {
      if (gone || !made) return
      echo = made
      echo.connector.pusher.connection.bind('state_change', follow)
      follow({ current: echo.connector.pusher.connection.state })
      names.forEach((name) => echo.private(name).listen('.spatial.changed', (message) => { if (!gone) change.current(message) }))
    })
    const timer = setInterval(check, CHECK_MS)
    const offline = () => { connected = false; lost = true; setState('offline') }
    window.addEventListener('offline', offline)
    window.addEventListener('online', check)
    return () => {
      gone = true
      clearInterval(timer)
      window.removeEventListener('offline', offline)
      window.removeEventListener('online', check)
      echo?.connector.pusher.connection.unbind('state_change', follow)
      names.forEach((name) => echo?.leave(name))
      leave()
    }
  }, [list, userId])
  return state
}
