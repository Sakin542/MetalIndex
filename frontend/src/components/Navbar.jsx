import { useEffect, useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { Menu, X } from 'lucide-react'
import Logo from './Logo.jsx'
import { useUser } from '../auth.js'

// Links scroll to a section of the homepage, except those with their own page (to).
export const NAV_LINKS = [
  { id: '', label: 'Home' },
  { id: 'how-it-works', label: 'How it works' },
  { id: 'map', label: 'Map', to: '/map' },
  { id: 'data', label: 'Data', to: '/data' },
  { id: 'analysis', label: 'Analysis' },
  { id: 'reports', label: 'Reports' },
  { id: 'about', label: 'About' },
]

const SECTION_IDS = NAV_LINKS.filter((l) => l.id && !l.to).map((l) => l.id)

/** Id of the homepage section currently under the navbar ('' = top of page). */
function useActiveSection(enabled) {
  const [active, setActive] = useState('')
  useEffect(() => {
    if (!enabled) return setActive(null)
    const onScroll = () => {
      let current = ''
      for (const id of SECTION_IDS) {
        const el = document.getElementById(id)
        if (el && el.getBoundingClientRect().top <= 140) {
          if (!current || el.offsetTop > document.getElementById(current).offsetTop) current = id
        }
      }
      if (window.innerHeight + window.scrollY >= document.body.scrollHeight - 4) current = 'about'
      setActive(current)
    }
    onScroll()
    window.addEventListener('scroll', onScroll, { passive: true })
    return () => window.removeEventListener('scroll', onScroll)
  }, [enabled])
  return active
}

const linkTo = ({ id, to }) => to ?? { pathname: '/', hash: id ? `#${id}` : '' }

export default function Navbar() {
  const user = useUser()
  const [open, setOpen] = useState(false)
  const [scrolled, setScrolled] = useState(false)
  const location = useLocation()
  const section = useActiveSection(location.pathname === '/')
  const isCurrent = (l) => (l.to ? location.pathname === l.to : section === l.id)

  useEffect(() => setOpen(false), [location.key])

  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 8)
    onScroll()
    window.addEventListener('scroll', onScroll, { passive: true })
    return () => window.removeEventListener('scroll', onScroll)
  }, [])

  return (
    <header className={`sticky top-0 z-50 transition-all duration-300 ${scrolled ? 'bg-cream/90 shadow-[0_6px_24px_-12px_rgba(18,50,74,0.25)] backdrop-blur-md' : 'bg-cream'}`}>
      <nav className="mx-auto flex h-16 max-w-370 items-center gap-3 px-4 sm:h-18 sm:gap-6 sm:px-6 lg:px-10" aria-label="Main">
        <Logo />

        <ul className="mx-auto hidden items-center gap-8 xl:flex 2xl:gap-11">
          {NAV_LINKS.map((l) => {
            const isActive = isCurrent(l)
            return (
              <li key={l.label}>
                <Link
                  to={linkTo(l)}
                  aria-current={isActive ? (l.to ? 'page' : 'location') : undefined}
                  className={`group relative block px-1 py-2 text-[15px] font-medium transition-colors ${isActive ? 'text-ink' : 'text-ink/80 hover:text-ink'}`}
                >
                  {l.label}
                  <span
                    aria-hidden="true"
                    className={`absolute inset-x-0 -bottom-0.5 h-0.75 rounded-full bg-leaf-600 transition-transform duration-300 ${isActive ? 'scale-x-100' : 'scale-x-0 group-hover:scale-x-100'}`}
                  />
                </Link>
              </li>
            )
          })}
        </ul>

        <div className="ml-auto flex items-center gap-3 sm:gap-5 xl:ml-0">
          {!user && <Link to="/login" className="hidden px-2 text-[15px] font-medium text-ink transition hover:text-leaf-600 sm:block">Login</Link>}
          <Link
            to={user ? '/dashboard' : '/register'}
            className="hidden rounded-full bg-leaf-600 px-6 py-2.5 text-[15px] font-medium text-white shadow-md shadow-leaf-700/20 transition hover:-translate-y-0.5 hover:bg-leaf-700 hover:shadow-lg sm:block"
          >
            {user ? 'Dashboard' : 'Register'}
          </Link>
          <button
            type="button"
            className="grid h-10 w-10 place-items-center rounded-xl text-ink transition hover:bg-mint xl:hidden"
            aria-label={open ? 'Close menu' : 'Open menu'}
            aria-expanded={open}
            onClick={() => setOpen((v) => !v)}
          >
            {open ? <X className="h-6 w-6" /> : <Menu className="h-6 w-6" />}
          </button>
        </div>
      </nav>

      {/* Mobile menu */}
      <div className={`overflow-hidden border-t border-ink/10 bg-cream transition-[max-height,opacity] duration-300 xl:hidden ${open ? 'max-h-140 opacity-100' : 'max-h-0 opacity-0'}`}>
        <div className="space-y-4 px-4 py-5 sm:px-6">
          <ul className="grid grid-cols-2 gap-1 sm:grid-cols-4">
            {NAV_LINKS.map((l) => (
              <li key={l.label}>
                <Link
                  to={linkTo(l)}
                  className={`block rounded-xl px-3 py-2.5 text-[15px] font-medium transition ${isCurrent(l) ? 'bg-mint text-leaf-700' : 'text-ink hover:bg-mint/70'}`}
                >
                  {l.label}
                </Link>
              </li>
            ))}
          </ul>
          <div className="flex gap-3 sm:hidden">
            {user ? (
              <Link to="/dashboard" className="flex-1 rounded-full bg-leaf-600 py-2.5 text-center font-medium text-white">Dashboard</Link>
            ) : (
              <>
                <Link to="/login" className="flex-1 rounded-full border border-leaf-600 py-2.5 text-center font-medium text-leaf-700">Login</Link>
                <Link to="/register" className="flex-1 rounded-full bg-leaf-600 py-2.5 text-center font-medium text-white">Register</Link>
              </>
            )}
          </div>
        </div>
      </div>
    </header>
  )
}
