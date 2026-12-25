import { useCallback, useState } from 'react'
import { Link, useOutletContext } from 'react-router-dom'
import { Building2, MailPlus, PauseCircle, PlayCircle, ShieldCheck, Trash2, Users } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { api } from '../../lib/api.js'
import { BTN, BTN_GHOST, DataTable, Empty, Field, INPUT, PageHeader, PANEL, SearchBox, TD, TH } from '../../components/dashboard/ui.jsx'
import { Avatar, ConfirmDialog, Loadable, Notice, Pagination, PasswordField, StatusBadge } from '../../components/access/ui.jsx'
import { DepartmentField, FormDialog, Options, RoleBadge } from '../../components/organization/parts.jsx'
import { INVITE_ROLES, MEMBER_STATUS, ORG_ROLES, orgCan, orgDate, supervises } from '../../lib/organizations.js'

function RoleDialog({ org, member, onDone, onClose }) {
  const roles = org.my_role === 'owner' ? ORG_ROLES : INVITE_ROLES
  return (
    <FormDialog
      title={`Role of ${member.name}`} submitLabel="Change role" initial={{ role: member.role, current_password: '' }}
      send={({ role, current_password: password }) => api.put(`/organizations/${org.id}/members/${member.id}/role`, { role, ...(role === 'owner' ? { current_password: password } : {}) })}
      onDone={onDone} onClose={onClose}
    >
      {({ values, errors, bind, set }) => (
        <>
          <Field label="Role" required error={errors.role} hint={values.role === 'department_head' ? 'They become the head of their main department.' : undefined}>
            <select {...bind('role')}><Options list={roles} /></select>
          </Field>
          {values.role === 'owner' && (
            <>
              <Notice>An Owner can do everything, including archiving the organization and removing you.</Notice>
              <PasswordField value={values.current_password} onChange={(v) => set('current_password', v)} error={errors.current_password} />
            </>
          )}
        </>
      )}
    </FormDialog>
  )
}

const ACTIONS = {
  suspend: { title: 'Suspend', label: 'Suspend membership', danger: true, send: (url) => api.post(`${url}/suspend`), text: ['They lose access to this organization until you reactivate them.', 'Their account and their other organizations are not affected.'] },
  reactivate: { title: 'Reactivate', label: 'Reactivate', send: (url) => api.post(`${url}/reactivate`), text: ['They can work in this organization again.'] },
  remove: { title: 'Remove', label: 'Remove member', danger: true, send: (url) => api.delete(url), text: ['They lose access to this organization and leave its teams.', 'Their past work and its history are kept.', 'To come back they need a new invitation.'] },
}

export default function OrgMembers() {
  const { user, org, reloadOrg } = useOutletContext()
  const url = `/organizations/${org.id}/members`
  const [params, setParams] = useListParams({ search: '', role: '', department: '', team: '', status: '' })
  const request = useApi(url, params)
  const departments = useApi(`/organizations/${org.id}/departments`, { per_page: 100 })
  const teams = useApi(`/organizations/${org.id}/teams`, { per_page: 100 })
  const commitSearch = useCallback((search) => setParams({ search }), [setParams])
  const [search, setSearch] = useDebouncedInput(params.search, commitSearch)
  const [dialog, setDialog] = useState(null) // { kind, member }
  const [message, setMessage] = useState('')
  const details = supervises(org, user)
  const manages = orgCan(org, 'members.update')

  const close = () => setDialog(null)
  const done = ({ message: text }) => {
    close()
    setMessage(text)
    request.reload()
    reloadOrg()
  }
  const { kind, member } = dialog ?? {}
  const action = ACTIONS[kind]
  const button = (m, key, Icon, label, name) => (
    <button type="button" className={`${BTN_GHOST} px-2.5 py-1.5 text-[12px]`} onClick={() => setDialog({ kind: key, member: m })} aria-label={`${name} ${m.name}`}>
      <Icon className="h-3.5 w-3.5" aria-hidden="true" /> {label}
    </button>
  )
  const names = (list) => (list.data ?? []).map((x) => [x.id, x.name])

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Users} title="Members" desc="People who belong to this organization.">
        {orgCan(org, 'members.invite') && <Link to={`/dashboard/organizations/${org.id}/invitations?new=1`} className={BTN}><MailPlus className="h-4 w-4" aria-hidden="true" /> Invite member</Link>}
      </PageHeader>
      <Notice ok>{message}</Notice>
      <section className={PANEL} aria-label="Members">
        <div className="flex flex-wrap gap-2 border-b border-ink/8 p-4">
          <SearchBox value={search} onChange={setSearch} placeholder={details ? 'Name or email' : 'Name'} />
          <select aria-label="Role" value={params.role} onChange={(e) => setParams({ role: e.target.value })} className={`${INPUT} sm:w-44`}>
            <option value="">All roles</option><Options list={ORG_ROLES} />
          </select>
          <select aria-label="Department" value={params.department} onChange={(e) => setParams({ department: e.target.value })} className={`${INPUT} sm:w-44`}>
            <option value="">All departments</option><Options list={names(departments)} />
          </select>
          <select aria-label="Team" value={params.team} onChange={(e) => setParams({ team: e.target.value })} className={`${INPUT} sm:w-44`}>
            <option value="">All teams</option><Options list={names(teams)} />
          </select>
          {details && (
            <select aria-label="Status" value={params.status} onChange={(e) => setParams({ status: e.target.value })} className={`${INPUT} sm:w-44`}>
              <option value="">Current members</option><Options list={Object.entries(MEMBER_STATUS).map(([value, [label]]) => [value, label])} />
            </select>
          )}
        </div>
        <Loadable request={request} empty={<Empty icon={Users} title="No members found">Change the search or the filters.</Empty>}>
          {(rows) => (
            <div className="overflow-x-auto">
              <DataTable className={`${details ? 'min-w-260 dash-table-tall' : 'min-w-120'}`}>
                <thead className="border-b border-ink/8">
                  <tr>{['Name', 'Role', 'Department', ...(details ? ['Status', 'Joined'] : []), ...(manages ? ['Actions'] : [])].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr>
                </thead>
                <tbody className="divide-y divide-ink/6">
                  {rows.map((m) => (
                    <tr key={m.id}>
                      <td className={TD}>
                        <span className="flex items-center gap-2.5">
                          <Avatar name={m.name} />
                          <span className="min-w-0">
                            <span className="block font-semibold">{m.name}</span>
                            {m.is_me && <span className="block text-[11.5px] text-leaf-700">This is you</span>}
                            {m.email && <span className="block break-all text-[12px] text-ink/60">{m.email}</span>}
                          </span>
                        </span>
                      </td>
                      <td className={TD}><RoleBadge role={m.role} /></td>
                      <td className={TD}>{m.department?.name ?? '–'}</td>
                      {details && <td className={TD}><StatusBadge map={MEMBER_STATUS} value={m.status} /></td>}
                      {details && <td className={`${TD} whitespace-nowrap`}>{orgDate(m.joined_at, org.preferences)}{m.ended_at && <span className="block text-[11.5px] text-ink/55">until {orgDate(m.ended_at, org.preferences)}</span>}</td>}
                      {manages && (
                        <td className={TD}>
                          <span className="flex flex-wrap gap-1.5">
                            {m.can_update && button(m, 'role', ShieldCheck, 'Role', 'Change role of')}
                            {m.can_update && button(m, 'department', Building2, 'Department', 'Change department of')}
                            {m.can_update && (m.status === 'active' ? button(m, 'suspend', PauseCircle, 'Suspend', 'Suspend') : button(m, 'reactivate', PlayCircle, 'Reactivate', 'Reactivate'))}
                            {m.can_remove && button(m, 'remove', Trash2, 'Remove', 'Remove')}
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
        <Pagination meta={request.meta} onPage={(page) => setParams({ page })} />
      </section>

      {kind === 'role' && <RoleDialog org={org} member={member} onDone={done} onClose={close} />}
      {kind === 'department' && (
        <FormDialog
          title={`Main department of ${member.name}`} submitLabel="Save" initial={{ department_id: member.department?.id ?? null }}
          send={(values) => api.put(`${url}/${member.id}/department`, values)} onDone={done} onClose={close}
        >
          {({ values, errors, set }) => <DepartmentField orgId={org.id} value={values.department_id} onChange={(id) => set('department_id', id)} error={errors.department_id} current={member.department} />}
        </FormDialog>
      )}
      {action && (
        <ConfirmDialog
          title={`${action.title} ${member.name}?`} confirmLabel={action.label} danger={action.danger} consequences={action.text}
          onConfirm={async () => done((await action.send(`${url}/${member.id}`)).data)} onClose={close}
        />
      )}
    </div>
  )
}
