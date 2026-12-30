import { Link } from 'react-router-dom'
import { AlertTriangle, CalendarDays, ClipboardList, CloudUpload, Hourglass, MapPin, MapPinPlus, PenLine, Play, Radio, Smartphone, TestTube } from 'lucide-react'
import { useListParams } from '../../hooks/useListParams.js'
import { fmtDay, fmtTime } from '../../lib/research.js'
import { SAMPLES_HOME } from '../../lib/samples.js'
import { versionName } from '../../lib/sampling.js'
import { BTN_GHOST, Empty, PageHeader, PANEL, StatRow } from '../../components/dashboard/ui.jsx'
import { Loadable, Notice, Section } from '../../components/access/ui.jsx'
import { count, GPS, Phones, recordPath, ROLES, Table, useFieldData } from '../../components/field/desk.jsx'
import { BoundaryMap } from '../../components/project/StudyArea.jsx'
import { LINK, ProjectFilter, Status } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState, Pick } from '../../components/samples/parts.jsx'

const open = (v) => v.problems.errors + v.problems.warnings + v.problems.reported
const newest = (v) => v.phones.map((s) => s.last_sync_at).filter(Boolean).sort().at(-1)
const isActive = (v) => v.status === 'in_progress'
/** value, label, which visits */
const ONLY = [
  ['active', 'Active visits', isActive], ['problems', 'With open problems', (v) => open(v) > 0], ['sites', 'With sites to approve', (v) => v.sites.to_approve > 0],
  ['held', 'With records to decide about', (v) => v.held > 0], ['unsigned', 'Finished, not signed', (v) => v.finished_at && !v.locked_at], ['signed', 'Signed', (v) => v.locked_at],
]
const sum = (rows, of) => rows.reduce((n, v) => n + of(v), 0)

function Problems({ visit }) {
  const { errors, warnings, reported } = visit.problems
  const parts = [errors && count(errors, 'error'), warnings && count(warnings, 'open warning'), reported && `${reported} reported`, visit.held && `${count(visit.held, 'record')} to decide about`, visit.attention && `${visit.attention} not accepted yet`].filter(Boolean)
  return parts.length ? <span className="flex items-start gap-1.5"><AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-[#9a4a06]" aria-hidden="true" /> <span>{parts.join(', ')}</span></span> : 'None'
}

function Visits({ rows }) {
  const { p } = useWorkspace()
  return (
    <Table
      heads={['Visit', 'State', 'Team', 'Sites', 'Samples', 'Problems', 'Signatures', 'Last sync']}
      rows={rows.map((v) => [v.id, [
        <span key="v"><Link to={recordPath(v.id)} className={LINK}>{versionName(v.plan)}</Link><span className="block">{fmtDay(v.start_date, p)}{v.end_date !== v.start_date && ` – ${fmtDay(v.end_date, p)}`}</span></span>,
        <span key="s"><Status value={v.status} />{v.paused_at && <span className="mt-1 block">Paused</span>}{v.finished_at && <span className="mt-1 block">{fmtTime(v.finished_at, p)}</span>}</span>,
        v.team.map((m) => (m.is_leader ? `${m.name} (leader)` : m.name)).join(', ') || null,
        <span key="i" className="tabular-nums">{v.sites.done} of {v.sites.total} done{v.sites.skipped > 0 && `, ${v.sites.skipped} skipped`}{v.sites.to_approve > 0 && <strong className="block">{count(v.sites.to_approve, 'site')} to approve</strong>}</span>,
        <span key="c" className="tabular-nums">{v.samples.collected} of {v.samples.planned}{v.samples.qc > 0 && <span className="block">{v.samples.qc} blanks and duplicates</span>}</span>,
        <Problems key="p" visit={v} />,
        v.signatures.length ? v.signatures.map((s) => <span key={`${s.role}-${s.signed_at}`} className="block">{ROLES[s.role]}: {s.printed_name}</span>) : 'Not signed',
        newest(v) ? fmtTime(newest(v), p) : v.phones.length ? 'No sync yet' : 'No phone prepared',
      ]])}
    />
  )
}

function Monitor({ projectId, only, setParams }) {
  const { p } = useWorkspace()
  const { request, live } = useFieldData(`/projects/${projectId}/field-monitor`, projectId)
  const d = request.error ? null : request.data // nothing stays on the page after the access ended
  const visits = d?.visits ?? []
  const to = (value) => `?${new URLSearchParams({ project_id: projectId, only: value })}#visits`
  const total = (of) => (d ? sum(visits, of) : null)
  const active = visits.filter(isActive)
  const name = (id) => { const v = visits.find((row) => row.id === id); return v ? `${v.plan.name}, ${fmtDay(v.start_date, p)}` : '' }
  const phones = visits.flatMap((v) => v.phones.map((s) => ({ ...s, visit_id: v.id }))).sort((a, b) => (b.last_sync_at ?? '').localeCompare(a.last_sync_at ?? ''))
  const points = (d?.points ?? []).map((s) => ({ id: s.id, name: s.sample_code, lat: s.latitude, lng: s.longitude, color: '#1d6fa8', href: `${SAMPLES_HOME}/${s.id}`, lines: [`Collected ${fmtTime(s.collected_at, p)}`, `Received ${fmtTime(s.received_at, p)}`, GPS[s.gps_source]].filter(Boolean) }))
  const shown = visits.filter(ONLY.find(([value]) => value === only)?.[2] ?? (() => true))
  return (
    <>
      <LiveState live={live} />
      <Notice>{request.error?.message}</Notice>
      <StatRow
        items={[
          { icon: Play, label: 'Active visits', value: d && active.length, note: active.some((v) => v.paused_at) ? `${active.filter((v) => v.paused_at).length} paused` : 'Started and not finished', to: to('active') },
          { icon: MapPin, label: 'Sites done', value: total((v) => v.sites.done), note: d && `Of ${sum(visits, (v) => v.sites.total)}, ${sum(visits, (v) => v.sites.skipped)} skipped`, to: to('') },
          { icon: TestTube, label: 'Samples collected', value: total((v) => v.samples.collected), note: d && `Of ${sum(visits, (v) => v.samples.planned)} in the plan`, to: to('') },
          { icon: AlertTriangle, label: 'Open problems', value: total(open), note: 'Errors, warnings and reports', to: to('problems') },
          { icon: MapPinPlus, label: 'Sites to approve', value: total((v) => v.sites.to_approve), note: 'Proposed in the field', to: to('sites') },
          { icon: Hourglass, label: 'Records to decide', value: total((v) => v.held), note: 'Sent after a project or access changed', to: to('held') },
          { icon: PenLine, label: 'Signed visits', value: d && visits.filter((v) => v.locked_at).length, note: 'Locked field records', to: to('signed') },
          { icon: CloudUpload, label: 'Waiting on phones', value: total((v) => sum(v.phones, (s) => s.waiting)), note: 'As of the last sync of each phone', to: to('active') },
        ]}
      />
      <Section icon={ClipboardList} title="Visits" action={<div className="w-60"><Pick label="Show" all="All visits" value={only} list={ONLY.map(([value, label]) => [value, label])} onChange={(value) => setParams({ only: value })} /></div>}>
        <div id="visits" className="scroll-mt-24"><Loadable request={request}>{() => (shown.length ? <Visits rows={shown} /> : <Empty icon={ClipboardList} title={visits.length ? 'No visit fits this filter' : 'No field work yet'}>{!visits.length && 'Visits of today, started visits and those finished in the last 14 days appear here.'}</Empty>)}</Loadable></div>
      </Section>
      <div className="grid gap-5 xl:grid-cols-2">
        <Section icon={MapPin} title="Last sampling points">
          <div className="space-y-3 p-4">
            <BoundaryMap points={points} label="Where the newest samples were taken" className="h-80" />
            <p className="text-[12px] text-ink/70">{d && !points.length ? 'No sample with a position yet.' : 'Where samples were taken. It is not the position of a person.'}</p>
          </div>
        </Section>
        <Section icon={Smartphone} title="Phones"><Loadable request={request}>{() => (phones.length ? <Phones rows={phones} withVisit={(s) => name(s.visit_id)} onChange={request.refresh} /> : <Empty icon={Smartphone} title="No phone prepared a visit yet" />)}</Loadable></Section>
      </div>
    </>
  )
}

/** The field work of a project, as the phones report it. */
export default function MonitorPage() {
  const [params, setParams] = useListParams({ project_id: '', only: '' })
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Radio} title="Field monitor" desc="Visits, samples and problems in the field, as soon as a phone sends them.">
        <Link to="/dashboard/schedule" className={BTN_GHOST}><CalendarDays className="h-4 w-4" aria-hidden="true" /> Schedule</Link>
        <Link to="/field" className={BTN_GHOST}><Smartphone className="h-4 w-4" aria-hidden="true" /> Field Mode</Link>
      </PageHeader>
      <section aria-label="Project" className={`${PANEL} p-4`}><div className="sm:w-72"><ProjectFilter required value={params.project_id} onChange={(id) => setParams({ project_id: id, only: '' })} /></div></section>
      {params.project_id ? <Monitor key={params.project_id} projectId={params.project_id} only={params.only} setParams={setParams} /> : <section className={PANEL}><Empty icon={Radio} title="Choose a project" /></section>}
    </div>
  )
}
