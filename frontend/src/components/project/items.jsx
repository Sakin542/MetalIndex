import { useApi } from '../../hooks/useApi.js'
import { Field, INPUT } from '../dashboard/ui.jsx'
import { Options } from '../organization/parts.jsx'

/** People of the project who can own an objective or milestone. current: shown even when they have left. */
export function OwnerField({ project, roles, value, onChange, error, current }) {
  const { data, error: failed } = useApi(`/projects/${project.id}/members`)
  const people = (data ?? []).filter((m) => roles.includes(m.member_role))
  return (
    <Field label="Owner" error={error ?? failed?.message} hint="The owner can report the status.">
      <select value={value ?? ''} onChange={(e) => onChange(e.target.value ? Number(e.target.value) : null)} className={INPUT} aria-invalid={!!error}>
        <option value="">Nobody</option>
        {current && !people.some((m) => m.id === current.id) && <option value={current.id}>{current.name}</option>}
        {people.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
      </select>
    </Field>
  )
}

/** The status as a select for whoever may report it. */
export function StatusSelect({ item, options, onChange, busy }) {
  return (
    <select aria-label={`Status of ${item.title}`} value={item.status} disabled={busy} onChange={(e) => onChange(e.target.value)} className={`${INPUT} w-36! py-1.5!`}>
      <Options list={options} />
    </select>
  )
}
