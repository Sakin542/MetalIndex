import { useCallback, useEffect, useRef, useState } from 'react'
import axios from 'axios'
import { api, apiError } from '../lib/api.js'

const NOTHING = { data: null, meta: null, error: null }

/** How often an open page asks for news. */
export const LIVE_MS = 20000
/** A tab nobody touches for this long stops asking, so that its session can end. */
export const IDLE_MS = 30 * 60000
const RECENT_MS = 3000

// One set of listeners for all requests on the page. shortcut: asks every 20 seconds, use a websocket server when seconds matter.
const refreshers = new Set()
let used = Date.now()
const refreshAll = () => refreshers.forEach((refresh) => refresh())
const onUse = () => {
  const rested = Date.now() - used > IDLE_MS
  used = Date.now()
  if (rested) refreshAll()
}
const onBack = () => {
  if (document.hidden) return
  used = Date.now()
  refreshAll()
}
const LISTENERS = [[window, 'pointerdown', onUse], [window, 'keydown', onUse], [window, 'focus', onBack], [window, 'online', onBack], [document, 'visibilitychange', onBack]]

function listen(refresh) {
  if (!refreshers.size) LISTENERS.forEach(([target, name, fn]) => target.addEventListener(name, fn))
  refreshers.add(refresh)
  return () => {
    refreshers.delete(refresh)
    if (!refreshers.size) LISTENERS.forEach(([target, name, fn]) => target.removeEventListener(name, fn))
  }
}

/**
 * Loads GET {url}, reloads when the url or params change, and keeps the answer up to date while the page is open:
 * every 20 seconds and when the person comes back to the tab, without a loading state.
 * Empty params are left out. Pass url = null to load nothing.
 * scope: an answer for another scope (e.g. organization) is dropped at once instead of shown until the new one arrives.
 * refresh() loads the newest at once, without a loading state: for a message that something changed.
 * live: false for what must not change or be asked again, e.g. a form that starts from the answer.
 */
export function useApi(url, params = {}, scope = null, { live = true } = {}) {
  const query = JSON.stringify(Object.fromEntries(Object.entries(params).filter(([, v]) => v !== '' && v != null)))
  const [state, setState] = useState({ ...NOTHING, loading: !!url, scope })
  const [version, setVersion] = useState(0)
  const refreshNow = useRef(null)
  const change = useRef(0) // counts reloads and saves: a background answer from before one of them is too old

  useEffect(() => {
    if (!url) return undefined
    const controller = new AbortController()
    let running = true
    let again = false // somebody asked while an answer was on its way
    let asked = Date.now()
    const load = () => api.get(url, { params: JSON.parse(query), signal: controller.signal })
    const gone = (err) => controller.signal.aborted || axios.isCancel(err)

    change.current += 1
    setState((s) => ({ ...(s.scope === scope ? s : NOTHING), loading: true, error: null, scope }))
    load()
      .then(({ data }) => {
        if (!controller.signal.aborted) setState({ data: data.data, meta: data.meta ?? null, loading: false, error: null, scope })
      })
      .catch((err) => {
        // Cancelled: the page has gone, or the organization changed and the page is built again.
        if (!gone(err)) setState((s) => ({ ...s, loading: false, error: apiError(err) }))
      })
      .finally(finished)
    if (!live) return () => controller.abort()

    async function refresh(now = false) {
      if (document.hidden || Date.now() - used > IDLE_MS) return // it catches up when somebody comes back
      if (running) {
        again ||= now
        return
      }
      if (!now && Date.now() - asked < RECENT_MS) return
      running = true
      asked = Date.now()
      const at = change.current
      try {
        const { data } = await load()
        const next = { data: data.data, meta: data.meta ?? null }
        if (!controller.signal.aborted && at === change.current) {
          // The same answer keeps its objects: nothing is drawn again.
          setState((s) => (s.error === null && JSON.stringify([s.data, s.meta]) === JSON.stringify([next.data, next.meta]) ? s : { ...next, loading: false, error: null, scope }))
        }
      } catch (err) {
        const problem = apiError(err)
        // A short failure is no reason to take the page away; lost access is.
        if (!gone(err) && at === change.current && [403, 404].includes(problem.status)) setState((s) => ({ ...s, error: problem }))
      }
      finished()
    }
    function finished() {
      running = false
      if (!again || controller.signal.aborted) return
      again = false
      refresh(true)
    }
    refreshNow.current = () => refresh(true)
    const stop = listen(() => refresh())
    const timer = setInterval(() => refresh(), LIVE_MS)
    return () => {
      controller.abort()
      clearInterval(timer)
      stop()
      refreshNow.current = null
    }
  }, [url, query, version, scope, live])

  const reload = useCallback(() => setVersion((v) => v + 1), [])
  const refresh = useCallback(() => refreshNow.current?.(), [])
  const mutate = useCallback((update) => {
    change.current += 1
    setState((s) => ({ ...s, data: update(s.data) }))
  }, [])
  return { ...(state.scope === scope ? state : { ...NOTHING, loading: !!url }), reload, refresh, mutate }
}
