import { useCallback, useEffect, useRef, useState } from 'react'
import { api } from '../lib/api.js'
import { currentOrganization } from '../lib/workspace.js'

/** Without the WebSocket the page asks this often. */
export const CHECK_MS = 30000
/** shortcut: every project is one signed channel. The others follow with the 20 seconds of useApi; sign several at once when people have more projects. */
const MAX_PROJECTS = 30
const ANSWERS = ['pusher:subscription_succeeded', 'pusher:subscription_error']

/** One { echo, users, channels } for all parts of all pages; a second one, '/live', only on pages outside every organization. */
const connections = {}
const pathOf = (list) => (list === 'standard-metals' ? '/live' : '/broadcasting')

async function connect(path) {
  const { data } = await api.get(`${path}/config`)
  const { live } = data.data
  if (!live) return null
  const [{ default: Echo }, { default: Pusher }] = await Promise.all([import('laravel-echo'), import('pusher-js')])
  return new Echo({
    broadcaster: 'reverb', key: live.key, wsHost: live.host, wsPort: live.port, wssPort: live.port, forceTLS: live.scheme === 'https', enabledTransports: ['ws', 'wss'], Pusher,
    // The API signs every channel with the same checks as its other answers.
    authorizer: ({ name }) => ({
      authorize: (socket, done) => api.post(`${path}/auth`, { socket_id: socket, channel_name: name }).then((r) => done(null, r.data.data), (err) => done(err, null)),
    }),
  })
}

function join(path) {
  connections[path] ??= { echo: connect(path).catch(() => null), users: 0, channels: {} }
  const mine = connections[path]
  mine.users += 1
  return {
    ready: mine.echo,
    /**
     * Several parts of a page can listen to one channel. Returns how to stop.
     * joined(missed): the API signed the channel, or refused it; missed: messages before this moment did not arrive.
     */
    listen: (echo, name, event, fn, joined) => {
      mine.channels[name] = (mine.channels[name] ?? 0) + 1
      const channel = echo.private(name)
      const socket = channel.subscription
      const answer = () => joined(true)
      ANSWERS.forEach((answered) => socket.bind(answered, answer))
      channel.listen(event, fn)
      if (socket.subscribed) joined(false)
      return () => {
        ANSWERS.forEach((answered) => socket.unbind(answered, answer))
        mine.channels[name] -= 1
        if (mine.channels[name]) echo.private(name).stopListening(event, fn)
        else echo.leave(name)
      }
    },
    leave: () => {
      mine.users -= 1
      // Leaving one page for the next keeps the connection.
      setTimeout(() => {
        if (mine.users > 0 || connections[path] !== mine) return
        delete connections[path]
        mine.echo.then((echo) => echo?.disconnect())
      }, 2000)
    },
  }
}

const channelOf = (subject, userId) => {
  if (subject === 'standard-metals') return `metals.0.${userId}`
  return ['custody', 'metals', 'laboratory'].includes(subject) ? `${subject}.${currentOrganization()}.${userId}` : `project.${currentOrganization()}.${subject}.${userId}`
}

/**
 * Live messages about some projects. event: 'spatial', 'samples' or 'tracking'. Instead of a project: 'custody', for the
 * containers and transfers that this person may see in every project and laboratory; 'metals' for those of the organization
 * and the standard ones (event 'metals'); 'laboratory', for those that this person may see; 'standard-metals', alone, on a page that belongs to no organization.
 * onChange(message or null): null when the channels were joined, also again after a lost connection, and at every check without one; then load the newest.
 * Returns { state, at }. state: 'live' (WebSocket, every channel joined), 'checking' (there is none: asks every 30 seconds), 'reconnecting' (it was lost: the same)
 * or 'offline' (the API does not answer). at: when the page was last sure to be up to date.
 */
export function useLive(projects, userId, event, onChange) {
  const [status, setStatus] = useState({ state: 'checking', at: null })
  const change = useRef(onChange)
  change.current = onChange
  const list = [...new Set(projects.map(String))].sort().slice(0, MAX_PROJECTS).join(',')

  useEffect(() => {
    if (!list || !userId) return undefined
    let gone = false
    let connected = false
    let lost = false
    let echo = null
    let stops = []
    let behind = false // messages were missed
    let waiting = new Set() // channels that are not joined yet
    const path = pathOf(list)
    const { ready, listen, leave } = join(path)
    const names = list.split(',').map((subject) => channelOf(subject, userId))
    const tell = (message) => {
      setStatus((s) => ({ ...s, at: Date.now() }))
      change.current(message)
    }

    const check = async () => {
      if (gone || connected || document.hidden) return
      try {
        await api.get(`${path}/config`)
        if (gone || connected) return
        setStatus((s) => ({ ...s, state: lost && echo ? 'reconnecting' : 'checking' }))
        tell(null)
      } catch (err) {
        if (!gone && !err.response) setStatus((s) => ({ ...s, state: 'offline' }))
      }
    }
    const live = () => {
      if (gone || !connected || waiting.size) return
      lost = false
      setStatus({ state: 'live', at: Date.now() })
      if (behind) change.current(null)
      behind = false
    }
    const follow = ({ current }) => {
      connected = current === 'connected'
      if (connected) live()
      else if (['unavailable', 'failed', 'disconnected'].includes(current) || (current === 'connecting' && stops.length > 0)) {
        lost = true
        waiting = new Set(names)
        setStatus((s) => (s.state === 'live' ? { ...s, state: 'reconnecting' } : s))
      }
    }
    ready.then((made) => {
      if (gone || !made) return
      echo = made
      echo.connector.pusher.connection.bind('state_change', follow)
      waiting = new Set(names)
      follow({ current: echo.connector.pusher.connection.state })
      stops = names.map((name) => listen(echo, name, `.${event}.changed`, tell, (missed) => {
        waiting.delete(name)
        behind ||= missed
        live()
      }))
    })
    const timer = setInterval(check, CHECK_MS)
    const offline = () => { connected = false; lost = true; setStatus((s) => ({ ...s, state: 'offline' })) }
    window.addEventListener('offline', offline)
    // A short gap does not always end the connection, and then no state_change comes.
    const online = () => {
      behind = true
      if (echo) follow({ current: echo.connector.pusher.connection.state })
      check()
    }
    window.addEventListener('online', online)
    return () => {
      gone = true
      clearInterval(timer)
      window.removeEventListener('offline', offline)
      window.removeEventListener('online', online)
      echo?.connector.pusher.connection.unbind('state_change', follow)
      stops.forEach((stop) => stop())
      leave()
    }
  }, [list, userId, event])
  return status
}

/** Many messages at once lead to one call: the first after a moment, the next ones together. */
export function useCalm(fn, ms = 150) {
  const latest = useRef(fn)
  latest.current = fn
  const timer = useRef(null)
  useEffect(() => () => { clearTimeout(timer.current); timer.current = null }, [])
  return useCallback(() => {
    timer.current ??= setTimeout(() => { timer.current = null; latest.current() }, ms)
  }, [ms])
}
