import { useEffect, useState } from 'react'
import { useInView } from '../hooks/useReveal.js'

const SHINE =
  'animate-shimmer [animation-direction:reverse] bg-[linear-gradient(90deg,#4a862c,#0b7a86,#19a7d6,#0b7a86,#4a862c)] bg-size-[200%_100%] bg-clip-text text-transparent motion-reduce:bg-linear-to-r motion-reduce:from-leaf-600 motion-reduce:to-sky'

const TYPE_MS = 45

/**
 * Section heading that types itself out, letter by letter, when scrolled into view.
 * `parts` is a list of [text, accent]; accent text gets a moving gradient.
 * The untyped remainder is rendered invisibly so the layout never jumps.
 */
export default function AnimatedHeading({ as: Tag = 'h2', id, className = '', parts }) {
  const [ref, inView] = useInView()
  const full = parts.map(([t]) => t).join(' ')
  const [count, setCount] = useState(0)
  const [caret, setCaret] = useState(true)

  useEffect(() => {
    if (!inView) return
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      setCount(full.length)
      setCaret(false)
      return
    }
    if (count >= full.length) {
      const t = setTimeout(() => setCaret(false), 1600)
      return () => clearTimeout(t)
    }
    const t = setTimeout(() => setCount((c) => c + 1), TYPE_MS)
    return () => clearTimeout(t)
  }, [inView, count, full.length])

  let offset = 0
  return (
    <Tag ref={ref} id={id} className={className} aria-label={full}>
      <span aria-hidden="true">
        {parts.map(([text, accent], p) => {
          const start = offset + (p > 0 ? 1 : 0) // account for the joining space
          offset = start + text.length
          const typed = text.slice(0, Math.max(0, Math.min(text.length, count - start)))
          const rest = text.slice(typed.length)
          const last = p === parts.length - 1
          const caretHere = inView && caret && count >= start && (count < start + text.length || (last && count >= start + text.length))
          return (
            <span key={p}>
              {p > 0 && (count >= start ? ' ' : <span className="invisible"> </span>)}
              <span className={accent ? SHINE : ''}>{typed}</span>
              {caretHere && (
                <span className="relative inline-block w-0">
                  <span className="absolute -left-px top-[-0.85em] h-[0.95em] w-0.75 animate-blink rounded-full bg-leaf-600" />
                </span>
              )}
              {rest && <span className="invisible">{rest}</span>}
            </span>
          )
        })}
      </span>
    </Tag>
  )
}
