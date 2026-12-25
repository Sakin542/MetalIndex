import { useEffect, useRef, useState } from 'react'

const MS = 700
const still = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches

/** A whole number that counts up when it appears, and on from the old value when it changes. */
export default function CountUp({ value }) {
  const [shown, setShown] = useState(() => (still() ? value : 0))
  const from = useRef(shown)

  useEffect(() => {
    if (still() || document.hidden) {
      from.current = value
      setShown(value)
      return undefined
    }
    const start = performance.now()
    const begin = from.current
    let frame = requestAnimationFrame(function step(now) {
      const t = Math.min(1, Math.max(0, now - start) / MS)
      from.current = Math.round(begin + (value - begin) * (1 - (1 - t) ** 3))
      setShown(from.current)
      if (t < 1) frame = requestAnimationFrame(step)
    })
    return () => cancelAnimationFrame(frame)
  }, [value])

  return shown
}
