import { useState } from 'react'
import { Link } from 'react-router-dom'
import { AlertTriangle, Bell, CheckCheck, ClipboardCheck } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { can } from '../../lib/access.js'
import { fmtNumber, fmtResult, fmtTime, showUnit } from '../../lib/research.js'
import { BTN_GHOST, Empty, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { Loadable, Notice, Pagination, Section } from '../../components/access/ui.jsx'
import { RecordTable } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { MEASUREMENTS } from './modules.jsx'
import { REPORT_COLUMNS, REPORT_REVIEW, reportPath } from './ReportPages.jsx'

const REVIEW_STEPS = MEASUREMENTS.steps.slice(1)
/** Only the review itself; editing belongs to the page of the record. */
const RESULTS = { ...MEASUREMENTS, fields: null, steps: REVIEW_STEPS }
const REPORTS = { path: 'reports', name: (r) => r.title, href: reportPath, columns: REPORT_COLUMNS, steps: [REPORT_REVIEW] }
const reviewOnly = (rows) => rows.map((r) => ({ ...r, can: { approve: r.can.approve, flag: r.can.flag, review: r.can.review } }))

function useActions(request) {
  const { summary } = useWorkspace()
  const [result, setResult] = useState({ ok: true, message: '' })
  return {
    notice: <Notice ok={result.ok}>{result.message}</Notice>,
    onDone: ({ message }) => { setResult({ ok: true, message }); request.reload(); summary.reload() },
    onFail: (message) => setResult({ ok: false, message }),
  }
}

export function ReviewsPage() {
  const { user } = useWorkspace()
  const request = useApi('/reviews')
  const { notice, ...actions } = useActions(request)
  const part = (rows, config, title, none) => (
    <Section title={`${title} (${rows.length})`}>
      {rows.length ? <RecordTable config={config} rows={reviewOnly(rows)} {...actions} /> : <p className="px-5 py-5 text-[13.5px] text-ink/70">{none}</p>}
    </Section>
  )
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={ClipboardCheck} title="Reviews" desc="Signed off results and submitted reports that wait for your decision. You cannot review your own work." />
      {notice}
      <Loadable request={request}>
        {({ measurements, reports }) => (
          <div className="space-y-5">
            {can(user, 'measurements.approve') && part(measurements, RESULTS, 'Results', 'No results are waiting.')}
            {can(user, 'reports.approve') && part(reports, REPORTS, 'Reports', 'No reports are waiting.')}
          </div>
        )}
      </Loadable>
    </div>
  )
}

const usual = ({ usual_range: u }, p) => `${fmtNumber(u.low, p, 3)} to ${fmtNumber(u.high, p, 3)} ${showUnit(u.unit)}`
const UNUSUAL = { ...RESULTS, columns: [...MEASUREMENTS.columns.slice(0, 3), ['Usual range', usual], ['Compared with', (r) => `${r.usual_range.results} results`], ...MEASUREMENTS.columns.slice(3)] }

export function AnomaliesPage() {
  const request = useApi('/anomalies')
  const { notice, ...actions } = useActions(request)
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={AlertTriangle} title="Unusual results" desc="Results far outside the usual range of their metal (1.5 times the distance between the quartiles). A reason to look again, not proof of a mistake." />
      {notice}
      <section className={PANEL} aria-label="Unusual results">
        <Loadable request={request} empty={<Empty icon={AlertTriangle} title="No unusual results">All results lie in the usual range of their metal, or there are too few to compare.</Empty>}>
          {(rows) => <RecordTable config={UNUSUAL} rows={reviewOnly(rows)} {...actions} />}
        </Loadable>
      </section>
    </div>
  )
}

function Preferences() {
  const request = useApi('/auth/notification-preferences')
  const [result, setResult] = useState({ ok: true, message: '' })
  const toggle = async (kind, muted) => {
    try {
      const { data } = await api.put('/auth/notification-preferences', { muted: muted.includes(kind) ? muted.filter((k) => k !== kind) : [...muted, kind] })
      request.mutate(() => data.data)
      setResult({ ok: true, message: data.message })
    } catch (err) {
      setResult({ ok: false, message: apiError(err).message })
    }
  }
  return (
    <Section title="Notify me when">
      <Loadable request={request}>
        {({ muted, kinds }) => (
          <fieldset className="space-y-2.5 p-4 text-[13.5px] text-ink sm:p-5">
            <legend className="sr-only">Notify me when</legend>
            {kinds.map(({ kind, label }) => (
              <label key={kind} className="flex items-center gap-2.5"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={!muted.includes(kind)} onChange={() => toggle(kind, muted)} /> {label}</label>
            ))}
            <Notice ok={result.ok}>{result.message}</Notice>
          </fieldset>
        )}
      </Loadable>
    </Section>
  )
}

export function NotificationsPage() {
  const { p, user, summary } = useWorkspace()
  const [page, setPage] = useState(1)
  const request = useApi('/notifications', { page })
  const read = async (id) => {
    await api.post('/notifications/read', id ? { id } : {}).catch(() => {})
    summary.reload()
    if (!id) request.reload()
  }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Bell} title="Notifications" desc="Messages about your projects in this organization.">
        {request.meta?.unread > 0 && <button type="button" className={BTN_GHOST} onClick={() => read()}><CheckCheck className="h-4 w-4" aria-hidden="true" /> Mark all as read</button>}
      </PageHeader>
      <div className="grid items-start gap-5 xl:grid-cols-[1fr_22rem]">
        <section className={PANEL} aria-label="Messages">
          <Loadable request={request} empty={<Empty icon={Bell} title="No notifications yet">You are told here when a task, review or result needs you.</Empty>}>
            {(rows) => (
              <ul className="divide-y divide-ink/8">
                {rows.map((n) => (
                  <li key={n.id}>
                    <Link to={n.path} onClick={() => !n.read_at && read(n.id)} className={`block px-4 py-3 text-[13.5px] text-ink hover:bg-mint sm:px-5 ${n.read_at ? '' : 'bg-[#f3f8ec]'}`}>
                      <span className={n.read_at ? '' : 'font-semibold'}>{!n.read_at && <span className="sr-only">Unread: </span>}{n.title}</span>
                      <span className="block text-ink/75">{n.message}</span>
                      <span className="block text-[12px] text-ink/60">{fmtTime(n.created_at, p)}</span>
                    </Link>
                  </li>
                ))}
              </ul>
            )}
          </Loadable>
          <Pagination meta={request.meta} onPage={setPage} />
        </section>
        {can(user, 'notifications.update_preferences') && <Preferences />}
      </div>
    </div>
  )
}
