import { useEffect, useRef, useState } from 'react'
import { Link, Navigate, NavLink, Outlet, useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import { AlertTriangle, CalendarDays, Loader2, RefreshCw, ScanLine, Smartphone, Wifi, WifiOff } from 'lucide-react'
import { refreshUser, useAuth } from '../auth.js'
import { api, apiError } from '../lib/api.js'
import { isUnsent } from '../lib/field/store.js'
import { openStore, store, sync, useField, useFieldLive, useNow, useOnline, useSending, useSync } from '../lib/field/app.js'
import { chooseOrganization, rememberedOrganization } from '../lib/workspace.js'
import { BTN } from '../components/dashboard/ui.jsx'
import { Notice } from '../components/access/ui.jsx'
import { MAIN } from '../components/field/ui.jsx'
import UpdatePrompt from '../components/field/UpdatePrompt.jsx'

const clock = (iso, now) => {
  const at = new Date(iso)
  const time = at.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })
  return now - at < 20 * 3600000 && at.getDate() === new Date(now).getDate() ? time : `${at.toLocaleDateString('en-GB', { day: '2-digit', month: 'short' })}, ${time}`
}

/** Who works here: the person that is logged in, or, without a connection, the last one on this phone. */
function usePerson(auth, field) {
  const [state, setState] = useState({ busy: true, problem: '' })
  const { user, status } = auth
  const ready = field.status === 'ready'
  useEffect(() => {
    if (!ready || status !== 'ready') return
    if (!user) { setState({ busy: false, problem: '' }); return }
    if (!user.emailVerified) { setState({ busy: false, problem: 'Verify your email address first. The link is in your inbox.' }); return }
    let gone = false
    const known = store.get().person
    const take = async (organizationId, organization) => {
      if (gone) return
      chooseOrganization(user.id, organizationId)
      await store.setPerson({ id: user.id, name: user.name, organizationId, organization }).catch(() => {})
      sync.set({ login: false, blocked: false })
      setState({ busy: false, problem: '' })
    }
    api.get('/auth/organizations').then(({ data }) => {
      const { organizations, current_organization_id: current } = data.data
      const wanted = [rememberedOrganization(user.id), known?.id === user.id ? known.organizationId : null, current]
      const org = wanted.map((id) => organizations.find((o) => o.id === id)).find(Boolean) ?? organizations[0]
      return org ? take(org.id, org.name) : !gone && setState({ busy: false, problem: 'You are not a member of an organization yet.' })
    }).catch((error) => {
      if (known?.id === user.id) take(known.organizationId, known.organization)
      else if (!gone) setState({ busy: false, problem: apiError(error).message })
    })
    return () => { gone = true }
  }, [ready, status, user?.id, user?.emailVerified]) // eslint-disable-line react-hooks/exhaustive-deps
  return state
}

/** Always there: whether changes arrive live, what still waits, and when the last sync was. */
function SyncBar({ live, field, state, online, loggedIn }) {
  const now = useNow()
  const waiting = store.records().filter(isUnsent)
  const attention = waiting.some((r) => ['attention', 'refused'].includes(r.state))
  const syncing = state.phase === 'syncing'
  const offline = !online || !state.online
  const [Icon, label] = syncing ? [RefreshCw, 'Syncing'] : offline ? [WifiOff, 'Offline'] : !loggedIn || state.login ? [AlertTriangle, 'Log in to send'] : live === 'live' ? [Wifi, 'Live'] : [Wifi, 'Online']
  return (
    <Link to="/field/sync" className="flex min-h-12 flex-wrap items-center gap-x-4 gap-y-0.5 px-4 py-2 text-[1rem] text-ink" aria-label={`${label}. ${waiting.length} waiting. Open sync`}>
      <strong className="inline-flex items-center gap-2 font-semibold"><Icon className={`h-5 w-5 ${syncing ? 'animate-spin' : ''}`} aria-hidden="true" /> {label}</strong>
      <span className="inline-flex items-center gap-1.5 tabular-nums">{attention && <AlertTriangle className="h-5 w-5" aria-hidden="true" />}{waiting.length} waiting</span>
      <span className="ml-auto tabular-nums">{field.lastSync ? `Last sync ${clock(field.lastSync, now)}` : 'No sync yet'}</span>
    </Link>
  )
}

const TABS = [['/field', CalendarDays, 'Visits'], ['/field/scan', ScanLine, 'Scan'], ['/field/sync', RefreshCw, 'Sync'], ['/field/phone', Smartphone, 'Phone']]

export default function FieldLayout() {
  const auth = useAuth()
  const field = useField()
  const state = useSync()
  const online = useOnline()
  const { pathname, search } = useLocation()
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const { user, status } = auth
  const start = useRef(params.has('start'))
  useEffect(() => { openStore() }, [])
  const { busy, problem } = usePerson(auth, field)
  const { person, prefs } = field
  useSending(field.status === 'ready' && !!person && !!user && !busy)
  const live = useFieldLive(user && !busy ? person : null)

  // The connection is back, and nobody is known to be logged in: the login may still be good.
  useEffect(() => { if (online && !user && status === 'ready' && person) refreshUser().catch(() => {}) }, [online, status, person?.id]) // eslint-disable-line react-hooks/exhaustive-deps

  // The app opens where it was left.
  const place = field.place
  useEffect(() => {
    if (field.status !== 'ready' || !person) return
    if (start.current) {
      start.current = false
      if (place && place !== '/field') { navigate(place, { replace: true }); return }
    }
    const here = pathname + (pathname === '/field' ? '' : search)
    if (place !== here) store.setMeta('place', here).catch(() => {})
  }, [field.status, person?.id, pathname, search]) // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { window.scrollTo(0, 0) }, [pathname, search])

  const theme = prefs.theme
  const login = { from: pathname + search }
  if (field.status === 'unsupported') return <div className="field p-4" data-theme={theme}><Notice>This browser does not let the app store data, for example in a private window. Open Field Mode in a normal window of Chrome or Safari.</Notice></div>
  if (field.status !== 'ready' || status === 'loading' || (user && busy && !person)) return <div className="field grid place-items-center" data-theme={theme}><p role="status" className="flex items-center gap-2"><Loader2 className="h-6 w-6 animate-spin" aria-hidden="true" /> Opening Field Mode…</p></div>
  if (!user && !person) return online ? <Navigate to="/login" replace state={login} /> : <div className="field p-4" data-theme={theme}><Notice>Log in once with a connection. After that Field Mode works offline.</Notice></div>
  if (!person) return <div className="field space-y-4 p-4" data-theme={theme}><Notice>{problem}</Notice><Link className={BTN} to="/dashboard">Open the dashboard</Link></div>

  // What the shared dialogs need of a page in the dashboard
  const context = { user: person, person, online: online && state.online, signedIn: !!user && !state.login, live: live.state, current: {}, workspace: { data: { organization: { status: 'active', preferences: {} } } } }
  return (
    <div className="field flex flex-col" data-theme={theme}>
      <a href="#field-main" className="sr-only focus:not-sr-only">Go to the content</a>
      <header className="sticky top-0 z-30 border-b border-ink/20 bg-white" style={{ paddingTop: 'env(safe-area-inset-top)' }}><SyncBar live={live.state} field={field} state={state} online={online} loggedIn={!!user} /></header>
      <main id="field-main" className="mx-auto w-full max-w-2xl flex-1 px-4 pt-3">
        <div className="space-y-3 empty:hidden">
          {field.full && <Notice>The storage of this phone is full. The last change is not saved. Free some space, then change it once more.</Notice>}
          {field.others > 0 && <Notice>{field.others === 1 ? '1 record of another account waits' : `${field.others} records of another account wait`} on this phone. Only that person can send this work: log in as them, once.</Notice>}
          {(state.blocked || state.problem) && state.phase === 'idle' && <Notice>{state.problem}</Notice>}
          {online && (!user || state.login) && <Link to="/login" state={login} className={MAIN}>Log in to send</Link>}
          {Math.abs(field.offset) > 5 * 60000 && <Notice>The clock of this phone was {Math.round(Math.abs(field.offset) / 60000)} minutes {field.offset > 0 ? 'ahead' : 'behind'} at the last sync. Switch on the automatic time in its settings, or the sampling times are wrong.</Notice>}
          <UpdatePrompt />
        </div>
        <Outlet context={context} />
      </main>
      <nav aria-label="Field Mode" className="field-nav sticky bottom-0 z-30 border-t border-ink/20 bg-white print:hidden" style={{ paddingBottom: 'env(safe-area-inset-bottom)' }}>
        <ul className="mx-auto grid max-w-2xl grid-cols-4">
          {TABS.map(([to, Icon, label]) => (
            <li key={to}>
              <NavLink to={to} end={to !== '/field'} className={() => `flex min-h-16 flex-col items-center justify-center gap-0.5 text-[min(1rem,5.2vw)] font-semibold ${(to === '/field' ? pathname === '/field' || pathname.startsWith('/field/visits') : pathname === to) ? 'bg-leaf-600 text-white' : 'text-ink'}`}>
                <Icon className="h-6 w-6" aria-hidden="true" /> {label}
              </NavLink>
            </li>
          ))}
        </ul>
      </nav>
    </div>
  )
}
