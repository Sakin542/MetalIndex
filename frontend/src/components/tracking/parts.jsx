import { Link } from 'react-router-dom'
import { Archive, CheckCircle2, CircleDashed, CircleSlash, FlaskConical, Inbox, MapPin, Trash2, Truck, UserRound } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { fmtDay, fmtTime } from '../../lib/research.js'
import { collectedOf, depthOf, nameOf, SAMPLES_HOME, spanOf, typeName, zoneOf } from '../../lib/samples.js'
import { waits } from '../../lib/custody.js'
import { CONDITIONS, LAB_STATUS } from '../../lib/tracking.js'
import { Badge, DataTable, TD, TH, TONE } from '../dashboard/ui.jsx'
import { LINK } from '../research/RecordPage.jsx'
import { useWorkspace } from '../research/context.js'
import { HoldingLeft, SampleStatus } from '../samples/parts.jsx'

const LAB_ICONS = { not_sent: CircleDashed, in_transit: Truck, received: Inbox, in_analysis: FlaskConical, completed: CheckCircle2, rejected: CircleSlash, disposed: Trash2 }

/** Icon and name, so nobody needs the colour. Lost, damaged and cancelled samples have none. */
export function LabStatus({ value }) {
  if (!value) return <span className="text-ink/65">Not at a laboratory</span>
  const [label, tone] = LAB_STATUS[value]
  const Icon = LAB_ICONS[value]
  return <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold ${TONE[tone]}`}><Icon className="h-3.5 w-3.5 shrink-0" aria-hidden="true" /> {label}</span>
}

export const Condition = ({ value }) => (value ? <Badge tone={CONDITIONS[value][1]}>{CONDITIONS[value][0]}</Badge> : null)
export const containerName = (c) => `${c.sample.sample_code}, container ${c.number}`

/** "2 h 5 min ago", by the clock of the server. */
export function Since({ at, now }) {
  const { p } = useWorkspace()
  if (!at) return <span className="text-ink/65">No event yet</span>
  const ms = now - new Date(at)
  return <span title={fmtTime(at, p)}>{ms < 60000 ? 'Just now' : `${spanOf(ms)} ago`}</span>
}

export function Holder({ container: c }) {
  const { user } = useWorkspace()
  const [Icon, text] = c.holder ? [UserRound, c.holder.id === user.id ? 'You' : c.holder.name] : c.outside_holder ? [Truck, `${c.outside_holder} (not verified by login)`]
    : c.place ? [Archive, c.place.path] : c.laboratory ? [FlaskConical, c.laboratory.name] : [UserRound, c.last_event_id ? 'Nobody' : 'Not recorded yet']
  return (
    <span className="inline-flex items-start gap-1.5"><Icon className="mt-0.5 h-4 w-4 shrink-0 text-ink/55" aria-hidden="true" /> <span className="wrap-anywhere">{text}{c.transfer && waits(c.transfer) && <span className="block text-[12px] text-ink/75">Waiting for acceptance, {c.transfer.number}</span>}</span></span>
  )
}
export const Place = ({ container: c }) => (c.last_location ? <span className="inline-flex items-center gap-1.5 wrap-anywhere"><MapPin className="h-4 w-4 shrink-0 text-ink/55" aria-hidden="true" /> {c.last_location}</span> : <span className="text-ink/65">Not recorded yet</span>)

export const useTrackingOptions = (projectId) => useApi(projectId ? `/projects/${projectId}/tracking-options` : null, {}, String(projectId ?? ''), { live: false })

const preservationOf = ({ method, chemical, temperature }) => [method && nameOf(method), chemical, temperature !== null && `${temperature} °C`].filter(Boolean).join(', ')

/** Everything about a scanned container, as rows of <Details>. */
export const containerRows = (c, p, now, hours) => [
  ['Holder now', <Holder key="h" container={c} />], ['Last location', <Place key="p" container={c} />], ['Last event', <Since key="s" at={c.last_event_at} now={now} />], ['Condition', c.last_condition && <Condition key="c" value={c.last_condition} />],
  ['Holding time', c.sample.ended ? 'Does not run any more' : <HoldingLeft key="t" sample={c.sample} now={now} warnHours={hours} />], ['Laboratory', <LabStatus key="l" value={c.sample.laboratory_status} />],
  ['Container', `${c.number}, ${nameOf(c.type)}`], ['Type', typeName(c.sample.sample_type)], c.project && ['Project', `${c.project.name} (${c.project.project_code})`], c.project && ['Site', c.sampling_site && `${c.sampling_site.site_name} (${c.sampling_site.site_code})`],
  ['Sampled', collectedOf(c.sample, p) ? `${collectedOf(c.sample, p)}${zoneOf(c.sample) ? ` (${zoneOf(c.sample)})` : ''}` : c.sample.planned_date && `Planned for ${fmtDay(c.sample.planned_date, p)}`], ['Depth', depthOf(c.sample, p)], ['Preservation', preservationOf(c.preservation)], ['Field ID', c.sample.field_code],
].filter(Boolean)

/** Rows of containers. extra: [head, cell(container)] in front of or after the usual columns. */
export function ContainerTable({ rows, now, hours, before = [], after = [], columns = ['holder', 'place', 'since', 'holding', 'status'] }) {
  const cells = {
    holder: ['Holder', (c) => <Holder container={c} />], place: ['Last known location', (c) => <Place container={c} />], since: ['Last event', (c) => <Since at={c.last_event_at} now={now} />],
    holding: ['Holding time', (c) => <HoldingLeft sample={c.sample} now={now} warnHours={hours} />], status: ['Status', (c) => <SampleStatus value={c.sample.status} />], condition: ['Condition', (c) => <Condition value={c.last_condition} />],
    type: ['Type', (c) => `${typeName(c.sample.sample_type)}, ${nameOf(c.type)}`], prints: ['Labels made', (c) => c.prints],
  }
  const all = [...before, ['Container', (c) => <Link to={`${SAMPLES_HOME}/${c.sample.id}?tab=timeline&container=${c.id}`} className={`${LINK} wrap-anywhere`}>{c.sample.sample_code}<span className="block text-[12px] font-normal text-ink/70">Container {c.number}</span></Link>], ...columns.map((key) => cells[key]), ...after]
  return (
    <div className="overflow-x-auto">
      <DataTable className="dash-table-small min-w-180">
        <thead className="border-b border-ink/8"><tr>{all.map(([head], i) => <th key={i} scope="col" className={TH}>{head}</th>)}</tr></thead>
        <tbody className="divide-y divide-ink/6">{rows.map((c) => <tr key={c.id}>{all.map(([, cell], i) => <td key={i} className={TD}>{cell(c) || '–'}</td>)}</tr>)}</tbody>
      </DataTable>
    </div>
  )
}
