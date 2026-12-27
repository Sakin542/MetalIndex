import { useState } from 'react'
import { Pencil, Trash2, UserPlus, Users } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api } from '../../lib/api.js'
import { fmtDay, labelOf } from '../../lib/research.js'
import { PROJECT_ROLES, ROLE_HINT } from '../../lib/projects.js'
import { Badge, BTN, DataTable, Field, ICON_BTN, INPUT, TD, TH } from '../dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Section } from '../access/ui.jsx'
import { FormDialog, Options } from '../organization/parts.jsx'
import { RecordSelect, toBody } from '../research/fields.jsx'
import { useWorkspace } from '../research/context.js'

/** The first 50 names; the search asks for others. */
function PersonSelect({ project, value, onChange, error }) {
  const [search, setSearch] = useState('')
  return (
    <div className="space-y-1.5">
      <input type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Search by name" aria-label="Search by name" className={INPUT} />
      <RecordSelect key={search} label="Person" required path={`/projects/${project.id}/candidates`} params={{ search }} name={(u) => u.name} value={value} onChange={onChange} error={error} hint="Active members of the organization who are not in the project yet." empty="Invite people to the organization first." />
    </div>
  )
}

/** People and roles. An Owner or Organization Admin who is not a Project Manager can only name one. */
export default function People({ project, onChange }) {
  const { p } = useWorkspace()
  const request = useApi(`/projects/${project.id}/members`)
  const [dialog, setDialog] = useState(null)
  const [message, setMessage] = useState('')
  const manage = project.can.manage_members
  const name = !manage && project.can.name_manager
  const roles = manage ? PROJECT_ROLES : PROJECT_ROLES.slice(0, 1)
  const done = (body) => {
    setDialog(null)
    setMessage(body.message)
    request.reload()
    onChange?.()
  }
  const member = dialog?.member
  return (
    <div className="space-y-5">
      <Notice ok>{message}</Notice>
      {name && <p className="rounded-xl bg-mint px-4 py-3 text-[13px] text-ink">You can name a Project Manager here. The Project Manager adds the other people.</p>}
      <Section icon={Users} title="Researchers" action={(manage || name) && <button type="button" className={BTN} onClick={() => setDialog({ kind: 'save' })}><UserPlus className="h-4 w-4" aria-hidden="true" /> {manage ? 'Add person' : 'Name a Project Manager'}</button>}>
        <Loadable request={request}>
          {(people) => (
            <div className="overflow-x-auto">
              <DataTable>
                <thead className="border-b border-ink/8"><tr>{['Name', 'Role', 'Responsibility', 'Joined', ...(manage || name ? ['Actions'] : [])].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
                <tbody className="divide-y divide-ink/6">
                  {people.map((m) => (
                    <tr key={m.id}>
                      <td className={TD}><strong className="font-semibold">{m.name}</strong> {m.is_active === false && <Badge>No access now</Badge>}</td>
                      <td className={TD}>{labelOf(PROJECT_ROLES, m.member_role)}</td>
                      <td className={TD}>{m.responsibility ?? '–'}</td>
                      <td className={TD}>{fmtDay(m.joined_at, p)}</td>
                      {(manage || name) && (
                        <td className={TD}>
                          <span className="flex gap-1">
                            {(manage || m.member_role !== 'manager') && <button type="button" className={ICON_BTN} aria-label={manage ? `Edit ${m.name}` : `Make ${m.name} Project Manager`} onClick={() => setDialog({ kind: 'save', member: m })}><Pencil className="h-4 w-4" aria-hidden="true" /></button>}
                            {manage && <button type="button" className={ICON_BTN} aria-label={`Remove ${m.name}`} onClick={() => setDialog({ kind: 'remove', member: m })}><Trash2 className="h-4 w-4" aria-hidden="true" /></button>}
                          </span>
                        </td>
                      )}
                    </tr>
                  ))}
                </tbody>
              </DataTable>
            </div>
          )}
        </Loadable>
      </Section>
      {dialog?.kind === 'save' && (
        <FormDialog
          title={member ? member.name : manage ? 'Add a person' : 'Name a Project Manager'} submitLabel="Save"
          initial={{ user_id: member?.id ?? null, member_role: manage ? member?.member_role ?? 'researcher' : 'manager', responsibility: member?.responsibility ?? '', joined_at: member?.joined_at ?? project.today }}
          send={(values) => api.post(`/projects/${project.id}/members`, toBody(values))} onDone={done} onClose={() => setDialog(null)}
        >
          {({ values, errors, set, bind }) => (
            <>
              {!member && <PersonSelect project={project} value={values.user_id} error={errors.user_id} onChange={(id) => set('user_id', id)} />}
              <Field label="Role in this project" required error={errors.member_role} hint={ROLE_HINT[values.member_role]}><select {...bind('member_role')}><Options list={roles} /></select></Field>
              <Field label="Responsibility" error={errors.responsibility} hint="For example: field work in Savar."><input maxLength={500} {...bind('responsibility')} /></Field>
              <Field label="Joined on" error={errors.joined_at}><input type="date" {...bind('joined_at')} /></Field>
            </>
          )}
        </FormDialog>
      )}
      {dialog?.kind === 'remove' && (
        <ConfirmDialog
          title={`Remove ${member.name}?`} confirmLabel="Remove" danger consequences={['They no longer see this project and its data.', 'Their past work and their name on it stay. Their open tasks become free.']}
          onConfirm={async () => done((await api.delete(`/projects/${project.id}/members/${member.id}`)).data)} onClose={() => setDialog(null)}
        />
      )}
    </div>
  )
}
