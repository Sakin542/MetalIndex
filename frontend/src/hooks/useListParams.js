import { useCallback, useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'

/**
 * Filters and page number of a list, kept in the URL so a list can be
 * bookmarked and the back button works. Changing a filter goes to page 1.
 */
export function useListParams(defaults) {
  const [search, setSearch] = useSearchParams()
  const values = { page: '1', ...defaults }
  for (const key of Object.keys(values)) values[key] = search.get(key) ?? values[key]

  const set = useCallback(
    (patch) =>
      setSearch(
        (previous) => {
          const next = new URLSearchParams(previous)
          for (const [key, value] of Object.entries({ page: '1', ...patch })) {
            if (value === '' || value == null || (key === 'page' && String(value) === '1')) next.delete(key)
            else next.set(key, value)
          }
          return next
        },
        { replace: true },
      ),
    [setSearch],
  )
  return [values, set]
}

/** Text typed by the user, passed on after a short pause. */
export function useDebouncedInput(value, onCommit, delay = 350) {
  const [text, setText] = useState(value)
  useEffect(() => setText(value), [value])
  useEffect(() => {
    if (text === value) return undefined
    const timer = setTimeout(() => onCommit(text), delay)
    return () => clearTimeout(timer)
  }, [text, value, onCommit, delay])
  return [text, setText]
}
