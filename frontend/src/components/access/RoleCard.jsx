import { useState } from 'react'
import { KeyRound } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { formatDate, REQUEST_STATUS } from '../../lib/access.js'
import { BTN, Field, INPUT } from '../dashboard/ui.jsx'
import { Loadable, Notice, Section, StatusBadge } from './ui.jsx'

const IDLE = { ok: false, message: '' }

/** The role of the user, and asking for a higher one. */
export default function RoleCard({ user }) {
  const request = useApi('/auth/role-requests')
  const [role, setRole] = useState('')
  const [reason, setReason] = useState('')
  const [errors, setErrors] = useState({})
  const [result, setResult] = useState(IDLE)
  const [busy, setBusy] = useState(false)

  const submit = async (e) => {
    e.preventDefault()
    setBusy(true)
    setErrors({})
    setResult(IDLE)
    try {
      const { data } = await api.post('/auth/role-requests', { role, reason })
      setResult({ ok: true, message: data.message })
      setReason('')
      request.reload()
    } catch (err) {
      const { message, errors: fields } = apiError(err)
      setErrors(fields)
      if (!Object.keys(fields).length) setResult({ ok: false, message })
    } finally {
      setBusy(false)
    }
  }

  return (
    <Section icon={KeyRound} title="Role">
      <div id="role" className="space-y-3.5 p-5 pt-3 text-[13px] text-ink">
        <p>Your role is <strong>{user.role ?? 'not set'}</strong>. Only an administrator can change it.</p>
        <Notice ok={result.ok}>{result.message}</Notice>
        <Loadable request={request}>
          {({ requests, requestable_roles: roles }) => {
            const waiting = requests.some((r) => r.status === 'pending')
            return (
              <>
                {roles.length > 0 && !waiting && (
                  <form onSubmit={submit} noValidate className="space-y-3.5">
                    <Field label="Request a higher role" error={errors.role} hint={roles.find((r) => r.value === role)?.description}>
                      <select value={role} onChange={(e) => setRole(e.target.value)} className={INPUT}>
                        <option value="">Choose a role</option>
                        {roles.map((r) => <option key={r.value} value={r.value}>{r.label}</option>)}
                      </select>
                    </Field>
                    <Field label="Why do you need it?" error={errors.reason} hint="At least 10 characters. Administrators read this.">
                      <textarea rows={3} maxLength={1000} value={reason} onChange={(e) => setReason(e.target.value)} className={INPUT} />
                    </Field>
                    <button type="submit" className={BTN} disabled={busy || !role || reason.trim().length < 10 || !user.emailVerified}>Send request</button>
                    {!user.emailVerified && <p className="text-[12px] text-ink/60">Verify your email address first.</p>}
                  </form>
                )}
                {requests.length > 0 && (
                  <ul className="mt-3 divide-y divide-ink/6 border-t border-ink/6">
                    {requests.map((r) => (
                      <li key={r.id} className="py-2.5">
                        <StatusBadge map={REQUEST_STATUS} value={r.status} /> {r.requested_role_label} <span className="text-ink/55">· {formatDate(r.created_at, false)}</span>
                        {r.review_note && <span className="mt-1 block text-ink/70">Answer: {r.review_note}</span>}
                      </li>
                    ))}
                  </ul>
                )}
              </>
            )
          }}
        </Loadable>
      </div>
    </Section>
  )
}
