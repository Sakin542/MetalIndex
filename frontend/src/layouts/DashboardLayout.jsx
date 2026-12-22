import { useEffect, useRef, useState } from 'react'
import { Link, NavLink, Navigate, Outlet, useLocation, useNavigate } from 'react-router-dom'
import {
  Home,
  FolderKanban,
  MapPin,
  TestTube,
  FlaskConical,
  Activity,
  Map as MapIcon,
  BarChart3,
  FileText,
  Users,
  Settings,
  Search,
  Bell,
  ChevronDown,
  LogOut,
  Globe,
  Menu,
  X,
  Loader2,
  MailWarning,
} from 'lucide-react'
import Logo from '../components/Logo.jsx'
import LeafTilesBackground from '../components/LeafTilesBackground.jsx'
import { logout, resendVerification, useAuth } from '../auth.js'
import { apiError } from '../lib/api.js'
import { NOTIFICATIONS } from '../data/demo.js'
import sidebarArt from '../assets/dashboard/d-sidebar.png'

const NAV = [
  ['Dashboard', Home, ''],
  ['Projects', FolderKanban, 'projects'],
  ['Sampling Sites', MapPin, 'sites'],
  ['Samples', TestTube, 'samples'],
  ['Laboratory Data', FlaskConical, 'lab-data'],
  ['Analysis', Activity, 'analysis'],
  ['GIS & Maps', MapIcon, 'gis'],
  ['Pollution Indices', BarChart3, 'indices'],
  ['Reports', FileText, 'reports'],
  ['Users', Users, 'users'],
  ['Settings', Settings, 'settings'],
]

const initials = (name) =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((w) => w[0].toUpperCase())
    .join('')

function Sidebar({ onNavigate }) {
  return (
    <div className="flex h-full flex-col bg-[#023749]">
      <div className="border-b border-white/10 px-4 py-4">
        <Logo light compact />
      </div>
      <nav className="px-3 pt-4" aria-label="Dashboard">
        <ul className="space-y-1">
          {NAV.map(([label, Icon, path]) => (
            <li key={label}>
              <NavLink
                to={path ? `/dashboard/${path}` : '/dashboard'}
                end={!path}
                onClick={onNavigate}
                className={({ isActive }) =>
                  `flex w-full items-center gap-3 rounded-xl px-3.5 py-2.5 text-left text-[14.5px] font-medium transition ${
                    isActive ? 'bg-leaf-600 text-white shadow-md shadow-black/20' : 'text-white/85 hover:bg-white/8 hover:text-white'
                  }`
                }
              >
                <Icon className="h-5 w-5 shrink-0" aria-hidden="true" />
                {label}
              </NavLink>
            </li>
          ))}
        </ul>
      </nav>
      <img src={sidebarArt} alt="" aria-hidden="true" className="mt-auto w-full select-none mask-[linear-gradient(to_bottom,transparent,#000_30%)]" />
    </div>
  )
}

function UserMenu({ user }) {
  const [open, setOpen] = useState(false)
  const ref = useRef(null)
  const navigate = useNavigate()

  useEffect(() => {
    const close = (e) => ref.current && !ref.current.contains(e.target) && setOpen(false)
    document.addEventListener('mousedown', close)
    return () => document.removeEventListener('mousedown', close)
  }, [])

  return (
    <div ref={ref} className="relative">
      <button
        type="button"
        onClick={() => setOpen((v) => !v)}
        aria-expanded={open}
        aria-haspopup="menu"
        className="flex items-center gap-2.5 rounded-xl px-1.5 py-1 transition hover:bg-mint"
      >
        <span className="grid h-10 w-10 place-items-center rounded-full bg-linear-to-br from-leaf-500 to-[#0b7a86] font-display text-sm font-bold text-white ring-2 ring-white shadow">
          {initials(user.name) || 'U'}
        </span>
        <span className="hidden text-left leading-tight sm:block">
          <span className="block max-w-40 truncate text-[14px] font-semibold text-ink">{user.name}</span>
          <span className="block text-[12px] text-ink/60">{user.role}</span>
        </span>
        <ChevronDown className={`hidden h-4 w-4 text-ink/60 transition sm:block ${open ? 'rotate-180' : ''}`} aria-hidden="true" />
      </button>
      {open && (
        <div role="menu" className="animate-fade-up absolute right-0 top-full z-50 mt-2 w-56 rounded-xl bg-white p-1.5 shadow-xl ring-1 ring-ink/10">
          <p className="truncate px-3 py-2 text-[12px] text-ink/60">{user.email}</p>
          <Link role="menuitem" to="/" className="flex items-center gap-2 rounded-lg px-3 py-2 text-[13px] text-ink hover:bg-mint">
            <Globe className="h-4 w-4" aria-hidden="true" /> Back to website
          </Link>
          <button
            role="menuitem"
            type="button"
            onClick={async () => {
              setOpen(false)
              try {
                await logout()
              } finally {
                navigate('/login', { replace: true, state: { notice: 'You have been logged out.' } })
              }
            }}
            className="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-[13px] text-red-600 hover:bg-red-50"
          >
            <LogOut className="h-4 w-4" aria-hidden="true" /> Log out
          </button>
        </div>
      )}
    </div>
  )
}

/** Shown until the email address is verified (the research API modules require it). */
function VerifyEmailBanner({ email }) {
  const [state, setState] = useState({ busy: false, message: '', error: false })

  const resend = async () => {
    setState({ busy: true, message: '', error: false })
    try {
      setState({ busy: false, message: (await resendVerification()).message, error: false })
    } catch (err) {
      setState({ busy: false, message: apiError(err).message, error: true })
    }
  }

  return (
    <div role="status" className="relative z-30 flex flex-wrap items-center gap-x-3 gap-y-1.5 border-b border-amber-300/60 bg-amber-50 px-4 py-2.5 text-[13px] text-amber-900 sm:px-6 lg:ml-58">
      <MailWarning className="h-4.5 w-4.5 shrink-0" aria-hidden="true" />
      <span className="min-w-0 flex-1">
        Please verify your email address. We sent a link to <strong>{email}</strong>.
        {state.message && <span className={`ml-1 font-medium ${state.error ? 'text-red-700' : 'text-leaf-700'}`}>{state.message}</span>}
      </span>
      <button
        type="button"
        onClick={resend}
        disabled={state.busy}
        className="rounded-full bg-amber-900/90 px-3.5 py-1 text-[12px] font-semibold text-white transition hover:bg-amber-900 disabled:opacity-60"
      >
        {state.busy ? 'Sending...' : 'Resend email'}
      </button>
    </div>
  )
}

export default function DashboardLayout() {
  const { status, user } = useAuth()
  const [drawer, setDrawer] = useState(false)
  const { pathname } = useLocation()

  useEffect(() => {
    setDrawer(false)
    window.scrollTo(0, 0)
  }, [pathname])

  if (status === 'loading') {
    return (
      <div className="grid min-h-screen place-items-center bg-[#f7f9f4]" role="status">
        <p className="flex items-center gap-2 text-[14px] text-ink/70">
          <Loader2 className="h-5 w-5 animate-spin text-leaf-600" aria-hidden="true" /> Loading your workspace...
        </p>
      </div>
    )
  }

  // Protected route: guests are sent to login and brought back afterwards.
  if (!user) return <Navigate to="/login" replace state={{ from: pathname }} />

  return (
    <div className="relative isolate min-h-screen bg-[#f7f9f4]">
      <LeafTilesBackground subtle className="lg:left-58" />
      {/* top bar */}
      <header className="sticky top-0 z-40 print:hidden flex h-16 items-center gap-3 border-b border-ink/8 bg-[#fbfbf1]/95 pr-4 backdrop-blur sm:h-18 sm:pr-6 lg:ml-58 lg:pl-6">
        <div className="flex h-full items-center gap-2 pl-3 lg:hidden">
          <button
            type="button"
            onClick={() => setDrawer(true)}
            aria-label="Open menu"
            className="grid h-10 w-10 place-items-center rounded-xl text-ink hover:bg-mint lg:hidden"
          >
            <Menu className="h-5 w-5" />
          </button>
          <Logo />
        </div>

        <form role="search" onSubmit={(e) => e.preventDefault()} className="relative mx-auto hidden w-full max-w-xl md:block">
          <label htmlFor="dash-search" className="sr-only">Search</label>
          <Search className="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-ink/45" aria-hidden="true" />
          <input
            id="dash-search"
            type="search"
            placeholder="Search projects, samples, sites..."
            className="w-full rounded-full border border-ink/12 bg-white py-2.5 pl-10 pr-4 text-[13px] text-ink outline-none transition placeholder:text-ink/40 focus:border-leaf-500 focus:ring-4 focus:ring-leaf-500/15"
          />
        </form>

        <div className="ml-auto flex items-center gap-2 sm:gap-4 md:ml-0">
          <button type="button" aria-label={`${NOTIFICATIONS} notifications`} className="relative grid h-10 w-10 place-items-center rounded-xl text-ink hover:bg-mint">
            <Bell className="h-5 w-5" aria-hidden="true" />
            <span className="absolute right-1.5 top-1.5 grid h-4 min-w-4 place-items-center rounded-full bg-red-500 px-1 text-[9px] font-bold text-white">
              {NOTIFICATIONS}
            </span>
          </button>
          <UserMenu user={user} />
        </div>
      </header>
      {!user.emailVerified && <VerifyEmailBanner email={user.email} />}

      {/* sidebar: fixed on desktop, drawer on smaller screens */}
      <aside className="fixed inset-y-0 left-0 z-50 hidden w-58 overflow-y-auto lg:block print:hidden">
        <Sidebar />
      </aside>
      {drawer && (
        <div className="fixed inset-0 z-50 lg:hidden">
          <button type="button" aria-label="Close menu" onClick={() => setDrawer(false)} className="absolute inset-0 bg-ink/40" />
          <div className="animate-fade-up absolute inset-y-0 left-0 w-64 overflow-y-auto shadow-2xl">
            <button
              type="button"
              aria-label="Close menu"
              onClick={() => setDrawer(false)}
              className="absolute right-2 top-2 z-10 grid h-9 w-9 place-items-center rounded-lg text-white/80 hover:bg-white/10"
            >
              <X className="h-5 w-5" />
            </button>
            <Sidebar onNavigate={() => setDrawer(false)} />
          </div>
        </div>
      )}

      <main className="lg:pl-58 print:pl-0">
        <Outlet context={{ user }} />
      </main>
    </div>
  )
}
