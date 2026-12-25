import { useCallback, useEffect, useState } from 'react'
import { api, apiError } from '../lib/api.js'

/**
 * Loads GET {url} and reloads when the url or params change.
 * Empty params are left out. Pass url = null to load nothing.
 */
export function useApi(url, params = {}) {
  const query = JSON.stringify(Object.fromEntries(Object.entries(params).filter(([, v]) => v !== '' && v != null)))
  const [state, setState] = useState({ data: null, meta: null, loading: !!url, error: null })
  const [version, setVersion] = useState(0)

  useEffect(() => {
    if (!url) return undefined
    const controller = new AbortController()
    setState((s) => ({ ...s, loading: true, error: null }))
    api
      .get(url, { params: JSON.parse(query), signal: controller.signal })
      .then(({ data }) => setState({ data: data.data, meta: data.meta ?? null, loading: false, error: null }))
      .catch((err) => {
        if (!controller.signal.aborted) setState((s) => ({ ...s, loading: false, error: apiError(err) }))
      })
    return () => controller.abort()
  }, [url, query, version])

  const reload = useCallback(() => setVersion((v) => v + 1), [])
  return { ...state, reload }
}
