// Field Mode as one app: one store and one sync for the whole page, and how the screens use them.
import { useEffect, useRef, useState, useSyncExternalStore } from 'react'
import { refreshUser } from '../../auth.js'
import { useLive } from '../../hooks/useLive.js'
import { currentOrganization } from '../workspace.js'
import { createStore, isUnsent } from './store.js'
import { createSync } from './sync.js'

export const store = createStore()

let photosNow = false // the person pressed "Send photos now"
/** Photos only on Wi-Fi: Chrome on Android says which connection it is; Safari and Firefox do not. */
function allowPhotos() {
  if (!store.get().prefs.wifiOnly || photosNow) return 'yes'
  const { type } = navigator.connection ?? {}
  return ['wifi', 'ethernet'].includes(type) ? 'yes' : type && type !== 'unknown' ? 'no' : 'ask'
}
export const sync = createSync(store, { allowPhotos, onLogin: () => refreshUser().catch(() => {}) })
export async function sendPhotosNow() {
  photosNow = true
  await sync.run()
  photosNow = false
}

export const useField = () => useSyncExternalStore(store.subscribe, store.get)
export const useSync = () => useSyncExternalStore(sync.subscribe, sync.get)

/** Records that still have to reach the server. */
export const unsent = () => store.records().filter(isUnsent)

/** Opened once; Field Mode and the logout of the dashboard use it. */
export const openStore = () => store.open().catch(() => null)

/** Sends after changes, when the connection is back, when the app is opened again, and when a failed try is due. */
export function useSending(ready) {
  useEffect(() => {
    if (!ready) return undefined
    let timer = null
    const plan = () => {
      clearTimeout(timer)
      if (sync.get().phase !== 'idle' || !navigator.onLine) return
      const at = sync.nextAt()
      if (at !== null) timer = setTimeout(() => sync.run(), Math.max(800, at - Date.now()))
    }
    const go = () => { if (!document.hidden && navigator.onLine) sync.run() }
    const stops = [store.subscribe(plan), sync.subscribe(plan)]
    // While Field Mode is open the server hears from the phone, so that the "last sync" of the team is true.
    const beat = setInterval(go, 5 * 60000)
    window.addEventListener('online', go)
    document.addEventListener('visibilitychange', go)
    go()
    return () => {
      clearTimeout(timer)
      clearInterval(beat)
      stops.forEach((stop) => stop())
      window.removeEventListener('online', go)
      document.removeEventListener('visibilitychange', go)
    }
  }, [ready])
}

/** What others do in the prepared visits. A visit is loaded again only when its newest state is older than the message. */
export function useFieldLive(person) {
  const news = useRef(new Map())
  const timer = useRef(null)
  const own = store.packages().filter((p) => p.organizationId === currentOrganization() && !p.gone)
  const look = () => {
    timer.current = null
    if (sync.get().phase !== 'idle') { timer.current = setTimeout(look, 500); return }
    for (const [visitId, at] of news.current) if (store.pack(visitId) && sync.loadedAt(visitId) < at) sync.refresh(visitId).catch(() => {})
    news.current.clear()
  }
  const live = useLive(own.map((p) => p.data.project.id), person?.id, 'field', (message) => {
    const now = Date.now()
    if (message === null) store.packages().forEach((p) => { if (now - sync.loadedAt(p.visitId) > 60000) news.current.set(p.visitId, now) })
    else if (store.pack(message.id)) news.current.set(message.id, now)
    if (news.current.size) timer.current ??= setTimeout(look, 250)
  })
  useEffect(() => () => clearTimeout(timer.current), [])
  return live
}

export function useOnline() {
  return useSyncExternalStore((fn) => {
    window.addEventListener('online', fn)
    window.addEventListener('offline', fn)
    return () => { window.removeEventListener('online', fn); window.removeEventListener('offline', fn) }
  }, () => navigator.onLine)
}

/** Free space for this app in bytes; null when the browser does not say. */
export async function freeSpace() {
  try {
    const { quota, usage } = await navigator.storage.estimate()
    return quota - usage
  } catch {
    return null
  }
}
/** Whether the browser promised not to remove the data by itself; null when it cannot be asked. */
export const isPersistent = () => navigator.storage?.persisted?.().catch(() => null) ?? Promise.resolve(null)
export const askPersistent = () => navigator.storage?.persist?.().catch(() => null) ?? Promise.resolve(null)

/** The clock for "3 min ago" */
export function useNow(ms = 30000) {
  const [now, setNow] = useState(Date.now)
  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), ms)
    return () => clearInterval(timer)
  }, [ms])
  return now
}

export const visitPath = (visitId, rest = '') => `/field/visits/${visitId}${rest}`
export const samplePath = (visitId, ref, query = '') => visitPath(visitId, `/samples/${encodeURIComponent(ref)}${query}`)
export const sitePath = (visitId, ref) => visitPath(visitId, `/sites/${encodeURIComponent(ref)}`)

export const tempId = (ref) => `T-${ref.slice(0, 6).toUpperCase()}`
/** The official ID, or clearly a temporary one. */
export const sampleTitle = (s) => s.sample_code ?? `Temporary ${tempId(s.ref)}`
