import { Link, useOutletContext } from 'react-router-dom'
import { Activity, ArrowRight, CheckCircle2, ChevronDown, History, KeyRound, LogIn, MailPlus, ShieldCheck, UserCheck, Users, XCircle } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { can, formatDate, LOGIN_FAILURE, REQUEST_STATUS, ROLES, USER_STATUS } from '../../lib/access.js'
import { Empty, PANEL, StatRow } from '../../components/dashboard/ui.jsx'
import Spectrum from '../../components/dashboard/Spectrum.jsx'
import { Loadable, Section, StatusBadge, Timeline } from '../../components/access/ui.jsx'
import ResearchOverview from '../../components/research/Overview.jsx'

const LINK = 'inline-flex items-center gap-1 text-[12.5px] font-semibold text-[#0b7a86] hover:text-leaf-700 hover:underline'

function More({ to, children }) {
  return (
    <Link to={to} className={LINK}>
      {children} <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
    </Link>
  )
}

function Welcome({ user }) {
  return (
    <section className="relative isolate overflow-hidden rounded-xl bg-[#023749] px-5 py-6 text-white sm:px-7">
      <Spectrum className="max-xl:bottom-0 xl:left-[30rem]" />
      <p className="text-[13px] text-white/80">{new Date().toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}</p>
      <h1 className="mt-0.5 font-display text-[26px] font-semibold leading-tight sm:text-[32px]">Welcome back, {user.name.split(/\s+/)[0]}</h1>
      <p className="mt-1 text-[14px] text-white/80">{user.roleKey === 'admin' ? 'Manage people, organizations and research data.' : `You are signed in as ${user.role ?? 'a user without a role'}.`}</p>
    </section>
  )
}

function CountList({ rows, total, param }) {
  return (
    <ul className="flex flex-1 flex-col justify-around gap-2 p-4 sm:px-5">
      {rows.map(([value, label, count]) => (
        <li key={value}>
          <Link to={`/dashboard/users?${param}=${value}`} className="block rounded-lg px-1 py-0.5 hover:bg-mint/60">
            <span className="flex justify-between text-[13px] text-ink">
              <span>{label}</span> <strong className="tabular-nums">{count}</strong>
            </span>
            <span className="mt-1 block h-2 overflow-hidden rounded-full bg-ink/8" aria-hidden="true">
              <span className="grow-x block h-full rounded-full bg-leaf-600" style={{ width: `${total ? (count / total) * 100 : 0}%` }} />
            </span>
          </Link>
        </li>
      ))}
    </ul>
  )
}

/** Numbers of user management, for everyone who may see the user list. */
function UserOverview({ user, request }) {
  const showLog = can(user, 'activity_logs.view')
  const log = useApi(showLog ? '/activity-logs' : null, { per_page: 6 })

  return (
    <div className={`grid gap-5 ${showLog ? 'xl:grid-cols-3' : 'xl:grid-cols-2'}`}>
      <Section icon={Users} title="Users by role">
        <Loadable request={request}>
          {({ users }) => <CountList param="role" total={users.total} rows={ROLES.map(([value, label]) => [value, label, users.by_role[value]])} />}
        </Loadable>
      </Section>
      <Section icon={UserCheck} title="Users by status">
        <Loadable request={request}>
          {({ users }) => <CountList param="status" total={users.total} rows={Object.entries(USER_STATUS).map(([value, [label]]) => [value, label, users.by_status[value]])} />}
        </Loadable>
      </Section>
      {showLog && (
        <Section icon={Activity} title="Latest activity" action={<More to="/dashboard/activity">Activity log</More>}>
          <Loadable request={log} empty={<Empty icon={Activity} title="No activity yet">Changes to users and roles appear here.</Empty>}>
            {(entries) => (
              <Timeline entries={entries} render={(e) => <span className="block text-[11.5px] text-ink/60">{e.user?.name ?? 'System'} · {formatDate(e.created_at)}</span>} />
            )}
          </Loadable>
        </Section>
      )}
    </div>
  )
}

/** Rows of an area and its permissions. */
function AreaList({ title, groups }) {
  if (groups.length === 0) return null
  return (
    <div>
      <h3 className="bg-[#f3f8ec] px-4 py-2 text-[13px] font-semibold text-ink sm:px-5">{title}</h3>
      <dl className="divide-y divide-ink/8 px-4 sm:px-5">
        {groups.map((g) => (
          <div key={g.key} className="grid gap-x-6 gap-y-0.5 py-2.5 text-[13.5px] sm:grid-cols-[13rem_1fr]">
            <dt className="font-semibold text-ink">{g.label}</dt>
            <dd className="max-w-[90ch] text-ink/75">{g.permissions.map((p) => p.name).join(', ')}</dd>
          </div>
        ))}
      </dl>
    </div>
  )
}

/** Long, and read once: closed until asked for. */
function MyAccess() {
  const request = useApi('/auth/access')
  return (
    <details className={`${PANEL} group overflow-hidden`}>
      <summary className="flex min-h-13 cursor-pointer list-none items-center gap-2.5 px-4 py-2.5 transition-colors hover:bg-mint sm:px-5 [&::-webkit-details-marker]:hidden">
        <ShieldCheck className="h-4.5 w-4.5 shrink-0 text-ink/60" aria-hidden="true" />
        <h2 className="flex-1 font-display text-[16px] font-semibold text-ink">What your role includes</h2>
        <ChevronDown className="h-4.5 w-4.5 shrink-0 text-ink/60 transition-transform duration-200 group-open:rotate-180" aria-hidden="true" />
      </summary>
      <div className="border-t border-ink/10">
        <Loadable request={request}>
          {({ groups }) => {
            if (groups.length === 0) return <Empty icon={ShieldCheck} title="No permissions yet">Ask an administrator for access.</Empty>
            const only = (ready) => groups.map((g) => ({ ...g, permissions: g.permissions.filter((p) => p.is_available === ready) })).filter((g) => g.permissions.length)
            return (
              <>
                <AreaList title="Available now" groups={only(true)} />
                <AreaList title="Coming later" groups={only(false)} />
              </>
            )
          }}
        </Loadable>
      </div>
    </details>
  )
}

function MySignIns() {
  const request = useApi('/auth/login-history', { per_page: 4 })
  return (
    <Section icon={History} title="Your recent sign-ins" action={<More to="/dashboard/security">Security</More>}>
      <Loadable request={request} empty={<Empty icon={LogIn} title="No sign-ins recorded yet" />}>
        {(entries) => (
          <ul className="divide-y divide-ink/8 px-4 sm:px-5">
            {entries.map((e) => (
              <li key={e.id} className="flex flex-wrap items-center gap-x-3 gap-y-0.5 py-3 text-[13.5px] text-ink">
                {e.successful ? <CheckCircle2 className="h-4 w-4 shrink-0 text-leaf-600" aria-hidden="true" /> : <XCircle className="h-4 w-4 shrink-0 text-red-600" aria-hidden="true" />}
                <span className="min-w-0 flex-1 basis-40">{e.successful ? 'Signed in' : `Failed: ${LOGIN_FAILURE[e.failure_reason] ?? e.failure_reason}`} · {e.device}</span>
                <span className="text-[12.5px] tabular-nums text-ink/65 max-sm:w-full max-sm:pl-7">{formatDate(e.created_at)} · {e.ip_address}</span>
              </li>
            ))}
          </ul>
        )}
      </Loadable>
    </Section>
  )
}

function MyRole({ user }) {
  const request = useApi('/auth/role-requests')
  const latest = request.data?.requests[0]
  const canAsk = request.data?.requestable_roles.length > 0
  return (
    <Section icon={KeyRound} title="Your role" action={<More to={can(user, 'role_requests.create') ? '/dashboard/request-role' : '/dashboard/profile#role'}>Details</More>}>
      <div className="flex flex-1 flex-col justify-center gap-1.5 px-4 py-5 text-[13.5px] text-ink/75 sm:px-5">
        <p className="font-display text-[28px] font-semibold leading-tight text-ink">{user.role}</p>
        <p>
          {request.error?.message}
          {latest && <>Request for {latest.requested_role_label}: <StatusBadge map={REQUEST_STATUS} value={latest.status} /></>}
          {request.data && !latest && (canAsk ? 'Need to do more? You can request a higher role.' : 'An administrator can change your role.')}
        </p>
      </div>
    </Section>
  )
}

export default function Overview() {
  const { user } = useOutletContext()
  const manages = can(user, 'users.view') && user.emailVerified
  const summary = useApi(manages ? '/users/summary' : null)
  const s = summary.data
  const count = (value) => value ?? '…'
  const stats = [
    { icon: Users, label: 'Users', value: s?.users.total, note: `${count(s?.users.by_status.active)} active`, to: '/dashboard/users' },
    can(user, 'role_requests.review') && { icon: KeyRound, label: 'Role requests', value: s?.pending_role_requests, note: 'waiting for a decision', to: '/dashboard/role-requests' },
    can(user, 'users.invite') && { icon: MailPlus, label: 'Invitations', value: s?.open_invitations, note: 'not accepted yet', to: '/dashboard/invitations' },
    can(user, 'login_history.view') && { icon: XCircle, label: 'Failed logins', value: s?.failed_logins_24h, note: 'last 24 hours', to: '/dashboard/activity?tab=logins&result=failed' },
  ].filter(Boolean)

  return (
    <div className="dash-boxes space-y-5 p-4 sm:p-6">
      <Welcome user={user} />
      {manages && !summary.error && <StatRow items={stats} />}
      {manages && <UserOverview user={user} request={summary} />}
      <ResearchOverview />
      {user.roleKey === 'admin' ? (
        <MySignIns />
      ) : (
        <>
          <div className="grid gap-5 xl:grid-cols-2">
            <MyRole user={user} />
            <MySignIns />
          </div>
          <MyAccess />
        </>
      )}
    </div>
  )
}
