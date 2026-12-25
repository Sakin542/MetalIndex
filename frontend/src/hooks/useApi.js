import { useCallback, useEffect, useState } from 'react'
import axios from 'axios'
import { api, apiError } from '../lib/api.js'

const NOTHING = { data: null, meta: null, error: null }

/**
 * Loads GET {url} and reloads when the url or params change.
 * Empty params are left out. Pass url = null to load nothing.
 * scope: an answer for another scope (e.g. organization) is dropped at once instead of shown until the new one arrives.
 */
export function useApi(url, params = {}, scope = null) {
  const query = JSON.stringify(Object.fromEntries(Object.entries(params).filter(([, v]) => v !== '' && v != null)))
  const [state, setState] = useState({ ...NOTHING, loading: !!url, scope })
  const [version, setVersion] = useState(0)

  useEffect(() => {
    if (!url) return undefined
    const controller = new AbortController()
    setState((s) => ({ ...(s.scope === scope ? s : NOTHING), loading: true, error: null, scope }))
    api
      .get(url, { params: JSON.parse(query), signal: controller.signal })
      .then(({ data }) => {
        if (!controller.signal.aborted) setState({ data: data.data, meta: data.meta ?? null, loading: false, error: null, scope })
      })
      .catch((err) => {
        // Cancelled: the page has gone, or the organization changed and the page is built again.
        if (!controller.signal.aborted && !axios.isCancel(err)) setState((s) => ({ ...s, loading: false, error: apiError(err) }))
      })
    return () => controller.abort()
  }, [url, query, version, scope])

  const reload = useCallback(() => setVersion((v) => v + 1), [])
  const mutate = useCallback((change) => setState((s) => ({ ...s, data: change(s.data) })), [])
  return { ...(state.scope === scope ? state : { ...NOTHING, loading: !!url }), reload, mutate }
}
