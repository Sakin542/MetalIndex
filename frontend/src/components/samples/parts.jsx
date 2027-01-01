import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  Archive, Ban, CheckCircle2, CircleDashed, CircleSlash, ClockAlert, FlaskConical, Hourglass, Inbox, PackageX, RefreshCw, TestTube, Trash2, TriangleAlert, Truck, Wifi, WifiOff,
} from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useCalm, useLive } from '../../hooks/useLive.js'
import { api, apiError } from '../../lib/api.js'
import { labelOf, SAMPLE_STATUS, STATUS } from '../../lib/research.js'
import { holdingOf, SAMPLES_HOME } from '../../lib/samples.js'
import { BTN_GHOST, Field, INPUT, TONE } from '../dashboard/ui.jsx'
import { Notice } from '../access/ui.jsx'
import { FormDialog, Options } from '../organization/parts.jsx'
import { useWorkspace } from '../research/context.js'

const ICONS = {
  planned: CircleDashed, collected: TestTube, stored: Archive, sent_to_laboratory: Truck, received: Inbox, in_analysis: FlaskConical, completed: CheckCircle2,
  rejected: CircleSlash, lost: PackageX, damaged: TriangleAlert, cancelled: Ban, disposed: Trash2,
}

/** Status with its icon and name, so nobody needs the colour. */
export function SampleStatus({ value }) {
  const Icon = ICONS[value] ?? CircleDashed
  return <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold ${TONE[STATUS[value]?.[1] ?? 'gray']}`}><Icon className="h-3.5 w-3.5 shrink-0" aria-hidden="true" /> {labelOf(SAMPLE_STATUS, value)}</span>
}

/** The clock for what runs out while the page is open. */
export function useNow(ms = 30000) {
  const [now, setNow] = useState(Date.now())
  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), ms)
    return () => clearInterval(timer)
  }, [ms])
  return now
}

const LEFT = { none: ['text-ink/65', null], ok: ['text-ink', Hourglass], soon: ['font-semibold text-[#9a4a06]', ClockAlert], over: ['font-semibold text-red-700', ClockAlert] }
/** Metals that need a holding time of their own, and have none yet. */
export const NotSet = ({ metals }) => <span className="inline-flex items-center gap-1.5 text-[12.5px] font-semibold text-[#9a4a06]"><TriangleAlert className="h-4 w-4 shrink-0" aria-hidden="true" /> Holding time not set: {metals}</span>

export function HoldingLeft({ sample, now, warnHours }) {
  if (sample.status === 'planned') return <span className="text-ink/65">Starts at collection</span>
  const { state, text } = holdingOf(sample.holding_ends_at, now, warnHours)
  const missing = (sample.holding_not_set ?? []).join(', ')
  const urgent = state === 'soon' || state === 'over'
  if (missing && !urgent) return <NotSet metals={missing} />
  const [look, Icon] = LEFT[state]
  const left = <span className={`inline-flex items-center gap-1.5 text-[12.5px] ${look}`}>{Icon && <Icon className="h-4 w-4 shrink-0" aria-hidden="true" />} {state === 'soon' ? `Ends soon: ${text}` : text}</span>
  return missing ? <span className="flex flex-col gap-1">{left}<NotSet metals={missing} /></span> : left
}

/**
 * Keeps requests of a page up to date with the samples of a project, or of all projects of the person. 'custody': see useLive.
 * onMessage(message): for a page about one sample. Returns { state, at }.
 */
export function useSamplesLive(projectId, refresh, onMessage) {
  const { user } = useWorkspace()
  const all = useApi(projectId ? null : '/projects', { per_page: 100 })
  const calm = useCalm(refresh)
  return useLive(projectId ? [projectId === 'custody' ? projectId : Number(projectId)] : (all.data ?? []).map((x) => x.id), user.id, 'samples', (message) => {
    if (onMessage) onMessage(message, calm)
    else calm()
  })
}

const STATE = { live: ['Live', Wifi, 'text-leaf-700'], checking: ['Checked every 30 seconds', RefreshCw, 'text-ink/75'], reconnecting: ['Reconnecting', RefreshCw, 'text-[#9a4a06]'], offline: ['Offline', WifiOff, 'text-red-700'] }
/** Whether the page follows by itself, and since when it is up to date. */
export function LiveState(props) {
  const { p } = useWorkspace()
  return <LiveMark {...props} timezone={p.timezone} />
}
/** The same on a page that belongs to no organization. */
export function LiveMark({ live, timezone, className = '' }) {
  const [label, Icon, look] = STATE[live.state]
  const time = live.at && new Date(live.at).toLocaleTimeString('en-GB', { timeZone: timezone, hour: '2-digit', minute: '2-digit', second: '2-digit' })
  return (
    <span className={`flex flex-wrap items-center gap-x-1.5 text-[12.5px] text-ink/70 ${className}`}>
      <Icon className={`h-4 w-4 shrink-0 ${look}`} aria-hidden="true" />
      <strong role="status" className={look}>{label}</strong>
      {time && <span>Last update {time}</span>}
    </span>
  )
}

/** A link that looks like a tab: the pages about samples. */
export function SampleTabs() {
  const at = window.location.pathname
  return (
    <nav aria-label="Samples" className="flex gap-1 overflow-x-auto border-b border-ink/12 print:hidden">
      {[[SAMPLES_HOME, 'Samples'], ['/dashboard/sample-board', 'Status board'], [`${SAMPLES_HOME}/transfers`, 'Earlier transfers'], ['/dashboard/preservation-rules', 'Preservation rules']].map(([to, label]) => (
        <Link key={to} to={to} aria-current={at === to ? 'page' : undefined} className={`whitespace-nowrap border-b-2 px-3.5 py-2 text-[13.5px] font-semibold focus-visible:-outline-offset-2 ${at === to ? 'border-leaf-600 text-leaf-700' : 'border-transparent text-ink/65 hover:text-ink'}`}>{label}</Link>
      ))}
    </nav>
  )
}

/**
 * Changes the status of one sample. statuses: of the options; to: already chosen, e.g. by moving a card.
 * next: what the person may choose; the API decides again.
 */
export function StatusDialog({ sample, statuses, next, to = '', onDone, onClose, onStale }) {
  const [missing, setMissing] = useState([])
  const [stale, setStale] = useState('')
  const list = statuses.filter((s) => next.includes(s.value))
  const send = ({ status, reason }) => {
    setMissing([])
    setStale('')
    return api.put(`/samples/${sample.id}/status`, { status, reason: reason.trim() || null, version: sample.version }).catch((err) => {
      const { code } = err.response?.data ?? {}
      if (code === 'collection_incomplete') setMissing(Object.values(apiError(err).errors))
      if (err.response?.status === 409) {
        setStale('The newest state is loaded. Close this and look at the sample again.')
        onStale?.()
      }
      throw err
    })
  }
  return (
    <FormDialog title={`Status of ${sample.sample_code}`} submitLabel="Change status" initial={{ status: to || (list.length === 1 ? list[0].value : ''), reason: '' }} send={send} onDone={onDone} onClose={onClose}>
      {({ values, errors, bind }) => {
        const chosen = statuses.find((s) => s.value === values.status)
        const back = chosen && !(statuses.find((s) => s.value === sample.status)?.next ?? []).includes(chosen.value)
        return (
          <>
            <p className="flex items-center gap-2 text-[13px] text-ink">Now: <SampleStatus value={sample.status} /></p>
            <Field label="New status" required error={errors.status}><select {...bind('status')}><option value="">Choose</option><Options list={list.map((s) => [s.value, s.label])} /></select></Field>
            {chosen && (chosen.needs_reason || back) && <Field label="Reason" required error={errors.reason} hint="It stays in the history of the sample."><textarea rows={3} maxLength={500} {...bind('reason')} /></Field>}
            {missing.length > 0 && (
              <div className="rounded-xl bg-mint/70 px-4 py-3 text-[13px] text-ink">
                <ul className="list-disc space-y-1 pl-4">{missing.map((text) => <li key={text}>{text}</li>)}</ul>
                <Link to={`${SAMPLES_HOME}/${sample.id}/edit?collect=1`} className={`${BTN_GHOST} mt-3`}>Open the field record</Link>
              </div>
            )}
            {stale && <p className="text-[13px] text-ink">{stale}</p>}
          </>
        )
      }}
    </FormDialog>
  )
}

/** Projects of the person as a filter that also gives the options of the chosen project. */
export const useSampleOptions = (projectId) => useApi(projectId ? `/projects/${projectId}/samples/options` : '/samples/options', {}, String(projectId ?? ''), { live: false })

export const Pick = ({ label, value, all, list, onChange, disabled }) => (
  <select aria-label={label} value={value} disabled={disabled} onChange={(e) => onChange(e.target.value)} className={INPUT}><option value="">{all}</option><Options list={list} /></select>
)

/** What went wrong with some of many. */
export function BulkResult({ rows, onClose }) {
  const failed = rows.filter((r) => !r.ok)
  const done = rows.length - failed.length
  return (
    <div className="space-y-2">
      <Notice ok>{`${done} of ${rows.length} samples changed.`}</Notice>
      {failed.length > 0 && (
        <div role="alert" className="rounded-xl border border-red-300 bg-white px-4 py-3 text-[13px] text-ink">
          <p className="font-semibold text-red-700">{failed.length} {failed.length === 1 ? 'was' : 'were'} not changed:</p>
          <ul className="mt-1 max-h-48 space-y-1 overflow-y-auto">{failed.map((r) => <li key={r.id}><strong>{r.sample_code ?? `Sample ${r.id}`}</strong>: {r.message}</li>)}</ul>
          <button type="button" className={`${BTN_GHOST} mt-2`} onClick={onClose}>Close</button>
        </div>
      )}
    </div>
  )
}
