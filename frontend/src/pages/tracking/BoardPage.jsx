import { useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { AlertTriangle, ClipboardList, Clock, Hourglass, MapPin, PackageOpen, PackageSearch, Pause, Play, Radar, ScanLine, TestTube, UserRound } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { useServerNow, useTrackingLive } from '../../hooks/useTracking.js'
import { fmtTime, SAMPLE_STATUS } from '../../lib/research.js'
import { SAMPLES_HOME, TYPES } from '../../lib/samples.js'
import { LAB_STATUS, ONLY } from '../../lib/tracking.js'
import { BTN_GHOST, Empty, PageHeader, PANEL, SearchBox, StatRow } from '../../components/dashboard/ui.jsx'
import { Loadable, Notice, Pagination, Section } from '../../components/access/ui.jsx'
import { LINK, ProjectFilter } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState, Pick, useSampleOptions } from '../../components/samples/parts.jsx'
import { Condition, ContainerTable, useTrackingOptions } from '../../components/tracking/parts.jsx'

const FILTERS = { project_id: '', search: '', sampling_site_id: '', sample_type: '', status: '', laboratory: '', holder: '', location: '', only: '' }

/** Names with their number of containers; one press filters the page. */
function Counts({ rows, empty, onPick, value }) {
  const most = Math.max(1, ...rows.map((r) => r.count))
  if (!rows.length) return <Empty icon={PackageSearch} title={empty} />
  return (
    <ul className="max-h-80 overflow-y-auto py-1">
      {rows.map((r) => {
        const inside = <><span className="flex justify-between gap-3"><span className="min-w-0 wrap-anywhere">{r.label}</span><strong className="tabular-nums">{r.count}</strong></span><span className="mt-1 block h-1.5 rounded bg-ink/8" aria-hidden="true"><span className="block h-full rounded bg-leaf-600" style={{ width: `${(100 * r.count) / most}%` }} /></span></>
        return <li key={r.key}>{r.pick === undefined ? <span className="block px-4 py-2 text-[13px] text-ink sm:px-5">{inside}</span> : <button type="button" aria-pressed={value === r.pick} onClick={() => onPick(value === r.pick ? '' : r.pick)} className={`block w-full px-4 py-2 text-left text-[13px] text-ink focus-visible:-outline-offset-2 sm:px-5 ${value === r.pick ? 'bg-mint' : 'hover:bg-mint/60'}`}>{inside}</button>}</li>
      })}
    </ul>
  )
}

function Events({ rows, p }) {
  if (!rows.length) return <Empty icon={Clock} title="No custody event yet">Scan a container and record who has it.</Empty>
  return (
    <ol className="max-h-80 divide-y divide-ink/6 overflow-y-auto">
      {rows.map((e) => (
        <li key={e.id} className="px-4 py-2.5 text-[13px] text-ink sm:px-5">
          <p className="flex flex-wrap items-center gap-x-2 gap-y-1"><strong>{e.corrects_id ? 'Correction' : e.title}</strong> <Link to={`${SAMPLES_HOME}/${e.sample.id}?tab=timeline&container=${e.container.id}`} className={`${LINK} wrap-anywhere`}>{e.sample.sample_code}, container {e.container.number}</Link> {e.condition && e.condition !== 'good' && <Condition value={e.condition} />}</p>
          <p className="text-ink/75 wrap-anywhere">{e.person}, {fmtTime(e.at, p)}{e.location && `, ${e.location}`}</p>
        </li>
      ))}
    </ol>
  )
}

function Board({ projectId, params, setParams }) {
  const { user, p } = useWorkspace()
  const { project_id: _p, page, only, ...filters } = params
  const [paused, setPaused] = useState(false)
  const [waiting, setWaiting] = useState(0)
  const stopped = useRef(false)
  stopped.current = paused
  const [search, setSearch] = useDebouncedInput(params.search, (text) => setParams({ search: text }))
  // Paused: the background checks of the page stop too, so nothing moves while somebody reads.
  const board = useApi(`/projects/${projectId}/tracking-board`, filters, String(projectId), { live: !paused })
  const list = useApi(`/projects/${projectId}/containers`, { ...filters, only, current: 1, page, per_page: 25 }, String(projectId), { live: !paused })
  const live = useTrackingLive(projectId, () => { if (stopped.current) setWaiting((n) => n + 1); else { board.refresh(); list.refresh() } }, (m) => ['sample', 'custody', 'code'].includes(m.type))
  const now = useServerNow(board.meta?.server_time)
  const options = useTrackingOptions(projectId).data
  const hours = useSampleOptions(null).data?.holding_warning_hours
  const d = board.data
  const pick = (key, label, all, rows) => <Pick label={label} all={all} value={params[key]} list={rows} onChange={(value) => setParams({ [key]: value })} />
  const to = (key) => `?${new URLSearchParams(Object.entries({ ...params, page: '', only: key }).filter(([, v]) => v))}#containers`
  const part = (key, filter, icon, title, empty, columns) => (
    <Section icon={icon} title={title} action={d?.counts[key] > d?.[key].length && <Link to={to(filter)} className={`${LINK} text-[13px]`}>All {d.counts[key]}</Link>}>
      <Loadable request={board}>{(b) => { const rows = b[key]; return rows.length ? <ContainerTable rows={rows} now={now} hours={hours} columns={columns} /> : <Empty icon={icon} title={empty} /> }}</Loadable>
    </Section>
  )
  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <LiveState live={live} />
        <span className="flex flex-wrap items-center gap-3 text-[13px] text-ink">
          {paused && <strong role="status">{waiting ? `Paused. ${waiting} ${waiting === 1 ? 'change' : 'changes'} waiting.` : 'Paused'}</strong>}
          <button type="button" className={BTN_GHOST} aria-pressed={paused} onClick={() => { setPaused(!paused); setWaiting(0) }}>{paused ? <Play className="h-4 w-4" aria-hidden="true" /> : <Pause className="h-4 w-4" aria-hidden="true" />} {paused ? 'Continue' : 'Pause'}</button>
        </span>
      </div>
      <section aria-label="Filters" className={`${PANEL} filter-row p-4`}>
        <SearchBox value={search} onChange={setSearch} placeholder="Sample ID or field ID" />
        {pick('sampling_site_id', 'Site', 'All sites', (options?.sites ?? []).map((s) => [s.id, `${s.site_name} (${s.site_code})`]))}
        {pick('sample_type', 'Type', 'All types', TYPES)}
        {pick('status', 'Status', 'All open samples', SAMPLE_STATUS)}
        {pick('laboratory', 'Laboratory status', 'Any laboratory status', Object.entries(LAB_STATUS).map(([value, [label]]) => [value, label]))}
        {pick('holder', 'Holder', 'All holders', [['none', 'Nobody'], ...(options?.holders ?? []).map((h) => [String(h.id), h.id === user.id ? `${h.name} (you)` : h.name])])}
        {pick('location', 'Last known location', 'All locations', (options?.locations ?? []).map((name) => [name, name]))}
      </section>
      <Notice>{board.error?.message}</Notice>
      <StatRow
        items={[
          { icon: TestTube, label: 'Containers', value: d?.counts.containers, note: 'Of samples that are not finished', to: to('') }, { icon: UserRound, label: 'With a person', value: d?.counts.held, note: 'Somebody has them now', to: to('') },
          { icon: PackageSearch, label: 'No custody event yet', value: d?.counts.untracked, note: 'Nobody has scanned them', to: to('untracked') }, { icon: Clock, label: 'Custody gap', value: d?.counts.gaps, note: d ? `Nothing for more than ${d.gap_hours} hours` : '', to: to('gap') },
          { icon: Hourglass, label: 'Holding time', value: d?.counts.holding, note: 'Ends soon or is over', to: to('holding') }, { icon: AlertTriangle, label: 'Open problems', value: d?.counts.problems, note: 'Damaged, leaking, lost …', to: to('problems') },
          { icon: MapPin, label: 'Locations', value: d?.by_location.length, note: 'With a container', to: to('') }, { icon: ScanLine, label: 'Holders', value: d?.by_holder.filter((h) => h.id).length, note: 'People with a container', to: to('') },
        ]}
      />
      <div className="grid gap-5 xl:grid-cols-3">
        <Section icon={UserRound} title="By holder"><Loadable request={board}>{(b) => <Counts value={params.holder} onPick={(holder) => setParams({ holder })} empty="No containers" rows={b.by_holder.map((h, i) => ({ key: i, label: h.name ? (h.id === user.id ? `${h.name} (you)` : h.name) : h.tracked ? 'Nobody, e.g. in storage' : 'Not recorded yet', count: h.count, pick: h.id ? String(h.id) : undefined }))} />}</Loadable></Section>
        <Section icon={MapPin} title="By last known location"><Loadable request={board}>{(b) => <Counts value={params.location} onPick={(location) => setParams({ location })} empty="No location yet" rows={b.by_location.map((l) => ({ key: l.name, label: l.name, count: l.count, pick: l.name }))} />}</Loadable><p className="border-t border-ink/8 px-4 py-2.5 text-[12px] text-ink/70 sm:px-5">From the last recorded scan. It is not a live position.</p></Section>
        <Section icon={Clock} title="Latest custody events"><Loadable request={board}>{(b) => <Events rows={b.events} p={p} />}</Loadable></Section>
      </div>
      <div className="grid gap-5">
        {part('gaps', 'gap', Clock, 'Custody gaps', 'No custody gap', ['holder', 'place', 'since', 'status'])}
        {part('holding', 'holding', Hourglass, 'Holding time ends soon or is over', 'No holding time ends soon', ['holder', 'place', 'holding', 'status'])}
        {part('problems', 'problems', AlertTriangle, 'Open problems', 'No open problem', ['holder', 'place', 'condition', 'status'])}
      </div>
      <Section icon={PackageOpen} title="All containers" action={<div className="w-60">{pick('only', 'Show', 'All containers', ONLY)}</div>}>
        <div id="containers" className="scroll-mt-24"><Loadable request={list} empty={<Empty icon={PackageOpen} title="No container fits these filters" />}>{(rows) => <ContainerTable rows={rows} now={now} hours={hours} columns={['type', 'holder', 'place', 'since', 'holding', 'status']} />}</Loadable></div>
        <Pagination meta={list.meta} onPage={(next) => setParams({ page: next })} />
      </Section>
    </>
  )
}

/** Where the containers of a project are, from the last thing somebody recorded. */
export default function BoardPage() {
  const [params, setParams] = useListParams(FILTERS)
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Radar} title="Tracking board" desc="Who has the containers of a project, and where they were seen last.">
        <Link to={`/dashboard/check-lists${params.project_id && `?project_id=${params.project_id}`}`} className={BTN_GHOST}><ClipboardList className="h-4 w-4" aria-hidden="true" /> Check lists</Link>
        <Link to="/dashboard/scan" className={BTN_GHOST}><ScanLine className="h-4 w-4" aria-hidden="true" /> Scan</Link>
      </PageHeader>
      <section aria-label="Project" className={`${PANEL} p-4`}><div className="sm:w-72"><ProjectFilter required value={params.project_id} onChange={(id) => setParams({ ...FILTERS, project_id: id })} /></div></section>
      {params.project_id ? <Board key={params.project_id} projectId={params.project_id} params={params} setParams={setParams} /> : <section className={PANEL}><Empty icon={Radar} title="Choose a project" /></section>}
    </div>
  )
}
