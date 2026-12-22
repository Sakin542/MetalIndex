import { useState } from 'react'
import { useOutletContext } from 'react-router-dom'
import { Settings as SettingsIcon, Save, Database, RotateCcw, Trash2, Download, CheckCircle2, KeyRound, Loader2 } from 'lucide-react'
import { useDB, db } from '../../data/store.js'
import { useCountries } from '../../data/countries.js'
import { changePassword, updateProfile } from '../../auth.js'
import { apiError } from '../../lib/api.js'
import { PANEL, INPUT, BTN, BTN_GHOST, BTN_DANGER, PageHeader, Field, download } from '../../components/dashboard/ui.jsx'

function Message({ ok, children }) {
  if (!children) return null
  return (
    <p role={ok ? 'status' : 'alert'} className={`text-[12.5px] font-medium ${ok ? 'text-leaf-700' : 'text-red-600'}`}>
      {children}
    </p>
  )
}

function ProfileForm({ user }) {
  const countries = useCountries()
  const [v, setV] = useState({
    name: user.name,
    organization: user.organization || '',
    department: user.department || '',
    country: user.country || '',
  })
  const [errors, setErrors] = useState({})
  const [result, setResult] = useState({ ok: false, message: '' })
  const [busy, setBusy] = useState(false)
  const set = (k) => (e) => {
    setV((s) => ({ ...s, [k]: e.target.value }))
    setErrors(({ [k]: _drop, ...rest }) => rest)
  }

  const save = async (e) => {
    e.preventDefault()
    const errs = {}
    if (!v.name.trim()) errs.name = 'Enter your name.'
    if (!v.organization.trim()) errs.organization = 'Enter your organization or institution.'
    if (!v.country) errs.country = 'Select your country.'
    setErrors(errs)
    if (Object.keys(errs).length) return
    setBusy(true)
    setResult({ ok: false, message: '' })
    try {
      setResult({ ok: true, message: (await updateProfile(v)).message })
    } catch (err) {
      const { message, errors: fieldErrors } = apiError(err)
      setErrors(fieldErrors)
      setResult({ ok: false, message })
    } finally {
      setBusy(false)
    }
  }

  return (
    <form onSubmit={save} noValidate className={`${PANEL} space-y-3.5 p-5`}>
      <h2 className="font-display text-[16px] font-semibold text-ink">Profile</h2>
      <Field label="Full name" required error={errors.name}>
        <input value={v.name} onChange={set('name')} autoComplete="name" className={INPUT} />
      </Field>
      <Field label="Email" hint={user.emailVerified ? 'Verified. Your sign-in email cannot be changed here.' : 'Not verified yet: check your inbox for the verification link.'}>
        <input value={user.email} disabled className={INPUT} />
      </Field>
      <Field label="Role" hint="Roles are assigned by an administrator.">
        <input value={user.role} disabled className={INPUT} />
      </Field>
      <Field label="Organization / Institution" required error={errors.organization}>
        <input value={v.organization} onChange={set('organization')} autoComplete="organization" className={INPUT} />
      </Field>
      <Field label="Department" error={errors.department}>
        <input value={v.department} onChange={set('department')} className={INPUT} />
      </Field>
      <Field label="Country" required error={errors.country}>
        <select value={v.country} onChange={set('country')} className={INPUT}>
          <option value="" disabled>Select your country</option>
          {countries.map(([code, name]) => (
            <option key={code} value={code}>{name}</option>
          ))}
        </select>
      </Field>
      <div className="flex flex-wrap items-center gap-3">
        <button type="submit" disabled={busy} className={BTN}>
          {busy ? <Loader2 className="h-4 w-4 animate-spin" /> : result.ok ? <CheckCircle2 className="h-4 w-4" /> : <Save className="h-4 w-4" />}
          {busy ? 'Saving...' : 'Save profile'}
        </button>
        <Message ok={result.ok}>{result.message}</Message>
      </div>
    </form>
  )
}

const EMPTY_PW = { current_password: '', password: '', password_confirmation: '' }

function PasswordForm() {
  const [v, setV] = useState(EMPTY_PW)
  const [errors, setErrors] = useState({})
  const [result, setResult] = useState({ ok: false, message: '' })
  const [busy, setBusy] = useState(false)
  const set = (k) => (e) => {
    setV((s) => ({ ...s, [k]: e.target.value }))
    setErrors(({ [k]: _drop, ...rest }) => rest)
  }

  const save = async (e) => {
    e.preventDefault()
    const errs = {}
    if (!v.current_password) errs.current_password = 'Enter your current password.'
    if (v.password.length < 12) errs.password = 'Use at least 12 characters with mixed case, a number and a symbol.'
    if (v.password !== v.password_confirmation) errs.password_confirmation = 'Passwords do not match.'
    setErrors(errs)
    if (Object.keys(errs).length) return
    setBusy(true)
    setResult({ ok: false, message: '' })
    try {
      setResult({ ok: true, message: (await changePassword(v)).message })
      setV(EMPTY_PW)
    } catch (err) {
      const { message, errors: fieldErrors } = apiError(err)
      setErrors(fieldErrors)
      setResult({ ok: false, message })
    } finally {
      setBusy(false)
    }
  }

  return (
    <form onSubmit={save} noValidate className={`${PANEL} space-y-3.5 p-5`}>
      <h2 className="flex items-center gap-2 font-display text-[16px] font-semibold text-ink">
        <KeyRound className="h-4.5 w-4.5" /> Change password
      </h2>
      <Field label="Current password" required error={errors.current_password}>
        <input type="password" value={v.current_password} onChange={set('current_password')} autoComplete="current-password" className={INPUT} />
      </Field>
      <Field label="New password" required error={errors.password} hint="At least 12 characters with upper- and lower-case letters, a number and a symbol.">
        <input type="password" value={v.password} onChange={set('password')} autoComplete="new-password" className={INPUT} />
      </Field>
      <Field label="Confirm new password" required error={errors.password_confirmation}>
        <input type="password" value={v.password_confirmation} onChange={set('password_confirmation')} autoComplete="new-password" className={INPUT} />
      </Field>
      <div className="flex flex-wrap items-center gap-3">
        <button type="submit" disabled={busy} className={BTN}>
          {busy ? <Loader2 className="h-4 w-4 animate-spin" /> : <KeyRound className="h-4 w-4" />} {busy ? 'Updating...' : 'Update password'}
        </button>
        <Message ok={result.ok}>{result.message}</Message>
      </div>
    </form>
  )
}

export default function Settings() {
  const d = useDB()
  const { user } = useOutletContext()

  const counts = [
    ['Projects', d.projects.length],
    ['Sampling sites', d.sites.length],
    ['Samples', d.samples.length],
    ['Lab results', d.measurements.length],
    ['Team members', d.users.length + 1],
  ]

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={SettingsIcon} title="Settings" desc="Your account, password and the data stored in this browser." />

      <div className="grid gap-5 lg:grid-cols-2">
        <div className="space-y-5">
          <ProfileForm user={user} />
          <PasswordForm />
        </div>

        <section className={`${PANEL} space-y-4 p-5`}>
          <h2 className="flex items-center gap-2 font-display text-[16px] font-semibold text-ink">
            <Database className="h-4.5 w-4.5" /> Data
          </h2>
          <p className="text-[13px] text-ink/65">
            Until the Laravel API is connected, everything is saved in this browser only.{' '}
            {d.sample && <strong className="text-[#9a5b22]">You are using the built-in sample dataset.</strong>}
          </p>
          <dl className="grid grid-cols-2 gap-2 sm:grid-cols-3">
            {counts.map(([k, n]) => (
              <div key={k} className="rounded-xl bg-mint/60 px-3 py-2">
                <dt className="text-[11.5px] text-ink/60">{k}</dt>
                <dd className="font-display text-[20px] font-bold text-ink">{n}</dd>
              </div>
            ))}
          </dl>
          <div className="flex flex-wrap gap-2 pt-1">
            <button
              type="button"
              className={BTN_GHOST}
              onClick={() => download('metalindex-backup.json', JSON.stringify({ ...d, exportedAt: new Date().toISOString() }, null, 2), 'application/json')}
            >
              <Download className="h-4 w-4" /> Export backup
            </button>
            <button type="button" className={BTN_GHOST} onClick={() => window.confirm('Replace all data with the built-in sample dataset?') && db.restoreSample()}>
              <RotateCcw className="h-4 w-4" /> Restore sample data
            </button>
            <button type="button" className={BTN_DANGER} onClick={() => window.confirm('Delete all projects, sites, samples and results from this browser? This cannot be undone.') && db.clear()}>
              <Trash2 className="h-4 w-4" /> Clear all data
            </button>
          </div>
        </section>
      </div>
    </div>
  )
}
