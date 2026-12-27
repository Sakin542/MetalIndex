import { useCallback, useState } from 'react'
import { useOutletContext } from 'react-router-dom'
import { Activity, Download, Loader2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { apiError } from '../../lib/api.js'
import { can, humanize } from '../../lib/access.js'
import { BTN_GHOST, Field, INPUT, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { downloadFromApi, Notice, Pagination } from '../../components/access/ui.jsx'
import { ActivityList, LoginTable } from '../../components/access/logs.jsx'

const DEFAULTS = { tab: '', user: '', action: '', result: '', from: '', to: '' }

export default function ActivityLogPage() {
  const { user } = useOutletContext()
  const [params, setParams] = useListParams(DEFAULTS)
  const seesActivity = can(user, 'activity_logs.view')
  const seesLogins = can(user, 'login_history.view')
  const tab = (params.tab === 'logins' && seesLogins) || !seesActivity ? 'logins' : 'activity'
  const { page, user: name, from, to } = params

  const activity = useApi(tab === 'activity' ? '/activity-logs' : null, { page, user: name, from, to, action: params.action })
  const logins = useApi(tab === 'logins' ? '/login-history' : null, { page, user: name, from, to, result: params.result }, null, { live: false }) // the API logs every look at the sign-ins
  const actions = useApi(seesActivity ? '/activity-logs/actions' : null)
  const request = tab === 'activity' ? activity : logins

  const commitName = useCallback((value) => setParams({ user: value }), [setParams])
  const [text, setText] = useDebouncedInput(name, commitName)
  const [exporting, setExporting] = useState(false)
  const [failure, setFailure] = useState('')

  const exportCsv = async () => {
    setExporting(true)
    setFailure('')
    try {
      await downloadFromApi('/activity-logs/export', { user: name, from, to, action: params.action }, 'metalindex-activity-log.csv')
    } catch (err) {
      setFailure(apiError(err).message)
    } finally {
      setExporting(false)
    }
  }

  const tabs = [...(seesActivity ? [['activity', 'Activity']] : []), ...(seesLogins ? [['logins', 'Sign-ins']] : [])]

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Activity} title="Activity log" desc="Who changed what and when. Entries cannot be edited or deleted.">
        {tab === 'activity' && can(user, 'activity_logs.export') && (
          <button type="button" className={BTN_GHOST} onClick={exportCsv} disabled={exporting}>
            {exporting ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <Download className="h-4 w-4" aria-hidden="true" />} Export CSV
          </button>
        )}
      </PageHeader>
      <Notice>{failure}</Notice>

      <section className={PANEL} aria-label={tab === 'activity' ? 'Activity' : 'Sign-ins'}>
        {tabs.length > 1 && (
          <div className="flex gap-1 border-b border-ink/8 px-4 pt-3">
            {tabs.map(([key, label]) => (
              <button
                key={key}
                type="button"
                aria-pressed={tab === key}
                onClick={() => setParams({ tab: key === 'logins' ? 'logins' : '', action: '', result: '' })}
                className={`-mb-px border-b-2 px-3 py-2 text-[13.5px] font-semibold ${tab === key ? 'border-leaf-600 text-leaf-700' : 'border-transparent text-ink/60 hover:text-ink'}`}
              >
                {label}
              </button>
            ))}
          </div>
        )}
        <div className="grid gap-3 border-b border-ink/8 p-4 sm:grid-cols-2 lg:grid-cols-4">
          <Field label="User">
            <input type="search" value={text} onChange={(e) => setText(e.target.value)} placeholder="Name or email" className={INPUT} />
          </Field>
          {tab === 'activity' ? (
            <Field label="Action">
              <select value={params.action} onChange={(e) => setParams({ action: e.target.value })} className={INPUT}>
                <option value="">All actions</option>
                {(actions.data ?? []).map((a) => <option key={a} value={a}>{humanize(a)}</option>)}
              </select>
            </Field>
          ) : (
            <Field label="Result">
              <select value={params.result} onChange={(e) => setParams({ result: e.target.value })} className={INPUT}>
                <option value="">All</option>
                <option value="success">Success</option>
                <option value="failed">Failed</option>
              </select>
            </Field>
          )}
          <Field label="From"><input type="date" value={from} max={to || undefined} onChange={(e) => setParams({ from: e.target.value })} className={INPUT} /></Field>
          <Field label="To"><input type="date" value={to} min={from || undefined} onChange={(e) => setParams({ to: e.target.value })} className={INPUT} /></Field>
        </div>
        {tab === 'activity' ? <ActivityList request={activity} /> : <LoginTable request={logins} withUser />}
        <Pagination meta={request.meta} onPage={(p) => setParams({ page: p })} />
      </section>
    </div>
  )
}
