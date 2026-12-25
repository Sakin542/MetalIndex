import { useCallback, useState } from 'react'
import { useOutletContext, useSearchParams } from 'react-router-dom'
import { MailPlus, Send, XCircle } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { api } from '../../lib/api.js'
import { INVITATION_STATUS } from '../../lib/access.js'
import { BTN, BTN_GHOST, DataTable, Empty, Field, INPUT, PageHeader, PANEL, SearchBox, TD, TH } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Pagination, StatusBadge } from '../../components/access/ui.jsx'
import { DepartmentField, FormDialog, Options } from '../../components/organization/parts.jsx'
import { INVITE_ROLES, orgCan, orgDate, supervises } from '../../lib/organizations.js'
import AccessDenied from '../dash/AccessDenied.jsx'

function InviteDialog({ org, onDone, onClose }) {
  // '' = the default role from the settings
  return (
    <FormDialog
      title={`Invite to ${org.name}`} submitLabel="Send invitation" initial={{ email: '', role: '', department_id: null }}
      send={(values) => api.post(`/organizations/${org.id}/invitations`, {
        email: values.email.trim(), ...(values.role ? { role: values.role } : {}), ...(values.department_id ? { department_id: values.department_id } : {}),
      })}
      onDone={onDone} onClose={onClose}
    >
      {({ values, errors, bind, set }) => (
        <>
          <p className="text-[13px] text-ink/70">They get an email with a link that works once. People who have an account log in to accept; others create one.</p>
          <Field label="Email address" required error={errors.email}><input type="email" autoComplete="off" {...bind('email')} /></Field>
          <Field label="Role" error={errors.role}>
            <select {...bind('role')}><option value="">Default role from the settings</option><Options list={INVITE_ROLES} /></select>
          </Field>
          <DepartmentField
            orgId={org.id} label={values.role === 'department_head' ? 'Department they will head' : 'Department (optional)'} required={values.role === 'department_head'}
            value={values.department_id} onChange={(id) => set('department_id', id)} error={errors.department_id}
          />
        </>
      )}
    </FormDialog>
  )
}

function Invitations({ org }) {
  const [urlParams, setUrlParams] = useSearchParams()
  const [params, setParams] = useListParams({ search: '', status: '' })
  const url = `/organizations/${org.id}/invitations`
  const request = useApi(url, params)
  const commitSearch = useCallback((search) => setParams({ search }), [setParams])
  const [search, setSearch] = useDebouncedInput(params.search, commitSearch)
  const mayInvite = orgCan(org, 'members.invite')
  const [inviting, setInviting] = useState(urlParams.get('new') === '1')
  const [pending, setPending] = useState(null) // { action, invitation }
  const [result, setResult] = useState({ ok: true, message: '' })

  const closeInvite = () => {
    setInviting(false)
    setUrlParams((p) => { p.delete('new'); return p }, { replace: true })
  }
  const done = ({ message, data }) => {
    setResult({ ok: data?.email_sent !== false, message })
    request.reload()
  }
  const { action, invitation } = pending ?? {}

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={MailPlus} title="Invitations" desc="People you asked to join this organization.">
        {mayInvite && <button type="button" className={BTN} onClick={() => setInviting(true)}><MailPlus className="h-4 w-4" aria-hidden="true" /> Invite member</button>}
      </PageHeader>
      <Notice ok={result.ok}>{result.message}</Notice>
      <section className={PANEL} aria-label="Invitations">
        <div className="flex flex-wrap gap-2 border-b border-ink/8 p-4">
          <SearchBox value={search} onChange={setSearch} placeholder="Email address" />
          <select aria-label="Status" value={params.status} onChange={(e) => setParams({ status: e.target.value })} className={`${INPUT} sm:w-40`}>
            <option value="">All statuses</option><Options list={Object.entries(INVITATION_STATUS).map(([value, [label]]) => [value, label])} />
          </select>
        </div>
        <Loadable request={request} empty={<Empty icon={MailPlus} title="No invitations">Invite someone to work with you in this organization.</Empty>}>
          {(rows) => (
            <div className="overflow-x-auto">
              <DataTable className="min-w-260">
                <thead className="border-b border-ink/8">
                  <tr>{['Email', 'Role', 'Department', 'Status', 'Invited by', 'Expires', ...(mayInvite ? ['Actions'] : [])].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr>
                </thead>
                <tbody className="divide-y divide-ink/6">
                  {rows.map((i) => (
                    <tr key={i.id}>
                      <td className={`${TD} break-all font-semibold`}>{i.email}</td>
                      <td className={TD}>{i.role_label}</td>
                      <td className={TD}>{i.department ?? '–'}</td>
                      <td className={TD}><StatusBadge map={INVITATION_STATUS} value={i.status} /></td>
                      <td className={TD}>{i.invited_by ?? '–'}</td>
                      <td className={`${TD} whitespace-nowrap`}>{i.status === 'accepted' ? `Accepted ${orgDate(i.accepted_at, org.preferences)}` : orgDate(i.expires_at, org.preferences, true)}</td>
                      {mayInvite && (
                        <td className={TD}>
                          {i.can_resend && i.role !== 'owner' && (
                            <span className="flex flex-wrap gap-1.5">
                              <button type="button" className={`${BTN_GHOST} px-2.5 py-1.5 text-[12px]`} onClick={() => setPending({ action: 'resend', invitation: i })} aria-label={`Resend invitation to ${i.email}`}><Send className="h-4 w-4" aria-hidden="true" /> Resend</button>
                              <button type="button" className={`${BTN_GHOST} px-2.5 py-1.5 text-[12px]`} onClick={() => setPending({ action: 'cancel', invitation: i })} aria-label={`Cancel invitation to ${i.email}`}><XCircle className="h-4 w-4" aria-hidden="true" /> Cancel</button>
                            </span>
                          )}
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
      {inviting && mayInvite && <InviteDialog org={org} onDone={(body) => { closeInvite(); done(body) }} onClose={closeInvite} />}
      {pending && (
        <ConfirmDialog
          title={action === 'resend' ? 'Send a new link?' : 'Cancel this invitation?'}
          confirmLabel={action === 'resend' ? 'Send new link' : 'Cancel invitation'}
          danger={action === 'cancel'}
          consequences={action === 'resend' ? [`${invitation.email} gets a new link with a new expiry date.`, 'The old link stops working.'] : [`The link sent to ${invitation.email} stops working.`, 'You can invite them again later.']}
          onConfirm={async () => {
            const { data } = await api.post(`${url}/${invitation.id}/${action}`)
            setPending(null)
            done(data)
          }}
          onClose={() => setPending(null)}
        />
      )}
    </div>
  )
}

export default function OrgInvitations() {
  const { user, org } = useOutletContext()
  return supervises(org, user) ? <Invitations org={org} /> : <AccessDenied />
}
