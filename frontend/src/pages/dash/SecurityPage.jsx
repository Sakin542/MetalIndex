import { useState } from 'react'
import { useOutletContext } from 'react-router-dom'
import { History, KeyRound, Laptop, Loader2, LogOut, ShieldCheck, Smartphone } from 'lucide-react'
import { changePassword } from '../../auth.js'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { can, formatDate } from '../../lib/access.js'
import { passwordProblem } from '../../lib/password.js'
import { useCurrentOrganization } from '../../lib/workspace.js'
import { Badge, BTN, BTN_GHOST, PageHeader } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Pagination, PasswordField, Section } from '../../components/access/ui.jsx'
import { LoginTable } from '../../components/access/logs.jsx'
import { Devices } from '../field/Phone.jsx'

const EMPTY = { current_password: '', password: '', password_confirmation: '' }

function PasswordForm({ onChanged }) {
  const [v, setV] = useState(EMPTY)
  const [errors, setErrors] = useState({})
  const [result, setResult] = useState({ ok: false, message: '' })
  const [busy, setBusy] = useState(false)
  const set = (k) => (value) => {
    setV((s) => ({ ...s, [k]: value }))
    setErrors(({ [k]: _drop, ...rest }) => rest)
  }

  const save = async (e) => {
    e.preventDefault()
    const errs = {}
    if (!v.current_password) errs.current_password = 'Enter your current password.'
    const problem = passwordProblem(v.password)
    if (problem) errs.password = problem
    if (v.password !== v.password_confirmation) errs.password_confirmation = 'Passwords do not match.'
    setErrors(errs)
    if (Object.keys(errs).length) return
    setBusy(true)
    setResult({ ok: false, message: '' })
    try {
      setResult({ ok: true, message: (await changePassword(v)).message })
      setV(EMPTY)
      onChanged()
    } catch (err) {
      const { message, errors: fields } = apiError(err)
      setErrors(fields)
      if (!Object.keys(fields).length) setResult({ ok: false, message })
    } finally {
      setBusy(false)
    }
  }

  return (
    <form onSubmit={save} noValidate className="space-y-3.5 p-5 pt-3">
      <PasswordField label="Current password" value={v.current_password} onChange={set('current_password')} error={errors.current_password} />
      <PasswordField label="New password" value={v.password} onChange={set('password')} error={errors.password} autoComplete="new-password" hint="At least 12 characters with upper- and lower-case letters, a number and a symbol." />
      <PasswordField label="Confirm new password" value={v.password_confirmation} onChange={set('password_confirmation')} error={errors.password_confirmation} autoComplete="new-password" />
      <Notice ok={result.ok}>{result.message}</Notice>
      <button type="submit" disabled={busy} className={BTN}>
        {busy ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <KeyRound className="h-4 w-4" aria-hidden="true" />} Change password
      </button>
      <p className="text-[12px] text-ink/60">Changing your password signs out all your other devices.</p>
    </form>
  )
}

export default function SecurityPage() {
  const [page, setPage] = useState(1)
  const devices = useApi('/auth/devices')
  const history = useApi('/auth/login-history', { page, per_page: 10 })
  const { user } = useOutletContext()
  const organization = useCurrentOrganization()
  const [target, setTarget] = useState(null) // a device, or 'all'
  const [message, setMessage] = useState('')

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={ShieldCheck} title="Security" desc="Your password, signed-in devices and login history." />
      <div className="grid gap-5 xl:grid-cols-2">
        <Section
          icon={Laptop}
          title="Signed-in devices"
          action={(
            <button type="button" className={BTN_GHOST} onClick={() => setTarget('all')}><LogOut className="h-4 w-4" aria-hidden="true" /> Sign out all others</button>
          )}
        >
          <div className="flex flex-1 flex-col gap-3 p-4 sm:p-5">
            <Notice ok>{message}</Notice>
            <Loadable request={devices}>
              {(rows) => (
                <ul className="divide-y divide-ink/8">
                  {rows.map((d) => (
                    <li key={d.id} className="flex flex-wrap items-center gap-3 py-3 text-[13.5px] text-ink first:pt-0">
                      <Laptop className="h-5 w-5 shrink-0 text-ink/60" aria-hidden="true" />
                      <span className="min-w-0 flex-1">
                        <strong>{d.device}</strong> {d.is_current && <Badge tone="green">This device</Badge>}
                        <span className="block text-[12px] text-ink/60">{d.ip_address} · last active {formatDate(d.last_active_at)}</span>
                      </span>
                      {!d.is_current && <button type="button" className={BTN_GHOST} onClick={() => setTarget(d)}>Sign out</button>}
                    </li>
                  ))}
                </ul>
              )}
            </Loadable>
            <p className="mt-auto text-[12.5px] text-ink/65">Devices that have been idle for a while are not listed, but may still remember you. “Sign out all others” includes them.</p>
          </div>
        </Section>
        <Section icon={KeyRound} title="Change password"><PasswordForm onChanged={devices.reload} /></Section>
      </div>
      {organization && can(user, 'field.collect') && <Section icon={Smartphone} title="Phones with Field Mode"><div className="space-y-3 p-4 text-[13.5px] sm:p-5"><Devices organizationId={organization} /></div></Section>}
      <Section icon={History} title="Login history">
        <p className="px-5 py-3 text-[12.5px] text-ink/60">See a login you do not recognize? Change your password.</p>
        <LoginTable request={history} />
        <Pagination meta={history.meta} onPage={setPage} />
      </Section>
      {target && (
        <ConfirmDialog
          title={target === 'all' ? 'Sign out all other devices?' : `Sign out ${target.device}?`}
          confirmLabel="Sign out"
          danger
          consequences={['Unsaved work there is lost.', 'All other devices that remember you ask for the password again.', 'This device stays signed in.']}
          onConfirm={async () => {
            const { data } = await api.delete(target === 'all' ? '/auth/devices' : `/auth/devices/${target.id}`)
            setTarget(null)
            setMessage(data.message)
            devices.reload()
          }}
          onClose={() => setTarget(null)}
        />
      )}
    </div>
  )
}
