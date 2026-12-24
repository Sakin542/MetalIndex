import { useEffect, useState } from 'react'
import { api } from '../lib/api.js'

const EVERY = 30000

/**
 * Live state of the API, from GET /health every 30 s while the tab is visible.
 * status: 'checking' | 'online' | 'degraded' (API up, database down) | 'offline'
 */
export function useServerStatus() {
  const [state, setState] = useState({ status: 'checking', latency: null, checkedAt: null })

  useEffect(() => {
    let timer
    let run = 0

    const check = async () => {
      clearTimeout(timer)
      const id = ++run
      const started = performance.now()
      let status = 'online'
      try {
        await api.get('/health', { timeout: 10000, skipAuthRedirect: true })
      } catch (err) {
        // 429 means the API answered; only its rate limit was reached.
        const code = err.response?.status
        status = code === 429 ? 'online' : code === 503 && err.response.data?.data?.checks ? 'degraded' : 'offline'
      }
      if (id !== run) return // a newer check started, or the page was closed
      setState({ status, latency: status === 'online' ? Math.round(performance.now() - started) : null, checkedAt: new Date().toISOString() })
      if (!document.hidden) timer = setTimeout(check, EVERY)
    }

    const onVisibility = () => (document.hidden ? clearTimeout(timer) : check())
    check()
    document.addEventListener('visibilitychange', onVisibility)
    window.addEventListener('online', check)
    window.addEventListener('offline', check)
    return () => {
      run++
      clearTimeout(timer)
      document.removeEventListener('visibilitychange', onVisibility)
      window.removeEventListener('online', check)
      window.removeEventListener('offline', check)
    }
  }, [])

  return state
}
