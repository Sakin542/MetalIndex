import { useRef, useState } from 'react'
import { useOutletContext } from 'react-router-dom'
import { Camera, KeyRound, Loader2, Mail, Trash2, UserRound } from 'lucide-react'
import { cancelEmailChange, changeEmail, removePhoto, updateProfile, uploadPhoto } from '../../auth.js'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { formatDate, REQUEST_STATUS } from '../../lib/access.js'
import { Badge, BTN, BTN_GHOST, Field, INPUT, PageHeader } from '../../components/dashboard/ui.jsx'
import { Avatar, Loadable, Notice, PasswordField, Section, StatusBadge } from '../../components/access/ui.jsx'
import ProfileForm from '../../components/access/ProfileForm.jsx'

const IDLE = { ok: false, message: '' }

function PhotoCard({ user }) {
  const input = useRef(null)
  const [busy, setBusy] = useState(false)
  const [result, setResult] = useState(IDLE)

  const run = async (request) => {
    setBusy(true)
    setResult(IDLE)
    try {
      setResult({ ok: true, message: (await request()).message })
    } catch (err) {
      setResult({ ok: false, message: apiError(err).message })
    } finally {
      setBusy(false)
      if (input.current) input.current.value = ''
    }
  }
  const choose = (file) => {
    if (!file) return
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) return setResult({ ok: false, message: 'The photo must be a JPG, PNG or WebP image.' })
    if (file.size > 2 * 1024 * 1024) return setResult({ ok: false, message: 'The photo must not be larger than 2 MB.' })
    return run(() => uploadPhoto(file))
  }

  return (
    <Section icon={Camera} title="Photo">
      <div className="space-y-3 p-5 pt-3">
        <div className="flex flex-wrap items-center gap-4">
          <Avatar name={user.name} photoUrl={user.photo_url} className="h-20 w-20 text-[24px]" />
          <div className="flex flex-wrap gap-2">
            <input ref={input} id="photo" type="file" accept="image/jpeg,image/png,image/webp" className="peer sr-only" onChange={(e) => choose(e.target.files[0])} disabled={busy} />
            <label htmlFor="photo" className={`${BTN_GHOST} cursor-pointer peer-focus-visible:ring-2 peer-focus-visible:ring-leaf-600`}>
              {busy ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <Camera className="h-4 w-4" aria-hidden="true" />} {user.photo_url ? 'Change photo' : 'Upload photo'}
            </label>
            {user.photo_url && (
              <button type="button" className={BTN_GHOST} disabled={busy} onClick={() => run(removePhoto)}>
                <Trash2 className="h-4 w-4" aria-hidden="true" /> Remove
              </button>
            )}
          </div>
        </div>
        <p className="text-[12px] text-ink/60">JPG, PNG or WebP, up to 2 MB. Seen by you and by administrators.</p>
        <Notice ok={result.ok}>{result.message}</Notice>
      </div>
    </Section>
  )
}

function EmailCard({ user }) {
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [errors, setErrors] = useState({})
  const [result, setResult] = useState(IDLE)
  const [busy, setBusy] = useState(false)

  const run = async (request) => {
    setBusy(true)
    setErrors({})
    setResult(IDLE)
    try {
      setResult({ ok: true, message: (await request()).message })
      setEmail('')
      setPassword('')
    } catch (err) {
      const { message, errors: fields } = apiError(err)
      setErrors(fields)
      if (!Object.keys(fields).length) setResult({ ok: false, message })
    } finally {
      setBusy(false)
    }
  }

  return (
    <Section icon={Mail} title="Email address">
      <form
        noValidate
        className="space-y-3.5 p-5 pt-3"
        onSubmit={(e) => {
          e.preventDefault()
          run(() => changeEmail({ email: email.trim(), current_password: password }))
        }}
      >
        <p className="break-all text-[13px] text-ink">
          {user.email} <Badge tone={user.emailVerified ? 'green' : 'yellow'}>{user.emailVerified ? 'Verified' : 'Not verified'}</Badge>
        </p>
        {user.pending_email && (
          <p className="rounded-xl bg-[#fdf6e6] px-3.5 py-2.5 text-[13px] text-[#8a5a1e]">
            Waiting for you to open the link sent to <strong className="break-all">{user.pending_email}</strong>.{' '}
            <button type="button" className="font-semibold underline" disabled={busy} onClick={() => run(cancelEmailChange)}>Cancel change</button>
          </p>
        )}
        <Field label="New email address" required error={errors.email} hint="We send a link to the new address. Until you open it, nothing changes.">
          <input type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} className={INPUT} />
        </Field>
        <PasswordField value={password} onChange={setPassword} error={errors.current_password} />
        <Notice ok={result.ok}>{result.message}</Notice>
        <button type="submit" className={BTN} disabled={busy || !email || !password}>Send confirmation link</button>
      </form>
    </Section>
  )
}

function RoleCard({ user }) {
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

export default function ProfilePage() {
  const { user } = useOutletContext()
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={UserRound} title="My profile" desc="Your details, email address and role." />
      <div className="grid items-start gap-5 xl:grid-cols-2">
        <div className="space-y-5">
          <PhotoCard user={user} />
          <Section icon={UserRound} title="Details">
            <div className="p-5 pt-3"><ProfileForm profile={user} onSave={updateProfile} /></div>
          </Section>
        </div>
        <div className="space-y-5">
          <EmailCard user={user} />
          <RoleCard user={user} />
        </div>
      </div>
    </div>
  )
}
