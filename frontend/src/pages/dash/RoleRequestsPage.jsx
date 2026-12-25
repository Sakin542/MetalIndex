import { useState } from 'react'
import { useOutletContext } from 'react-router-dom'
import { Check, KeyRound, X } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useListParams } from '../../hooks/useListParams.js'
import { api, apiError } from '../../lib/api.js'
import { formatDate, REQUEST_STATUS } from '../../lib/access.js'
import { BTN, BTN_GHOST, Empty, Field, INPUT, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Pagination, StatusBadge } from '../../components/access/ui.jsx'

function ReviewDialog({ decision, request, onDone, onClose }) {
  const [note, setNote] = useState('')
  const [error, setError] = useState('')
  const approve = decision === 'approve'
  return (
    <ConfirmDialog
      title={approve ? 'Approve this request?' : 'Reject this request?'}
      confirmLabel={approve ? 'Approve' : 'Reject'}
      danger={!approve}
      consequences={
        approve
          ? [`${request.user.name} changes from ${request.current_role_label} to ${request.requested_role_label}.`, 'The new permissions apply to their next click.']
          : [`${request.user.name} keeps their current role and can read your note.`]
      }
      onConfirm={async () => {
        if (!approve && !note.trim()) {
          setError('Tell the user why the request was rejected.')
          throw Object.assign(new Error('note'), { response: { status: 422, data: { message: 'A note is required.' } } })
        }
        try {
          const { data } = await api.post(`/role-requests/${request.id}/${decision}`, { note: note.trim() || null })
          onDone(data.message)
        } catch (err) {
          setError(apiError(err).errors.note ?? '')
          throw err
        }
      }}
      onClose={onClose}
    >
      <Field label="Note for the user" required={!approve} error={error}>
        <textarea rows={3} maxLength={1000} value={note} onChange={(e) => { setNote(e.target.value); setError('') }} className={INPUT} />
      </Field>
    </ConfirmDialog>
  )
}

export default function RoleRequestsPage() {
  const { user: me } = useOutletContext()
  const [params, setParams] = useListParams({ status: 'pending' })
  const status = params.status === 'all' ? '' : params.status
  const request = useApi('/role-requests', { page: params.page, status })
  const [review, setReview] = useState(null)
  const [message, setMessage] = useState('')

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={KeyRound} title="Role requests" desc="Users who ask for a higher role." />
      <Notice ok>{message}</Notice>
      <section className={PANEL} aria-label="Role requests">
        <div className="border-b border-ink/8 p-4">
          <select aria-label="Status" value={params.status} onChange={(e) => setParams({ status: e.target.value })} className={`${INPUT} sm:w-48`}>
            <option value="all">All requests</option>
            {Object.entries(REQUEST_STATUS).map(([value, [label]]) => <option key={value} value={value}>{label}</option>)}
          </select>
        </div>
        <Loadable request={request} empty={<Empty icon={KeyRound} title="No requests">{status === 'pending' ? 'Nobody is waiting for a decision.' : 'Nothing matches this filter.'}</Empty>}>
          {(rows) => (
            <ul className="divide-y divide-ink/6">
              {rows.map((r) => (
                <li key={r.id} className="flex flex-wrap items-start justify-between gap-3 p-4 text-[13px] text-ink">
                  <div className="min-w-0 flex-1">
                    <p>
                      <strong>{r.user.name}</strong> <span className="text-ink/60">{r.user.email}</span>
                      {r.status === 'pending' && !r.user.email_verified && <span id={`unverified-${r.id}`} className="ml-2 whitespace-nowrap rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-900">Email not verified yet</span>}
                    </p>
                    <p className="mt-0.5">
                      {r.current_role_label} → <strong>{r.requested_role_label}</strong> · {formatDate(r.created_at)} <StatusBadge map={REQUEST_STATUS} value={r.status} />
                    </p>
                    <p className="mt-1.5 whitespace-pre-line wrap-anywhere rounded-lg bg-mint/60 px-3 py-2">{r.reason}</p>
                    {r.reviewed_at && <p className="mt-1.5 text-[12px] text-ink/65">{r.reviewed_by}, {formatDate(r.reviewed_at)}{r.review_note && `: ${r.review_note}`}</p>}
                  </div>
                  {r.status === 'pending' && r.user.id !== me.id && (
                    <span className="flex gap-2">
                      <button type="button" className={BTN} disabled={!r.user.email_verified} aria-describedby={r.user.email_verified ? undefined : `unverified-${r.id}`} onClick={() => setReview({ decision: 'approve', request: r })}><Check className="h-4 w-4" aria-hidden="true" /> Approve</button>
                      <button type="button" className={BTN_GHOST} onClick={() => setReview({ decision: 'reject', request: r })}><X className="h-4 w-4" aria-hidden="true" /> Reject</button>
                    </span>
                  )}
                </li>
              ))}
            </ul>
          )}
        </Loadable>
        <Pagination meta={request.meta} onPage={(page) => setParams({ page })} />
      </section>
      {review && <ReviewDialog {...review} onDone={(m) => { setReview(null); setMessage(m); request.reload() }} onClose={() => setReview(null)} />}
    </div>
  )
}
