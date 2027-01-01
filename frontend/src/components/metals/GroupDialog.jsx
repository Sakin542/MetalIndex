import { useState } from 'react'
import { api } from '../../lib/api.js'
import { differences } from '../../lib/metals.js'
import { Field } from '../dashboard/ui.jsx'
import { FormDialog } from '../organization/parts.jsx'
import ConflictDialog from './ConflictDialog.jsx'
import { MetalChecks, useMetalNames } from './select.jsx'

const LABELS = { name: 'Name', description: 'Description', metal_ids: 'Metals' }
const valuesOf = (group) => ({ name: group?.name ?? '', description: group?.description ?? '', metal_ids: group?.metal_ids ?? [] })

/** A list of metals that somebody made for the organization. ids: what a new one starts with. */
export default function GroupDialog({ group, ids = [], onDone, onClose }) {
  const [base, setBase] = useState(group)
  const [start, setStart] = useState(() => (group ? valuesOf(group) : { ...valuesOf(null), metal_ids: ids }))
  const [conflict, setConflict] = useState(null)
  const names = useMetalNames()
  const send = async (values) => {
    try {
      return await (base ? api.put(`/metal-groups/${base.id}`, { ...values, version: base.version }) : api.post('/metal-groups', values))
    } catch (err) {
      if (err.response?.data?.code === 'edit_conflict') {
        const now = (await api.get('/metal-groups')).data.data.find((g) => g.id === base.id)
        if (now) setConflict({ now, mine: values })
      }
      throw err
    }
  }
  if (conflict) {
    const theirs = valuesOf(conflict.now)
    return (
      <ConflictDialog
        rows={differences(valuesOf(base), conflict.mine, theirs)} labelOf={(key) => LABELS[key]} show={(value, key) => (key === 'metal_ids' ? names(value) : value) || 'Empty'}
        onClose={() => { setStart(conflict.mine); setConflict(null) }}
        onApply={(taken) => { setStart({ ...conflict.mine, ...Object.fromEntries(taken.map((key) => [key, theirs[key]])) }); setBase(conflict.now); setConflict(null) }}
      />
    )
  }
  return (
    <FormDialog wide title={group ? `Change ${group.name}` : 'New saved group'} submitLabel="Save group" initial={start} send={send} onDone={onDone} onClose={onClose}>
      {({ values, errors, bind, set }) => (
        <>
          <Field label="Name" required error={errors.name} hint="For example what the group is for: drinking water of a project."><input maxLength={100} {...bind('name')} /></Field>
          <Field label="Description" error={errors.description}><input maxLength={500} {...bind('description')} /></Field>
          <MetalChecks label="Metals" value={values.metal_ids} onChange={(next) => set('metal_ids', next)} error={errors.metal_ids} />
          <p className="text-[12.5px] text-ink/70">A saved group is your own list. It is not a list of an authority, and it is always shown with who made it.</p>
        </>
      )}
    </FormDialog>
  )
}
