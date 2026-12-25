import { useCallback, useState } from 'react'
import { useOutletContext, useSearchParams } from 'react-router-dom'
import { MailPlus, Send, XCircle } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { api, apiError } from '../../lib/api.js'
import { formatDate, INVITATION_STATUS, ROLES } from '../../lib/access.js'
import { BTN, BTN_GHOST, DataTable, Empty, Field, INPUT, PageHeader, PANEL, SearchBox, TD, TH } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Pagination, StatusBadge } from '../../components/access/ui.jsx'

function InviteDialog({ me, onDone, onClose }) {
  const [email, setEmail] = useState('')
  const [role, setRole] = useState('viewer')
  const [error, setError] = useState('')

  return (
    <ConfirmDialog
      title="Invite a user"
      confirmLabel="Send invitation"
      password={role === 'admin'}
      consequences={[
        'They get an email with a link to create their account. It works once and expires after a few days.',
        role === 'admin' && 'Administrators can manage every user, role and permission.',
      ]}
      onConfirm={async (values) => {
        try {
          const { data } = await api.post('/invitations', { email: email.trim(), role, ...values })
          onDone(data.message, data.data.email_sent)
        } catch (err) {
          setError(apiError(err).errors.email ?? '')
          throw err
        }
      }}
      onClose={onClose}
    >
      <Field label="Email address" required error={error}>
        <input type="email" value={email} onChange={(e) => { setEmail(e.target.value); setError('') }} autoComplete="off" className={INPUT} />
      </Field>
      <Field label="Role" required>
        <select value={role} onChange={(e) => setRole(e.target.value)} className={INPUT}>
          {ROLES.filter(([value]) => value !== 'admin' || me.roleKey === 'admin').map(([value, label]) => <option key={value} value={value}>{label}</option>)}
        </select>
      </Field>
    </ConfirmDialog>
  )
}

export default function InvitationsPage() {
  const { user: me } = useOutletContext()
  const [urlParams, setUrlParams] = useSearchParams()
  const [params, setParams] = useListParams({ search: '', status: '' })
  const request = useApi('/invitations', params)
  const commitSearch = useCallback((search) => setParams({ search }), [setParams])
  const [search, setSearch] = useDebouncedInput(params.search, commitSearch)
  const [inviting, setInviting] = useState(urlParams.get('new') === '1')
  const [pending, setPending] = useState(null) // { action, invitation }
  const [result, setResult] = useState({ ok: true, message: '' })

  const closeInvite = () => {
    setInviting(false)
    setUrlParams((p) => { p.delete('new'); return p }, { replace: true })
  }
  const done = (message, ok = true) => {
    setResult({ ok, message })
    request.reload()
  }
  const { action, invitation } = pending ?? {}

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={MailPlus} title="Invitations" desc="People you asked to join MetalIndex.">
        <button type="button" className={BTN} onClick={() => setInviting(true)}>
          <MailPlus className="h-4 w-4" aria-hidden="true" /> Invite user
        </button>
      </PageHeader>
      <Notice ok={result.ok}>{result.message}</Notice>

      <section className={PANEL} aria-label="Invitations">
        <div className="flex flex-wrap gap-2 border-b border-ink/8 p-4">
          <SearchBox value={search} onChange={setSearch} placeholder="Email address" />
          <select aria-label="Status" value={params.status} onChange={(e) => setParams({ status: e.target.value })} className={`${INPUT} sm:w-40`}>
            <option value="">All statuses</option>
            {Object.entries(INVITATION_STATUS).map(([value, [label]]) => <option key={value} value={value}>{label}</option>)}
          </select>
        </div>
        <Loadable request={request} empty={<Empty icon={MailPlus} title="No invitations">Invite someone to give them access with a role.</Empty>}>
          {(rows) => (
            <div className="overflow-x-auto">
              <DataTable className="min-w-260">
                <thead className="border-b border-ink/8">
                  <tr>{['Email', 'Role', 'Status', 'Invited by', 'Expires', 'Actions'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr>
                </thead>
                <tbody className="divide-y divide-ink/6">
                  {rows.map((i) => (
                    <tr key={i.id}>
                      <td className={`${TD} font-semibold`}>{i.email}</td>
                      <td className={TD}>{i.role_label}</td>
                      <td className={TD}><StatusBadge map={INVITATION_STATUS} value={i.status} /></td>
                      <td className={TD}>{i.invited_by ?? '–'}</td>
                      <td className={TD}>{i.status === 'accepted' ? `Accepted ${formatDate(i.accepted_at, false)}` : formatDate(i.expires_at)}</td>
                      <td className={TD}>
                        {i.can_resend && (
                          <span className="flex gap-2">
                            <button type="button" className={BTN_GHOST} onClick={() => setPending({ action: 'resend', invitation: i })} aria-label={`Resend invitation to ${i.email}`}>
                              <Send className="h-4 w-4" aria-hidden="true" /> Resend
                            </button>
                            <button type="button" className={BTN_GHOST} onClick={() => setPending({ action: 'cancel', invitation: i })} aria-label={`Cancel invitation to ${i.email}`}>
                              <XCircle className="h-4 w-4" aria-hidden="true" /> Cancel
                            </button>
                          </span>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </DataTable>
            </div>
          )}
        </Loadable>
        <Pagination meta={request.meta} onPage={(page) => setParams({ page })} />
      </section>

      {inviting && <InviteDialog me={me} onDone={(message, ok) => { closeInvite(); done(message, ok) }} onClose={closeInvite} />}
      {pending && (
        <ConfirmDialog
          title={action === 'resend' ? 'Send a new link?' : 'Cancel this invitation?'}
          confirmLabel={action === 'resend' ? 'Send new link' : 'Cancel invitation'}
          danger={action === 'cancel'}
          consequences={
            action === 'resend'
              ? [`${invitation.email} gets a new link with a new expiry date.`, 'The old link stops working.']
              : [`The link sent to ${invitation.email} stops working.`, 'You can invite them again later.']
          }
          onConfirm={async () => {
            const { data } = await api.post(`/invitations/${invitation.id}/${action}`)
            setPending(null)
            done(data.message, data.data.email_sent !== false)
          }}
          onClose={() => setPending(null)}
        />
      )}
    </div>
  )
}
