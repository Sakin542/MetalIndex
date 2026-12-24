import { useEffect, useRef, useState } from 'react'
import { useLocation } from 'react-router-dom'

/**
 * Text of a page's search box, filled from ?q= when the page is opened from the global search or
 * an alert. `onOpen` runs on each such visit, to reset filters that could hide the match.
 */
export function useSearchQuery(onOpen) {
  const { key, search } = useLocation()
  const [q, setQ] = useState(() => new URLSearchParams(search).get('q') || '')
  const open = useRef(onOpen)
  open.current = onOpen

  useEffect(() => {
    const next = new URLSearchParams(search).get('q')
    if (next == null) return
    setQ(next)
    open.current?.()
  }, [key, search])

  return [q, setQ]
}
