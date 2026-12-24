import { useEffect, useRef, useState } from 'react'

const DURATION = 700

/** Number that counts to its new value whenever it changes. */
export default function CountUp({ value }) {
  const [shown, setShown] = useState(0)
  const from = useRef(0)

  useEffect(() => {
    const start = from.current
    if (start === value || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      from.current = value
      setShown(value)
      return
    }
    let frame
    const t0 = performance.now()
    const step = (t) => {
      const p = Math.min(1, Math.max(0, (t - t0) / DURATION))
      from.current = Math.round(start + (value - start) * (1 - (1 - p) ** 3))
      setShown(from.current)
      if (p < 1) frame = requestAnimationFrame(step)
    }
    frame = requestAnimationFrame(step)
    return () => cancelAnimationFrame(frame)
  }, [value])

  return (
    <>
      <span aria-hidden="true">{shown}</span>
      <span className="sr-only">{value}</span>
    </>
  )
}
