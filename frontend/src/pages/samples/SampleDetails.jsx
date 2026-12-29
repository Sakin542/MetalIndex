import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { ArrowRightLeft, ClipboardList, Copy, ExternalLink, FlaskConical, Gauge, GitBranch, History, Hourglass, Layers, Pencil, Plus, Printer, TestTube, Trash2, Undo2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api } from '../../lib/api.js'
import { fmtNumber, fmtTime, labelOf, SAMPLE_STATUS } from '../../lib/research.js'
import { holdingOf, QC_KINDS, READINGS, REFERENCES, ruleMetal, SAMPLES_HOME } from '../../lib/samples.js'
import { BTN, BTN_DANGER, BTN_GHOST, DataTable, Empty, ICON_BTN, PageHeader, TD, TH } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Pagination, Section } from '../../components/access/ui.jsx'
import ActivityLines from '../../components/project/ActivityLines.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { Details } from '../../components/research/fields.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { Warnings } from '../../components/site/SiteLocation.jsx'
import { ContainerDialog, ReadingsDialog } from '../../components/samples/dialogs.jsx'
import { collectionRows, CONTAINER_HEADS, containerCells, depthText, readingCells, summaryRows, typeRows } from '../../components/samples/facts.jsx'
import { WithSample } from '../../components/samples/frame.jsx'
import { LiveState, NotSet, SampleStatus, StatusDialog, useNow, useSampleOptions, useSamplesLive } from '../../components/samples/parts.jsx'
import SamplePhotos from '../../components/samples/SamplePhotos.jsx'
import { LabStatus } from '../../components/tracking/parts.jsx'
import TimelineTab from '../../components/tracking/TimelineTab.jsx'

const Table = ({ heads, rows }) => (
  <div className="overflow-x-auto">
    <DataTable className="dash-table-small">
      <thead className="border-b border-ink/8"><tr>{heads.map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
      <tbody className="divide-y divide-ink/6">{rows.map(([key, cells]) => <tr key={key}>{cells.map((cell, i) => <td key={heads[i]} className={TD}>{cell || '–'}</td>)}</tr>)}</tbody>
    </DataTable>
  </div>
)

function Holding({ sample, warnHours }) {
  const { p } = useWorkspace()
  const now = useNow()
  const missing = (sample.holding_not_set ?? []).join(', ')
  const warning = missing && <p className="border-t border-ink/8 px-4 py-3 text-[13px] text-ink first:border-t-0 sm:px-5"><NotSet metals={missing} /> <span className="block pt-1">The rules for other metals do not cover it. Enter the limit of your laboratory under <Link to="/dashboard/preservation-rules" className={LINK}>Preservation rules</Link>.</span></p>
  if (missing && !sample.holding.length) return warning
  if (!sample.holding.length) {
    return <p className="p-4 text-[13px] text-ink sm:px-5">{sample.status === 'planned' ? 'The holding time starts at the collection.' : ['planned', 'collected', 'stored', 'sent_to_laboratory', 'received'].includes(sample.status) ? 'Holding time not set.' : 'The holding time does not run any more.'} <Link to="/dashboard/preservation-rules" className={LINK}>Preservation rules</Link></p>
  }
  const look = { ok: '', soon: 'font-semibold text-[#9a4a06]', over: 'font-semibold text-red-700' }
  return (
    <>
      <Table
        heads={['Metal', 'Holding time', 'Left', 'Ends', 'Source']}
        rows={sample.holding.map((h) => {
          const { state, text } = holdingOf(h.ends_at, now, warnHours)
          return [h.rule_id, [ruleMetal(h.metal), h.hours % 24 ? `${h.hours} hours` : `${h.hours / 24} days`, <span key="t" className={look[state]}>{state === 'soon' ? `Ends soon: ${text}` : text}</span>, fmtTime(h.ends_at, p),
            <span key="s">{h.source_url ? <a href={h.source_url} target="_blank" rel="noreferrer" className={`${LINK} inline-flex items-center gap-1`}>{h.source} <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" /></a> : h.source}, version {h.rule_version}</span>]]
        })}
      />
      {!sample.collection_time && <p className="border-t border-ink/8 px-4 py-3 text-[12.5px] text-ink/75 sm:px-5">The sampling time is unknown, so it is counted from the start of that day.</p>}
      {warning}
    </>
  )
}

function Profile({ sample }) {
  const { p } = useWorkspace()
  const depth = (s) => `${fmtNumber(s.depth_top_m, p)}${s.depth_bottom_m === null || s.depth_bottom_m === s.depth_top_m ? '' : `–${fmtNumber(s.depth_bottom_m, p)}`} m`
  return (
    <Table
      heads={['Depth', 'Measured from', 'Time', 'Sample']}
      rows={sample.profile.map((s) => [s.id, [depth(s), labelOf(REFERENCES, s.depth_reference), s.collection_time, s.id === sample.id ? <strong key="s">{s.sample_code}, this sample</strong> : <Link key="s" to={`${SAMPLES_HOME}/${s.id}`} className={LINK}>{s.sample_code}</Link>]])}
    />
  )
}

function StatusLine({ sample }) {
  const { p } = useWorkspace()
  return (
    <ol className="space-y-0 p-4 sm:px-5">
      {sample.status_changes.map((c, i) => (
        <li key={c.id} className="relative border-l-2 border-ink/12 pb-4 pl-4 last:pb-0">
          <span className={`absolute -left-[7px] top-1.5 h-3 w-3 rounded-full border-2 border-white ${i === sample.status_changes.length - 1 ? 'bg-leaf-600' : 'bg-ink/35'}`} aria-hidden="true" />
          <p className="flex flex-wrap items-center gap-2 text-[13px] text-ink">{c.from && <span className="text-ink/70">{labelOf(SAMPLE_STATUS, c.from)} to</span>}<SampleStatus value={c.to} /></p>
          <p className="mt-0.5 text-[12.5px] text-ink/70">{c.by ?? 'System'}, {fmtTime(c.at, p)}</p>
          {c.reason && <p className="mt-0.5 text-[13px] text-ink wrap-anywhere">Reason: {c.reason}</p>}
        </li>
      ))}
    </ol>
  )
}

function SampleHistory({ sample }) {
  const [page, setPage] = useState(1)
  const request = useApi(`/samples/${sample.id}/history`, { page }, `${sample.id}`)
  const version = `${sample.version}-${sample.photos_count}`
  const [seen, setSeen] = useState(version)
  if (seen !== version) {
    setSeen(version)
    request.refresh()
  }
  return (
    <Section icon={History} title="History">
      <Loadable request={request} empty={<Empty icon={History} title="Nothing has happened yet" />}>{(entries) => <ActivityLines entries={entries} changes />}</Loadable>
      {(request.meta?.last_page ?? 1) > 1 && <Pagination meta={request.meta} onPage={setPage} />}
    </Section>
  )
}

const RELATION = { original: 'Its original', duplicate: 'Its duplicate', visit: 'Same visit' }

function Page({ sample, setSample, refresh }) {
  const { p, summary } = useWorkspace()
  const navigate = useNavigate()
  const [search] = useSearchParams()
  const timeline = search.get('tab') === 'timeline'
  const options = useSampleOptions(sample.project.id).data
  const [dialog, setDialog] = useState(null) // { kind, sample, container }: the sample as it was when the dialog opened
  const [message, setMessage] = useState('')
  const [news, setNews] = useState('')
  const live = useSamplesLive(sample.project.id, refresh, (change, calm) => { if (!change?.id || change.id === sample.id) calm() })
  const { can } = sample
  const own = useRef(sample.version)
  useEffect(() => {
    if (sample.version > own.current) setNews(`This sample changed. Its status is ${labelOf(SAMPLE_STATUS, sample.status)}.`)
    own.current = sample.version
  }, [sample.version, sample.status])
  const close = () => setDialog(null)
  const done = ({ data, message: text }) => {
    close()
    own.current = data.version
    setSample(data)
    setMessage(text)
    setNews('')
  }
  const open = (kind, container = null) => setDialog({ kind, sample, container })
  const back = dialog?.kind === 'back'
  const type = options?.types.find((t) => t.value === sample.sample_type)
  const button = (label, Icon, onClick, props = {}) => <button type="button" className={BTN_GHOST} onClick={onClick} {...props}><Icon className="h-4 w-4" aria-hidden="true" /> {label}</button>
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={TestTube} title={sample.sample_code} desc={<span className="flex flex-wrap items-center gap-x-4 gap-y-1"><SampleStatus value={sample.status} />{!timeline && <><span className="flex items-center gap-1.5">Laboratory: <LabStatus value={sample.laboratory_status} /></span><LiveState live={live} /></>}</span>}>
        {can.update && options && can.next.length > 0 && <button type="button" className={BTN} onClick={() => open('status')}><ArrowRightLeft className="h-4 w-4" aria-hidden="true" /> Change status</button>}
        {can.correct && <Link to="edit" className={BTN_GHOST}><Pencil className="h-4 w-4" aria-hidden="true" /> {sample.status === 'planned' ? 'Edit plan' : 'Edit'}</Link>}
        {can.update && sample.status === 'planned' && <Link to="edit?collect=1" className={BTN_GHOST}><TestTube className="h-4 w-4" aria-hidden="true" /> Enter collection</Link>}
        {can.back && options && button(`Back to ${labelOf(SAMPLE_STATUS, can.back)}`, Undo2, () => open('back'))}
        <Link to="record" className={BTN_GHOST}><Printer className="h-4 w-4" aria-hidden="true" /> Field record</Link>
        {can.delete && <button type="button" className={BTN_DANGER} onClick={() => open('delete')}><Trash2 className="h-4 w-4" aria-hidden="true" /> Delete</button>}
      </PageHeader>
      <Notice ok>{message}</Notice>
      <p role="status" className="sr-only">{news}</p>
      <nav aria-label="Parts of the sample" className="flex gap-1 border-b border-ink/12">
        {[['', 'Details', !timeline], ['?tab=timeline', 'Timeline', timeline]].map(([to, label, here]) => <Link key={label} to={`${SAMPLES_HOME}/${sample.id}${to}`} aria-current={here ? 'page' : undefined} className={`border-b-2 px-3.5 py-2 text-[13.5px] font-semibold focus-visible:-outline-offset-2 ${here ? 'border-leaf-600 text-leaf-700' : 'border-transparent text-ink/65 hover:text-ink'}`}>{label}</Link>)}
      </nav>
      {timeline ? <TimelineTab sample={sample} /> : <>
      {sample.has_results && <Notice ok>{can.correct ? 'This sample has results. A correction of its field record needs a reason, and its results are then marked for review.' : 'This sample has results, so only a Project Manager can correct its field record.'}</Notice>}
      <Warnings rows={sample.warnings.map((w) => w.message)} />
      <div className="grid gap-5 xl:grid-cols-2">
        <Section icon={ClipboardList} title="Summary"><div className="px-4 pb-4 pt-2 sm:px-5"><Details rows={[...summaryRows(sample), ['Depth', depthText(sample, p)], ...(type ? typeRows(sample, type.fields, p) : [])]} /></div></Section>
        <Section icon={ClipboardList} title="Collection"><div className="px-4 pb-4 pt-2 sm:px-5"><Details rows={[...collectionRows(sample, p), 'notes' in sample && ['Notes', sample.notes, true]]} /></div></Section>
      </div>
      <Section icon={FlaskConical} title="Containers and preservation" action={can.correct && options && sample.containers.length < options.max_containers && button('Add a container', Plus, () => open('container'))}>
        {sample.containers.length === 0 ? <Empty icon={FlaskConical} title="No containers yet" /> : (
          <Table
            heads={[...CONTAINER_HEADS, ...(can.correct ? ['Change'] : [])]}
            rows={sample.containers.map((c) => [c.id, [
              ...containerCells(c, sample, p).map((cell, i) => (i === 4 && c.exception_reason ? <span key="x">{cell}<span className="block text-[12.5px] text-ink/75">Differs from the rule: {c.exception_reason}</span></span> : cell)),
              ...(can.correct ? [<span key="b" className="flex gap-1">
                <button type="button" className={ICON_BTN} disabled={!options} title="Edit" aria-label={`Edit container ${c.number}`} onClick={() => open('container', c)}><Pencil className="h-4 w-4" aria-hidden="true" /></button>
                <button type="button" className={ICON_BTN} title="Remove" aria-label={`Remove container ${c.number}`} onClick={() => open('remove', c)}><Trash2 className="h-4 w-4" aria-hidden="true" /></button>
              </span>] : []),
            ]])}
          />
        )}
      </Section>
      <Section icon={Hourglass} title="Holding time"><Holding sample={sample} warnHours={options?.holding_warning_hours} /></Section>
      {(type?.water || sample.readings.length > 0) && (
        <Section icon={Gauge} title="Field readings" action={can.correct && options && sample.status !== 'planned' && button(sample.readings.length ? 'Change' : 'Add readings', Pencil, () => open('readings'))}>
          {sample.readings.length === 0 ? <Empty icon={Gauge} title="No field readings" /> : <Table heads={['Reading', 'Value', 'Instrument', 'Time']} rows={sample.readings.map((r) => [r.parameter, [labelOf(READINGS, r.parameter), ...readingCells(r, sample, p)]])} />}
        </Section>
      )}
      {sample.profile.length > 0 && <Section icon={Layers} title="Depth profile"><Profile sample={sample} /></Section>}
      <SamplePhotos sample={sample} onChange={refresh} />
      <div className="grid gap-5 xl:grid-cols-2">
        <Section icon={GitBranch} title="Status"><StatusLine sample={sample} /></Section>
        <Section icon={Copy} title="Related QC samples">
          {sample.related.length === 0 ? <Empty icon={Copy} title="No duplicates or blanks" /> : <Table heads={['Sample', 'QC kind', 'Relation', 'Status']} rows={sample.related.map((r) => [r.id, [<Link key="l" to={`${SAMPLES_HOME}/${r.id}`} className={LINK}>{r.sample_code}</Link>, labelOf(QC_KINDS, r.qc_kind), RELATION[r.relation], <SampleStatus key="s" value={r.status} />]])} />}
        </Section>
      </div>
      <SampleHistory sample={sample} />
      </>}
      {(back || dialog?.kind === 'status') && <StatusDialog sample={dialog.sample} statuses={options.statuses} next={back ? [dialog.sample.can.back] : dialog.sample.can.next} onStale={refresh} onDone={done} onClose={close} />}
      {dialog?.kind === 'container' && <ContainerDialog sample={dialog.sample} container={dialog.container} options={options} onDone={done} onClose={close} />}
      {dialog?.kind === 'readings' && <ReadingsDialog sample={dialog.sample} options={options} onDone={done} onClose={close} />}
      {dialog?.kind === 'remove' && (
        <ConfirmDialog
          title={`Remove container ${dialog.container.number}?`} confirmLabel="Remove" danger reason="required" consequences={['It is taken off the record. The history keeps it.']} onClose={close}
          onConfirm={async ({ reason }) => done((await api.delete(`/samples/${sample.id}/containers/${dialog.container.id}`, { data: { version: dialog.sample.version, reason } })).data)}
        />
      )}
      {dialog?.kind === 'delete' && (
        <ConfirmDialog
          title={`Delete ${sample.sample_code}?`} confirmLabel="Delete" danger consequences={['This planned sample disappears from the lists.', 'Its ID is never used again.']} onClose={close}
          onConfirm={async () => { await api.delete(`/samples/${sample.id}`); summary.reload(); navigate(SAMPLES_HOME, { replace: true }) }}
        />
      )}
    </div>
  )
}

export default function SampleDetails() {
  return <WithSample>{(context) => <Page {...context} />}</WithSample>
}
