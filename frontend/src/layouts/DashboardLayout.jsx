import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import { Link, NavLink, Navigate, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { ChevronDown, Eye, Globe, Loader2, LogOut, MailWarning, Menu, ScanLine, UserRound, X } from 'lucide-react'
import Logo from '../components/Logo.jsx'
import { refreshAccess, resendVerification, uploadPhoto, useAuth } from '../auth.js'
import { api, apiError, onOrganizationProblem } from '../lib/api.js'
import { can } from '../lib/access.js'
import { chooseOrganization, clearWorkspace, rememberedOrganization, useCurrentOrganization } from '../lib/workspace.js'
import { orgDate } from '../lib/organizations.js'
import PhotoZoom from '../components/access/PhotoZoom.jsx'
import OrganizationSwitcher from '../components/organization/OrganizationSwitcher.jsx'
import { useApi } from '../hooks/useApi.js'
import { useLive } from '../hooks/useLive.js'
import { useLogout } from '../components/field/useLogout.jsx'
import { NAV } from './nav.js'
import sidebarArt from '../assets/dashboard/d-sidebar.png'

function Sidebar({ user, unread, onNavigate }) {
  // Administration needs a verified email address, like in the API.
  const visible = ([, , path, permissions = []]) => !(path === 'request-role' && user.roleKey === 'admin') && can(user, ...permissions) && (permissions.length === 0 || user.emailVerified)
  const sections = NAV.map(([title, items]) => [title, items.filter(visible)]).filter(([, items]) => items.length)

  return (
    <div className="flex min-h-full flex-col bg-[#023749]">
      <div className="border-b border-white/10 px-4 py-4">
        <Logo light compact />
      </div>
      <nav className="px-3 pt-4" aria-label="Dashboard">
        {sections.map(([title, items]) => (
          <div key={title ?? 'main'} className="mb-4">
            {title && <h2 className="px-3.5 pb-1.5 text-[11px] font-semibold uppercase tracking-wider text-white/60">{title}</h2>}
            <ul className="space-y-0.5">
              {items.map(([label, Icon, path]) => (
                <li key={label}>
                  <NavLink
                    to={path.startsWith('/') ? path : path ? `/dashboard/${path}` : '/dashboard'}
                    end={!path}
                    onClick={onNavigate}
                    className={({ isActive }) =>
                      `group flex w-full items-center gap-3 rounded-xl px-3.5 py-2 text-left text-[14px] font-medium transition ${
                        isActive ? 'bg-leaf-600 text-white' : 'text-white/85 hover:bg-white/8 hover:text-white'
                      }`
                    }
                  >
                    <Icon className="h-4.5 w-4.5 shrink-0 transition-transform duration-200 group-hover:translate-x-0.5" aria-hidden="true" />
                    <span className="min-w-0 flex-1">{label}</span>
                    {path === 'notifications' && unread > 0 && (
                      <span className="rounded-full bg-[#f2702f] px-1.5 text-[11.5px] font-semibold tabular-nums text-[#0a2c39]">{unread > 99 ? '99+' : unread}<span className="sr-only"> unread</span></span>
                    )}
                  </NavLink>
                </li>
              ))}
            </ul>
          </div>
        ))}
      </nav>
      <img src={sidebarArt} alt="" aria-hidden="true" className="mt-auto w-full select-none mask-[linear-gradient(to_bottom,transparent,#000_30%)]" />
    </div>
  )
}

function UserMenu({ user }) {
  const [open, setOpen] = useState(false)
  const ref = useRef(null)
  const { ask, dialog } = useLogout(user.id)

  useEffect(() => {
    const close = (e) => ref.current && !ref.current.contains(e.target) && setOpen(false)
    const onKey = (e) => e.key === 'Escape' && setOpen(false)
    document.addEventListener('mousedown', close)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('mousedown', close)
      document.removeEventListener('keydown', onKey)
    }
  }, [])

  return (
    <div ref={ref} className="relative flex items-center gap-1">
      <PhotoZoom small name={user.name} photoUrl={user.photo_url} className="h-10 w-10 text-sm sm:h-12 sm:w-12" onUse={uploadPhoto} />
      <button
        type="button"
        onClick={() => setOpen((v) => !v)}
        aria-expanded={open}
        aria-haspopup="menu"
        aria-label="Account menu"
        className="flex min-h-10 items-center gap-2.5 rounded-xl px-1 py-1 transition sm:px-1.5 hover:bg-mint"
      >
        <span className="hidden text-left leading-tight lg:block">
          <span className="block max-w-40 truncate text-[14px] font-semibold text-ink">{user.name}</span>
          <span className="block text-[12px] text-ink/60">{user.role}</span>
        </span>
        <ChevronDown className={`h-4 w-4 text-ink/60 transition ${open ? 'rotate-180' : ''}`} aria-hidden="true" />
      </button>
      {open && (
        <div role="menu" className="animate-fade-up absolute right-0 top-full z-50 mt-2 w-56 rounded-xl bg-white p-1.5 shadow-xl ring-1 ring-ink/10">
          <p className="truncate px-3 py-2 text-[12px] text-ink/60">{user.email}</p>
          <Link role="menuitem" to="/dashboard/profile" onClick={() => setOpen(false)} className="flex items-center gap-2 rounded-lg px-3 py-2 text-[13px] text-ink hover:bg-mint">
            <UserRound className="h-4 w-4" aria-hidden="true" /> My profile
          </Link>
          <Link role="menuitem" to="/" className="flex items-center gap-2 rounded-lg px-3 py-2 text-[13px] text-ink hover:bg-mint">
            <Globe className="h-4 w-4" aria-hidden="true" /> Back to website
          </Link>
          <button
            role="menuitem"
            type="button"
            onClick={() => { setOpen(false); ask() }}
            className="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-[13px] text-red-600 hover:bg-red-50"
          >
            <LogOut className="h-4 w-4" aria-hidden="true" /> Log out
          </button>
        </div>
      )}
      {dialog}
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

/** A platform administrator is inside an organization they do not belong to. */
function VisitBanner({ visit, onEnd }) {
  const [state, setState] = useState({ busy: false, message: '' })
  const end = async () => {
    setState({ busy: true, message: '' })
    try {
      await api.delete('/support-access')
      onEnd()
    } catch (err) {
      setState({ busy: false, message: apiError(err).message })
    }
  }
  return (
    <div role="status" className="relative z-30 flex flex-wrap items-center gap-x-3 gap-y-1.5 bg-[#8a3a0c] px-4 py-2.5 text-[13px] text-white sm:px-6 lg:ml-58 print:hidden">
      <Eye className="h-4.5 w-4.5 shrink-0" aria-hidden="true" />
      <span className="min-w-0 flex-1 basis-60 wrap-anywhere">
        You are visiting <strong>{visit.organization.name}</strong> as a MetalIndex administrator, read-only, until {orgDate(visit.expires_at, { timezone: Intl.DateTimeFormat().resolvedOptions().timeZone }, true)}. Reason: {visit.reason}
        {state.message && <span className="ml-1 font-semibold">{state.message}</span>}
      </span>
      <button type="button" onClick={end} disabled={state.busy} className="rounded-lg bg-white px-3.5 py-1 text-[12.5px] font-semibold text-[#8a3a0c] hover:bg-white/90 disabled:opacity-60">End visit</button>
    </div>
  )
}

/**
 * Which organization this tab works in: the one in the address, else the one of this tab, else the one last
 * worked in. lost: the tab had one that this person cannot use any more.
 */
function useWorkspace(user, organizations, pathname) {
  const chosen = useCurrentOrganization()
  const { data: mine, reload } = organizations
  const visit = mine?.support_visit ?? null
  const rows = mine ? [...mine.organizations, ...(visit ? [{ ...visit.organization, visit: true }] : [])] : []
  const find = (id) => rows.find((o) => o.id === id)
  const inAddress = Number(/^\/dashboard\/organizations\/(\d+)/.exec(pathname)?.[1])
  const kept = user ? (chosen ?? rememberedOrganization(user.id)) : null
  const wasVisit = useRef(false)

  const current = find(inAddress) ?? (kept ? find(kept) : (find(mine?.current_organization_id) ?? rows[0])) ?? null
  const lost = mine && !current && kept ? { id: kept, visit: wasVisit.current } : null
  const id = current?.id ?? null

  useLayoutEffect(() => {
    if (id && user) chooseOrganization(user.id, id)
    if (id) wasVisit.current = !!current.visit
  }, [id, user?.id, current?.visit]) // eslint-disable-line react-hooks/exhaustive-deps

  // The API refused the organization: ask again which ones there are.
  useEffect(() => onOrganizationProblem(reload), [reload])
  const expires = visit?.expires_at
  useEffect(() => {
    if (!expires) return undefined
    const timer = setTimeout(reload, Math.max(0, new Date(expires) - Date.now()) + 1000)
    return () => clearTimeout(timer)
  }, [expires, reload])

  // Remember a membership for the next visit.
  const saved = useRef(null)
  const loaded = !!mine
  useEffect(() => {
    if (!loaded || !id || current.visit || (saved.current ?? mine.current_organization_id) === id) return
    saved.current = id
    api.put('/auth/organizations/current', { organization_id: id }).catch(() => {})
  }, [loaded, id]) // eslint-disable-line react-hooks/exhaustive-deps

  // Pages may ask for data only after every request carries the right organization.
  const ready = id !== null && chosen === id && (current.status !== 'suspended' || user?.roleKey === 'admin')
  return { rows, visit, current, lost, ready }
}

/** Tells the person at once that somebody else took their container, or that one is damaged. Renders next to the page, so typing is not disturbed. */
function TrackingNotices({ user, summary }) {
  const [shown, setShown] = useState(false)
  useLive(can(user, 'samples.view') ? ['custody'] : [], user.id, 'tracking', (message) => {
    if (message?.type !== 'notice') return
    summary.refresh()
    setShown(true)
  })
  return (
    <div role="status" className="pointer-events-none fixed inset-x-3 bottom-3 z-40 flex justify-end print:hidden">
      {shown && (
        <p className="pointer-events-auto flex items-center gap-3 rounded-xl border border-ink/15 bg-white px-4 py-3 text-[13px] text-ink shadow-lg">
          There is news about a container. <Link to="/dashboard/notifications" onClick={() => setShown(false)} className="font-semibold text-[#0b7a86] hover:underline">Open notifications</Link>
          <button type="button" aria-label="Close" onClick={() => setShown(false)} className="grid h-8 w-8 place-items-center rounded-lg hover:bg-mint"><X className="h-4 w-4" aria-hidden="true" /></button>
        </p>
      )}
    </div>
  )
}

export default function DashboardLayout() {
  const { status, user, ended } = useAuth()
  const [drawer, setDrawer] = useState(false)
  const { pathname } = useLocation()
  // The API needs a verified email address for organizations.
  const organizations = useApi(user?.emailVerified ? '/auth/organizations' : null)
  const { rows, visit, current, lost, ready } = useWorkspace(user, organizations, pathname)
  const workspace = useApi(ready ? `/organizations/${current.id}` : null, {}, `${current?.id}${current?.visit ? ' visit' : ''}`)
  const summary = useApi(ready ? '/research/summary' : null, {}, current?.id)
  const navigate = useNavigate()

  // A new key builds the page again for another organization: no rows, forms or filters stay.
  const shown = useRef({ id: null, key: 0 })
  if (current && shown.current.id !== current.id) shown.current = { id: current.id, key: shown.current.key + (shown.current.id === null ? 0 : 1) }

  const endVisit = () => {
    organizations.mutate((data) => ({ ...data, support_visit: null }))
    organizations.reload() // now it is one of those an administrator can change
    clearWorkspace()
    navigate('/dashboard/organizations')
  }

  useEffect(() => {
    setDrawer(false)
    window.scrollTo(0, 0)
    refreshAccess(30000)
  }, [pathname])

  // Coming back to the tab: notice role changes and ended sessions right away.
  useEffect(() => {
    const onFocus = () => refreshAccess()
    window.addEventListener('focus', onFocus)
    return () => window.removeEventListener('focus', onFocus)
  }, [])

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
  if (!user) return <Navigate to="/login" replace state={{ from: pathname, warning: ended }} />

  const unread = summary.data?.unread_notifications ?? 0

  return (
    <div className="relative isolate min-h-screen bg-[#f7f9f4]">
      {/* top bar */}
      <header className="sticky top-0 z-40 print:hidden flex h-16 items-center gap-2 border-b border-ink/8 bg-[#fbfbf1]/95 pr-3 backdrop-blur sm:h-18 sm:gap-3 sm:pr-6 lg:ml-58 lg:pl-6">
        <div className="flex h-full items-center gap-1 pl-1 max-[400px]:[&>a>span:last-child]:hidden [&>a>span:last-child>span:last-child]:hidden sm:gap-2 sm:pl-3 lg:hidden">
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

        <div className="ml-auto flex min-w-0 items-center gap-2 sm:gap-4">
          {user.emailVerified && can(user, 'samples.view') && (
            <Link to="/dashboard/scan" aria-label="Scan" className="inline-flex h-10 shrink-0 items-center gap-2 rounded-lg bg-leaf-600 px-3 text-[13px] font-semibold text-white hover:bg-leaf-700"><ScanLine className="h-5 w-5" aria-hidden="true" /> <span className="hidden sm:inline">Scan</span></Link>
          )}
          {rows.length > 0 && <OrganizationSwitcher user={user} organizations={rows} current={current} />}
          <UserMenu user={user} />
        </div>
      </header>
      {visit && <VisitBanner visit={visit} onEnd={endVisit} />}
      {!user.emailVerified && <VerifyEmailBanner email={user.email} />}

      {/* sidebar: fixed on desktop, drawer on smaller screens */}
      <aside className="fixed inset-y-0 left-0 z-50 hidden w-58 overflow-y-auto lg:block print:hidden">
        <Sidebar user={user} unread={unread} />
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
            <Sidebar user={user} unread={unread} onNavigate={() => setDrawer(false)} />
          </div>
        </div>
      )}

      {ready && user.emailVerified && can(user, 'samples.view') && <TrackingNotices key={current.id} user={user} summary={summary} />}
      <main className="dash-page lg:pl-58 print:pl-0">
        <Outlet key={shown.current.key} context={{ user, organizations, current, lost, workspace, summary, ready }} />
      </main>
    </div>
  )
}
