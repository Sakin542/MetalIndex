import { useState } from 'react'
import { Link, useOutletContext, useParams } from 'react-router-dom'
import { Activity, ArrowLeft, Ban, CheckCircle2, History, KeyRound, LogOut, PauseCircle, UserCog } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api } from '../../lib/api.js'
import { can, formatDate, ROLES, roleLabel, USER_STATUS } from '../../lib/access.js'
import { BTN_DANGER, BTN_GHOST, Field, INPUT, PANEL } from '../../components/dashboard/ui.jsx'
import PhotoZoom from '../../components/access/PhotoZoom.jsx'
import { ConfirmDialog, Loadable, Notice, Section, StatusBadge } from '../../components/access/ui.jsx'
import { ActivityList, LoginTable } from '../../components/access/logs.jsx'
import ProfileForm from '../../components/access/ProfileForm.jsx'

function RoleDialog({ user, act, onClose }) {
  const [role, setRole] = useState(user.role ?? 'viewer')
  const changed = role !== user.role
  const aboutAdmin = role === 'admin' || user.role === 'admin'
  return (
    <ConfirmDialog
      title={`Change role of ${user.name}`}
      confirmLabel="Change role"
      danger={aboutAdmin && changed}
      disabled={!changed}
      reason="optional"
      password={aboutAdmin}
      consequences={
        changed
          ? [
              `${user.name} changes from ${user.role_label ?? 'no role'} to ${roleLabel(role)}.`,
              'The new permissions apply to their next click. They stay signed in.',
              role === 'admin' && 'Administrators can manage every user, role and permission.',
              user.role === 'admin' && 'They lose access to user and role management.',
            ]
          : ['Choose a different role.']
      }
      onConfirm={(values) => act('put', 'role', { role, ...values })}
      onClose={onClose}
    >
      <Field label="Role">
        <select value={role} onChange={(e) => setRole(e.target.value)} className={INPUT}>
          {ROLES.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
        </select>
      </Field>
    </ConfirmDialog>
  )
}

function SuspendDialog({ user, act, onClose }) {
  const [until, setUntil] = useState('')
  return (
    <ConfirmDialog
      title={`Suspend ${user.name}?`}
      confirmLabel="Suspend account"
      danger
      reason="required"
      consequences={[
        'They are signed out of all devices right away and cannot log in.',
        until ? `They can log in again after ${formatDate(new Date(until).toISOString())}.` : 'Without an end date, the suspension lasts until someone activates the account.',
        'All their data is kept.',
      ]}
      onConfirm={(values) => act('post', 'suspend', { ...values, suspended_until: until ? new Date(until).toISOString() : null })}
      onClose={onClose}
    >
      <Field label="End date (optional)" hint="In your local time.">
        <input type="datetime-local" value={until} onChange={(e) => setUntil(e.target.value)} className={INPUT} />
      </Field>
    </ConfirmDialog>
  )
}

function SimpleDialog({ kind, user, act, onClose }) {
  const dialogs = {
    deactivate: {
      title: `Deactivate ${user.name}?`,
      confirmLabel: 'Deactivate account',
      danger: true,
      reason: 'required',
      consequences: ['They are signed out of all devices right away and cannot log in.', 'This lasts until someone activates the account again.', 'All their data is kept.'],
    },
    activate: {
      title: `Activate ${user.name}?`,
      confirmLabel: 'Activate account',
      reason: 'optional',
      consequences: [
        `They can log in again with the role ${user.role_label ?? 'Viewer'}.`,
        !user.email_verified && 'Their email address is still not verified. Pages that need a verified address stay closed until then.',
      ],
    },
    'force-logout': {
      title: `Sign ${user.name} out everywhere?`,
      confirmLabel: 'Sign out',
      danger: true,
      reason: 'optional',
      consequences: ['All their devices are signed out right away. Unsaved work is lost.', 'They can log in again with their password.'],
    },
    'password-reset': {
      title: 'Send password reset link?',
      confirmLabel: 'Send link',
      consequences: [`A link to choose a new password is sent to ${user.email}.`, 'Their current password keeps working until they use the link.'],
    },
  }
  return <ConfirmDialog {...dialogs[kind]} onConfirm={(values) => act('post', kind, values)} onClose={onClose} />
}

function Details({ user, me, onChange }) {
  const [dialog, setDialog] = useState(null)
  const [message, setMessage] = useState('')
  const { abilities } = user
  const canLog = can(me, 'activity_logs.view')
  const canLogins = can(me, 'login_history.view')
  const log = useApi(canLog ? '/activity-logs' : null, { subject_user_id: user.id, per_page: 8 })
  const logins = useApi(canLogins ? '/login-history' : null, { user_id: user.id, per_page: 8 }, null, { live: false })

  const act = async (method, action, body) => {
    const { data } = await api[method](`/users/${user.id}/${action}`, body)
    setDialog(null)
    setMessage(data.message)
    onChange()
    if (canLog) log.reload()
  }
  const button = (kind, Icon, label, className = BTN_GHOST) => (
    <button type="button" className={className} onClick={() => setDialog(kind)}>
      <Icon className="h-4 w-4" aria-hidden="true" /> {label}
    </button>
  )
  const Dialog = { role: RoleDialog, suspend: SuspendDialog }[dialog] ?? SimpleDialog
  const blocked = user.status === 'suspended' || user.status === 'deactivated'

  return (
    <div className="space-y-5">
      <section className={`${PANEL} p-4 sm:p-5`}>
        <div className="flex flex-wrap items-start gap-4">
          <PhotoZoom name={user.name} photoUrl={user.photo_url} className="h-20 w-20 text-[24px]" />
          <div className="min-w-0 flex-1">
            <h1 className="font-display text-[24px] font-bold leading-tight text-ink">{user.name}</h1>
            <p className="wrap-anywhere text-[13px] text-ink/65">
              {user.email} · {user.email_verified ? 'verified' : 'not verified'}
              {user.pending_email && ` · wants to change to ${user.pending_email}`}
            </p>
            <p className="mt-2 flex flex-wrap items-center gap-2 text-[13px] text-ink">
              <StatusBadge map={USER_STATUS} value={user.status} /> {user.role_label ?? 'No role'}
              <span className="text-ink/55">Last login: {user.last_login_at ? formatDate(user.last_login_at) : 'never'} · Joined {formatDate(user.created_at, false)}</span>
            </p>
            {user.status_reason && (
              <p className="mt-2 rounded-xl bg-[#fdf1de] px-3.5 py-2 text-[13px] text-[#8a5a1e]">
                {user.status_reason}
                <span className="block text-[12px]">
                  {user.status_changed_by && `By ${user.status_changed_by}, `}{formatDate(user.status_changed_at)}
                  {user.suspended_until && ` · ends ${formatDate(user.suspended_until)}`}
                </span>
              </p>
            )}
          </div>
        </div>
        <div className="btn-row mt-4">
          {abilities.assignRole && button('role', UserCog, 'Change role')}
          {abilities.activate && user.status !== 'active' && button('activate', CheckCircle2, 'Activate')}
          {abilities.sendPasswordReset && !blocked && button('password-reset', KeyRound, 'Reset password')}
          {abilities.forceLogout && !blocked && button('force-logout', LogOut, 'Sign out all')}
          {abilities.suspend && !blocked && button('suspend', PauseCircle, 'Suspend')}
          {abilities.deactivate && user.status !== 'deactivated' && button('deactivate', Ban, 'Deactivate', BTN_DANGER)}
        </div>
        {me.id === user.id && <p className="mt-3 text-[12.5px] text-ink/60">This is your own account. Another administrator has to change your role or status.</p>}
        <Notice ok className="mt-4">{message}</Notice>
      </section>

      {abilities.update && (
        <Section icon={UserCog} title="Profile">
          <div className="p-5 pt-3">
            <ProfileForm
              key={user.id}
              profile={user}
              onSave={async (values) => {
                const { data } = await api.put(`/users/${user.id}`, values)
                onChange()
                return data
              }}
            />
          </div>
        </Section>
      )}
      {canLog && (
        <Section icon={Activity} title="Changes to this account">
          <ActivityList request={log} />
        </Section>
      )}
      {canLogins && (
        <Section icon={History} title="Sign-ins">
          <LoginTable request={logins} />
        </Section>
      )}
      {dialog && <Dialog kind={dialog} user={user} act={act} onClose={() => setDialog(null)} />}
    </div>
  )
}

export default function UserDetails() {
  const { id } = useParams()
  const { user: me } = useOutletContext()
  const request = useApi(/^\d+$/.test(id) ? `/users/${id}` : '/users/0')

  return (
    <div className="space-y-4 p-4 sm:p-6">
      <Link to="/dashboard/users" className="inline-flex items-center gap-1 text-[13px] font-semibold text-[#0b7a86] hover:underline">
        <ArrowLeft className="h-4 w-4" aria-hidden="true" /> All users
      </Link>
      <Loadable request={request}>{(user) => <Details key={user.id} user={user} me={me} onChange={request.reload} />}</Loadable>
    </div>
  )
}
