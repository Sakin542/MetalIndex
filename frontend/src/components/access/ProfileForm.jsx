import { useState } from 'react'
import { Loader2, Save } from 'lucide-react'
import { useCountries } from '../../data/countries.js'
import { apiError } from '../../lib/api.js'
import { BTN, Field, INPUT } from '../dashboard/ui.jsx'
import { Notice } from './ui.jsx'

const FIELDS = ['name', 'organization', 'department', 'research_field', 'orcid', 'country']

/** Profile fields, for the own profile and for an administrator editing a user. onSave returns { message }. */
export default function ProfileForm({ profile, onSave }) {
  const countries = useCountries()
  const [v, setV] = useState(() => Object.fromEntries(FIELDS.map((k) => [k, profile[k] ?? ''])))
  const [errors, setErrors] = useState({})
  const [result, setResult] = useState({ ok: false, message: '' })
  const [busy, setBusy] = useState(false)
  const bind = (k) => ({
    value: v[k],
    className: INPUT,
    'aria-invalid': !!errors[k],
    onChange: (e) => {
      setV((s) => ({ ...s, [k]: e.target.value }))
      setErrors(({ [k]: _drop, ...rest }) => rest)
      setResult({ ok: false, message: '' })
    },
  })

  const save = async (e) => {
    e.preventDefault()
    const errs = {}
    if (!v.name.trim()) errs.name = 'Enter a name.'
    if (!v.organization.trim()) errs.organization = 'Enter an organization or institution.'
    if (!v.country) errs.country = 'Select a country.'
    setErrors(errs)
    if (Object.keys(errs).length) return
    setBusy(true)
    try {
      setResult({ ok: true, message: (await onSave(v)).message })
    } catch (err) {
      const { message, errors: fields } = apiError(err)
      setErrors(fields)
      setResult({ ok: false, message: Object.keys(fields).length ? 'Please correct the highlighted fields.' : message })
    } finally {
      setBusy(false)
    }
  }

  return (
    <form onSubmit={save} noValidate className="space-y-3.5">
      <div className="grid gap-3.5 sm:grid-cols-2">
        <Field label="Full name" required error={errors.name}><input autoComplete="name" {...bind('name')} /></Field>
        <Field label="Organization / Institution" required error={errors.organization}><input autoComplete="organization" {...bind('organization')} /></Field>
        <Field label="Department" error={errors.department}><input {...bind('department')} /></Field>
        <Field label="Research field" error={errors.research_field}><input placeholder="e.g. Sediment geochemistry" {...bind('research_field')} /></Field>
        <Field label="ORCID iD" error={errors.orcid} hint="16 digits, like 0000-0002-1825-0097."><input inputMode="text" {...bind('orcid')} /></Field>
        <Field label="Country" required error={errors.country}>
          <select autoComplete="country" {...bind('country')}>
            <option value="" disabled>Select a country</option>
            {countries.map(([code, name]) => <option key={code} value={code}>{name}</option>)}
          </select>
        </Field>
      </div>
      <Notice ok={result.ok}>{result.message}</Notice>
      <button type="submit" disabled={busy} className={BTN}>
        {busy ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <Save className="h-4 w-4" aria-hidden="true" />} Save profile
      </button>
    </form>
  )
}
