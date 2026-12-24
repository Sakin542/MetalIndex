import { useId } from 'react'
import { Link } from 'react-router-dom'

/** "River M" mark: an M drawn like a river valley, with a water drop above and a stream below. */
export function LogoMark({ className = 'h-12 w-12' }) {
  const uid = useId().replace(/:/g, '')
  const teal = `mi-teal-${uid}`
  const blue = `mi-blue-${uid}`
  return (
    <svg viewBox="0 0 64 64" className={className} aria-hidden="true">
      <defs>
        <linearGradient id={teal} x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#4a862c" />
          <stop offset="1" stopColor="#0b5f6b" />
        </linearGradient>
        <linearGradient id={blue} x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor="#38bdf0" />
          <stop offset="1" stopColor="#1a68c0" />
        </linearGradient>
      </defs>
      <rect x="4" y="4" width="56" height="56" rx="16" fill="#eef6e6" />
      <path d="M13 47V20l19 18 19-18v27" fill="none" stroke={`url(#${teal})`} strokeWidth="7" strokeLinecap="round" strokeLinejoin="round" />
      <path d="M32 9c0 0-5 6-5 9.5a5 5 0 0 0 10 0C37 15 32 9 32 9z" fill={`url(#${blue})`} />
      <path d="M11 54c4-3 8-3 12 0s8 3 12 0 8-3 12 0 4 2 6 1" stroke="#19a7d6" strokeWidth="2.4" fill="none" strokeLinecap="round" />
    </svg>
  )
}

/** tight: only the mark below 480px, for top bars that also hold controls. */
export default function Logo({ light = false, compact = false, tight = false }) {
  // "Index" gradient echoes the mark: leaf green → teal → water blue (brighter on dark backgrounds).
  const gradient = light
    ? 'bg-[linear-gradient(90deg,#9fe3ff,#8fd05f,#9fe3ff,#8fd05f)]'
    : 'bg-[linear-gradient(90deg,#4a862c,#0b7a86,#19a7d6,#4a862c)]'

  return (
    <Link to="/" className="group flex min-w-0 items-center gap-2 sm:gap-3" aria-label="MetalIndex home">
      <span className="relative shrink-0">
        <span
          className={`absolute inset-0 rounded-2xl opacity-0 blur-md transition-opacity duration-500 group-hover:opacity-100 ${light ? 'bg-sky/40' : 'bg-leaf-500/35'}`}
          aria-hidden="true"
        />
        <LogoMark className={`relative transition-transform duration-500 group-hover:-rotate-6 group-hover:scale-105 ${compact ? 'h-10 w-10' : 'h-9 w-9 sm:h-12 sm:w-12'}`} />
      </span>

      <span className={`leading-none ${tight ? 'max-[480px]:hidden' : ''}`}>
        <span className={`relative block font-display font-bold tracking-[-0.02em] ${compact ? 'text-[23px]' : 'text-[22px] sm:text-[30px]'}`}>
          <span className={light ? 'text-white' : 'text-ink'}>Metal</span>
          <span
            className={`bg-size-[300%_100%] bg-position-[0%_50%] bg-clip-text text-transparent transition-[background-position] duration-700 ease-out group-hover:bg-position-[100%_50%] ${gradient}`}
          >
            Index
          </span>
          <span
            className={`absolute -bottom-0.5 left-0 h-0.5 w-full origin-left scale-x-0 rounded-full transition-transform duration-500 group-hover:scale-x-100 ${
              light ? 'bg-linear-to-r from-[#9fe3ff] to-[#8fd05f]' : 'bg-linear-to-r from-leaf-600 via-[#0b7a86] to-sky'
            }`}
            aria-hidden="true"
          />
        </span>
        <span
          className={`mt-1 block font-semibold uppercase ${compact ? 'text-[7px] tracking-[0.06em]' : 'mt-1.5 whitespace-nowrap text-[8px] tracking-[0.12em] max-[400px]:hidden sm:text-[9.5px] sm:tracking-[0.16em]'} ${light ? 'text-white/70' : 'text-ink/65'}`}
        >
          Environmental Intelligence Platform
        </span>
      </span>
    </Link>
  )
}
