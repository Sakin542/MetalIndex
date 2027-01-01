import { useEffect, useRef, useState } from 'react'
import { newestOnly } from '../lib/tracking.js'
import { useWorkspace } from '../components/research/context.js'
import { useCalm, useLive } from './useLive.js'

/**
 * Keeps a page about the containers of one project up to date: refresh() loads the newest from the API.
 * wants(message): which messages matter; without it all but the personal ones. Returns { state, at }.
 */
export function useTrackingLive(projectId, refresh, wants = () => true) {
  const { user } = useWorkspace()
  const isNew = useRef(null)
  isNew.current ??= newestOnly()
  const calm = useCalm(refresh)
  const projects = projectId ? [projectId === 'custody' ? projectId : Number(projectId)] : []
  // The status of a sample decides what may be done and how long its holding time runs.
  useLive(projects, user.id, 'samples', (message) => { if (message && (!message.id || wants({ type: 'sample', id: message.id }))) calm() })
  return useLive(projects, user.id, 'tracking', (message) => {
    if (!message || (message.type !== 'notice' && isNew.current(message) && (message.type === 'bulk' || message.id === null || wants(message)))) calm()
  })
}

/** The same for pages about custody, which can be about several projects and laboratories: one channel for everything this person may see. */
export const useCustodyLive = (refresh, wants) => useTrackingLive('custody', refresh, wants)

/** The clock of the server, from meta.server_time of the newest answer. It ticks here, without asking again. */
export function useServerNow(serverTime, ms = 15000) {
  const offset = useRef(0)
  const [, tick] = useState(0)
  const seen = useRef(null)
  if (serverTime && seen.current !== serverTime) {
    seen.current = serverTime
    offset.current = new Date(serverTime) - Date.now()
  }
  useEffect(() => {
    const timer = setInterval(() => tick((n) => n + 1), ms)
    return () => clearInterval(timer)
  }, [ms])
  return Date.now() + offset.current
}
