import { useEffect, useState } from 'react'

// Stages of the README's vision, completing "Heavy-metal data, …".
const WORDS = ['validated.', 'analyzed.', 'mapped.', 'reported.', 'reproducible.']

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches

/** "Heavy-metal data," with the second line cycling through the vision stages. */
export function RotatingHeadline({ className = '' }) {
  const [i, setI] = useState(0)

  useEffect(() => {
    if (reducedMotion()) return
    const t = setInterval(() => setI((v) => (v + 1) % WORDS.length), 2400)
    return () => clearInterval(t)
  }, [])

  return (
    <h1 className={className} aria-label="Heavy-metal data — validated, analyzed, mapped, reported and reproducible.">
      <span aria-hidden="true" className="block">
        Heavy-metal data,
      </span>
      <span aria-hidden="true" className="relative inline-block overflow-hidden pb-2 align-bottom">
        <span key={i} className="animate-word-in inline-block whitespace-nowrap bg-linear-to-r from-leaf-600 via-leaf-500 to-[#1d8a9c] bg-clip-text text-transparent">
          {WORDS[i]}
        </span>
        <span key={`u${i}`} className="animate-underline absolute bottom-0 left-0 h-1.5 w-full rounded-full bg-linear-to-r from-leaf-600 via-[#8fd05f] to-sky" />
      </span>
    </h1>
  )
}
