import { Link, useOutletContext } from 'react-router-dom'
import { Activity, ArrowRight, CheckCircle2, Clock, History, KeyRound, LogIn, MailPlus, ShieldCheck, UserCheck, Users, XCircle } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { can, formatDate, LOGIN_FAILURE, REQUEST_STATUS, ROLES, USER_STATUS } from '../../lib/access.js'
import { Badge, Empty } from '../../components/dashboard/ui.jsx'
import { Loadable, Section, StatusBadge } from '../../components/access/ui.jsx'
import heroArt from '../../assets/dashboard/d-hero.jpg'

const STAT_TONE = {
  green: 'bg-linear-to-br from-leaf-500 to-leaf-700',
  blue: 'bg-linear-to-br from-[#38bdf0] to-[#1a68c0]',
  purple: 'bg-linear-to-br from-[#9b6bd6] to-[#6a3fb0]',
  orange: 'bg-linear-to-br from-[#ffb547] to-[#f2702f]',
}

const LINK = 'inline-flex items-center gap-1 text-[12.5px] font-semibold text-[#0b7a86] hover:text-leaf-700 hover:underline'

function More({ to, children }) {
  return (
    <Link to={to} className={LINK}>
      {children} <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" />
    </Link>
  )
}

function Banner({ user, children }) {
  return (
    <section className="relative overflow-hidden rounded-2xl border border-ink/8 bg-[linear-gradient(120deg,#fdfcf6_0%,#f4f8ec_45%,#fdf3d9_100%)] shadow-[0_6px_20px_-14px_rgba(15,52,69,0.35)]">
      <img src={heroArt} alt="" className="absolute bottom-0 right-0 hidden h-full w-auto mask-[linear-gradient(to_right,transparent,#000_18%)] md:block" />
      <div className="relative p-5 sm:p-7 md:max-w-[68%] xl:max-w-[64%]">
        <h1 className="font-display text-[26px] font-bold text-ink sm:text-[32px]">Welcome back, {user.name.split(/\s+/)[0]}!</h1>
        <p className="mt-1 text-[14px] text-ink/75 sm:text-[15px]">{user.roleKey === 'admin' ? 'Manage who can use MetalIndex and what they may do.' : 'See what your role includes now and what is coming later.'}</p>
        {children}
      </div>
    </section>
  )
}

function Stat({ label, value, note, icon: Icon, tone, to }) {
  return (
    <li>
      <Link to={to} className="block h-full rounded-xl bg-white/90 p-3.5 shadow-sm ring-1 ring-ink/6 backdrop-blur transition hover:-translate-y-0.5 hover:shadow-md">
        <div className="flex items-center gap-3">
          <span className={`grid h-11 w-11 shrink-0 place-items-center rounded-full text-white shadow ${STAT_TONE[tone]}`}>
            <Icon className="h-5 w-5" aria-hidden="true" />
          </span>
          <div className="min-w-0">
            <p className="text-[12.5px] leading-tight text-ink/70">{label}</p>
            <p className="font-display text-[22px] font-bold leading-tight text-ink">{value}</p>
          </div>
        </div>
        <p className="mt-2 text-center text-[11px] text-[#0b7a86]">{note}</p>
      </Link>
    </li>
  )
}

function CountList({ rows, total, param }) {
  return (
    <ul className="space-y-3 px-5 pb-5 pt-3">
      {rows.map(([value, label, count]) => (
        <li key={value}>
          <Link to={`/dashboard/users?${param}=${value}`} className="block rounded-lg px-1 py-0.5 hover:bg-mint/60">
            <span className="flex justify-between text-[13px] text-ink">
              <span>{label}</span> <strong className="tabular-nums">{count}</strong>
            </span>
            <span className="mt-1 block h-1.5 overflow-hidden rounded-full bg-ink/8" aria-hidden="true">
              <span className="block h-full rounded-full bg-leaf-600" style={{ width: `${total ? (count / total) * 100 : 0}%` }} />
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
    <div className="grid gap-5 xl:grid-cols-12">
      <Section icon={Users} title="Users by role" className="xl:col-span-4">
        <Loadable request={request}>
          {({ users }) => <CountList param="role" total={users.total} rows={ROLES.map(([value, label]) => [value, label, users.by_role[value]])} />}
        </Loadable>
      </Section>
      <Section icon={UserCheck} title="Users by status" className="xl:col-span-3">
        <Loadable request={request}>
          {({ users }) => <CountList param="status" total={users.total} rows={Object.entries(USER_STATUS).map(([value, [label]]) => [value, label, users.by_status[value]])} />}
        </Loadable>
      </Section>
      {showLog && (
        <Section icon={Activity} title="Latest activity" className="xl:col-span-5" action={<More to="/dashboard/activity">Activity log</More>}>
          <Loadable request={log} empty={<Empty icon={Activity} title="No activity yet">Changes to users and roles appear here.</Empty>}>
            {(entries) => (
              <ul className="divide-y divide-ink/6 px-5 pb-3 pt-1">
                {entries.map((e) => (
                  <li key={e.id} className="py-2.5 text-[13px] text-ink">
                    {e.description}
                    <span className="block text-[11.5px] text-ink/55">{e.user?.name ?? 'System'} · {formatDate(e.created_at)}</span>
                  </li>
                ))}
              </ul>
            )}
          </Loadable>
        </Section>
      )}
    </div>
  )
}

function MyAccess() {
  const request = useApi('/auth/access')
  return (
    <Section icon={ShieldCheck} title="What your role includes" className="xl:col-span-7">
      <Loadable request={request}>
        {({ groups }) =>
          groups.length === 0 ? (
            <Empty icon={ShieldCheck} title="No permissions yet">Ask an administrator for access.</Empty>
          ) : (
            <ul className="grid gap-x-6 gap-y-4 px-5 pb-5 pt-3 sm:grid-cols-2">
              {groups.map((g) => (
                <li key={g.key}>
                  <h3 className="text-[12px] font-semibold uppercase tracking-wide text-ink/55">{g.label}</h3>
                  <ul className="mt-1 space-y-1">
                    {g.permissions.map((p) => (
                      <li key={p.slug} className="flex items-start gap-1.5 text-[13px] text-ink">
                        {p.is_available ? <CheckCircle2 className="mt-0.5 h-3.5 w-3.5 shrink-0 text-leaf-600" aria-hidden="true" /> : <Clock className="mt-0.5 h-3.5 w-3.5 shrink-0 text-ink/40" aria-hidden="true" />}
                        <span>
                          {p.name} {!p.is_available && <span className="text-[11.5px] text-ink/55">(coming later)</span>}
                        </span>
                      </li>
                    ))}
                  </ul>
                </li>
              ))}
            </ul>
          )
        }
      </Loadable>
    </Section>
  )
}

function MySignIns({ className }) {
  const request = useApi('/auth/login-history', { per_page: 5 })
  return (
    <Section icon={History} title="Your recent sign-ins" className={className} action={<More to="/dashboard/security">Security</More>}>
      <Loadable request={request} empty={<Empty icon={LogIn} title="No sign-ins recorded yet" />}>
        {(entries) => (
          <ul className="divide-y divide-ink/6 px-5 pb-3 pt-1">
            {entries.map((e) => (
              <li key={e.id} className="flex items-start gap-2 py-2.5 text-[13px] text-ink">
                {e.successful ? <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-leaf-600" aria-hidden="true" /> : <XCircle className="mt-0.5 h-4 w-4 shrink-0 text-red-500" aria-hidden="true" />}
                <span>
                  {e.successful ? 'Signed in' : `Failed: ${LOGIN_FAILURE[e.failure_reason] ?? e.failure_reason}`} · {e.device}
                  <span className="block text-[11.5px] text-ink/55">{formatDate(e.created_at)} · {e.ip_address}</span>
                </span>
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
  return (
    <Section icon={KeyRound} title="Your role" action={<More to="/dashboard/profile#role">Details</More>}>
      <div className="px-5 pb-5 pt-3 text-[13px] text-ink">
        <Badge tone="blue">{user.role}</Badge>
        <Loadable request={request}>
          {({ requests, requestable_roles: roles }) =>
            requests[0] ? (
              <p className="mt-3">
                Request for {requests[0].requested_role_label}: <StatusBadge map={REQUEST_STATUS} value={requests[0].status} />
              </p>
            ) : (
              <p className="mt-3 text-ink/65">{roles.length ? 'Need to do more? You can request a higher role in your profile.' : 'An administrator can change your role.'}</p>
            )
          }
        </Loadable>
      </div>
    </Section>
  )
}

export default function Overview() {
  const { user } = useOutletContext()
  const manages = can(user, 'users.view') && user.emailVerified
  const summary = useApi(manages ? '/users/summary' : null)
  const s = summary.data
  const number = (value) => (value == null ? '…' : value)

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <Banner user={user}>
        {manages && !summary.error && (
          <ul className="mt-5 grid grid-cols-2 gap-3 xl:grid-cols-4">
            <Stat label="Users" value={number(s?.users.total)} note={`${number(s?.users.by_status.active)} active`} icon={Users} tone="green" to="/dashboard/users" />
            {can(user, 'role_requests.review') && <Stat label="Role requests" value={number(s?.pending_role_requests)} note="waiting for a decision" icon={KeyRound} tone="purple" to="/dashboard/role-requests" />}
            {can(user, 'users.invite') && <Stat label="Invitations" value={number(s?.open_invitations)} note="not accepted yet" icon={MailPlus} tone="blue" to="/dashboard/invitations" />}
            {can(user, 'login_history.view') && <Stat label="Failed logins" value={number(s?.failed_logins_24h)} note="last 24 hours" icon={XCircle} tone="orange" to="/dashboard/activity?tab=logins&result=failed" />}
          </ul>
        )}
      </Banner>

      {manages && <UserOverview user={user} request={summary} />}
      {user.roleKey === 'admin' ? (
        <MySignIns />
      ) : (
        <div className="grid items-start gap-5 xl:grid-cols-12">
          <MyAccess />
          <div className="space-y-5 xl:col-span-5">
            <MyRole user={user} />
            <MySignIns />
          </div>
        </div>
      )}
    </div>
  )
}
