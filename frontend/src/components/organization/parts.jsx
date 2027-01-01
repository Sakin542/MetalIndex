import { useId, useState } from 'react'
import { Building2, Loader2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput } from '../../hooks/useListParams.js'
import { apiError } from '../../lib/api.js'
import { Badge, BTN, BTN_GHOST, Field, INPUT, Modal } from '../dashboard/ui.jsx'
import { Avatar, Notice } from '../access/ui.jsx'
import { ORG_ROLES, ROLE_TONE } from '../../lib/organizations.js'

export function OrganizationLogo({ org, className = 'h-11 w-11 text-[15px]' }) {
  if (org.logo_url) return <Avatar name={org.name} photoUrl={org.logo_url} className={className} />
  return (
    <span aria-hidden="true" className={`${className} grid shrink-0 place-items-center rounded-full bg-leaf-600 text-white`}>
      <Building2 className="h-1/2 w-1/2" />
    </span>
  )
}

export function RoleBadge({ role, label }) {
  return <Badge tone={ROLE_TONE[role]}>{label ?? ORG_ROLES.find(([value]) => value === role)?.[1] ?? role}</Badge>
}

/**
 * Values, field errors and submitting of a form.
 * send(values) returns the request promise; onDone(response body) runs after it.
 */
export function useForm(initial, send, onDone) {
  const [values, setValues] = useState(initial)
  const [errors, setErrors] = useState({})
  const [failure, setFailure] = useState('')
  const [busy, setBusy] = useState(false)

  const set = (key, value) => {
    setValues((v) => ({ ...v, [key]: value }))
    setErrors((all) => Object.fromEntries(Object.entries(all).filter(([name]) => name.split('.')[0] !== key)))
  }
  const submit = async (e) => {
    e.preventDefault()
    e.stopPropagation() // see ConfirmDialog
    setBusy(true)
    setErrors({})
    setFailure('')
    try {
      const { data } = await send(values)
      setBusy(false)
      onDone(data)
    } catch (err) {
      const { message, errors: fields } = apiError(err)
      // allowed_email_domains.0 belongs to allowed_email_domains
      const known = Object.entries(fields).map(([key, text]) => [key.split('.')[0], text])
      setErrors({ ...Object.fromEntries(known), ...fields })
      setFailure(known.some(([key]) => !(key in initial)) || !known.length ? message : '')
      setBusy(false)
    }
  }
  /** Props of an input or select. */
  const bind = (key) => ({ value: values[key] ?? '', onChange: (e) => set(key, e.target.value), className: INPUT, 'aria-invalid': !!errors[key] })
  return { values, errors, failure, busy, set, submit, bind }
}

export function Options({ list }) {
  return list.map(([value, label]) => <option key={value} value={value}>{label}</option>)
}

/** A form in a dialog. children(form) renders the fields. clear: says that it is being sent, and that it was not saved. */
export function FormDialog({ title, submitLabel, initial, send, onDone, onClose, wide, clear = false, children }) {
  const form = useForm(initial, send, onDone)
  const id = useId()
  return (
    <Modal
      title={title}
      wide={wide}
      onClose={form.busy ? () => {} : onClose}
      footer={
        <>
          <button type="button" className={BTN_GHOST} onClick={onClose} disabled={form.busy}>Cancel</button>
          <button type="submit" form={id} className={BTN} disabled={form.busy}>
            {form.busy && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} {clear && form.busy ? 'Sending…' : clear && form.failure ? 'Try again' : submitLabel}
          </button>
        </>
      }
    >
      <form id={id} onSubmit={form.submit} noValidate className="space-y-3.5">
        <Notice>{form.failure && (clear ? `Not saved. ${form.failure}` : form.failure)}</Notice>
        {children(form)}
      </form>
    </Modal>
  )
}

/** Active departments. only: IDs to offer, e.g. those a Department Head leads. current: shown even if it is not in the list. */
export function DepartmentField({ orgId, label = 'Department', value, onChange, error, hint, required = false, only, current }) {
  const request = useApi(`/organizations/${orgId}/departments`, { status: 'active', per_page: 100 })
  const departments = (request.data ?? []).filter((d) => !only || only.includes(d.id))
  const missing = current && !departments.some((d) => d.id === current.id)
  return (
    <Field label={label} error={error ?? request.error?.message} hint={hint} required={required}>
      <select value={value ?? ''} onChange={(e) => onChange(e.target.value === '' ? null : Number(e.target.value))} className={INPUT}>
        <option value="">{required ? 'Choose a department' : 'No department'}</option>
        {missing && <option value={current.id}>{current.name}</option>}
        {departments.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
      </select>
    </Field>
  )
}

/** Finds an active member by name. exclude(member) hides people who cannot be chosen. */
export function MemberField({ orgId, label, value, onChange, error, hint, required = false, current, exclude }) {
  const [term, setTerm] = useState('')
  const [text, setText] = useDebouncedInput(term, setTerm)
  const request = useApi(`/organizations/${orgId}/members`, { status: 'active', per_page: 50, search: term })
  const [chosen, setChosen] = useState(current ?? null)
  const members = (request.data ?? []).filter((m) => !exclude?.(m))
  const more = (request.meta?.total ?? 0) > (request.data?.length ?? 0)
  const keep = chosen && value === chosen.id && !members.some((m) => m.id === chosen.id)
  return (
    <fieldset className="space-y-1.5">
      <legend className="text-[12.5px] font-semibold text-ink">{label}{required && <span className="text-red-500"> *</span>}</legend>
      <input type="search" value={text} onChange={(e) => setText(e.target.value)} placeholder="Search by name" aria-label={`Search: ${label}`} className={INPUT} />
      <select
        aria-label={label}
        aria-invalid={!!error}
        value={value ?? ''}
        onChange={(e) => {
          const id = e.target.value === '' ? null : Number(e.target.value)
          setChosen(members.find((m) => m.id === id) ?? null)
          onChange(id)
        }}
        className={INPUT}
      >
        <option value="">{required ? 'Choose a member' : 'Nobody'}</option>
        {keep && <option value={chosen.id}>{chosen.name}</option>}
        {members.map((m) => <option key={m.id} value={m.id}>{m.name}{m.is_me ? ' (you)' : ''}</option>)}
      </select>
      {error || request.error ? (
        <span role="alert" className="block text-[11.5px] text-red-600">{error ?? request.error.message}</span>
      ) : (
        (more || hint) && <span className="block text-[11.5px] text-ink/55">{more ? 'There are more people. Search for the name.' : hint}</span>
      )}
    </fieldset>
  )
}
