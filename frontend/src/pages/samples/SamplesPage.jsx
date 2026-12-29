import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Archive, Ban, Barcode, Columns3, Download, FileUp, Plus, TestTube, X } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useListParams } from '../../hooks/useListParams.js'
import { api, apiError } from '../../lib/api.js'
import { can } from '../../lib/access.js'
import { fmtTime } from '../../lib/research.js'
import { collectedOf, depthOf, fractionOf, plannedOf, QC_KINDS, SAMPLES_HOME, typeName, zoneOf } from '../../lib/samples.js'
import { labelOf } from '../../lib/research.js'
import { BTN, BTN_GHOST, DataTable, Empty, PageHeader, PANEL, TD, TH } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, downloadFromApi, Loadable, Notice, Pagination } from '../../components/access/ui.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import SampleCards from '../../components/samples/SampleCards.jsx'
import SampleFilters, { FILTERS } from '../../components/samples/SampleFilters.jsx'
import { LabStatus } from '../../components/tracking/parts.jsx'
import { LAB_STATUS } from '../../lib/tracking.js'
import { BulkResult, HoldingLeft, LiveState, Pick, SampleStatus, SampleTabs, useNow, useSampleOptions, useSamplesLive } from '../../components/samples/parts.jsx'

const SORT = [
  ['updated_at:desc', 'Last changed'], ['collected:desc', 'Collected, newest first'], ['collected:asc', 'Collected, oldest first'], ['sample_code:asc', 'Sample ID'], ['field_code:asc', 'Field ID'], ['site:asc', 'Site'],
  ['sample_type:asc', 'Type'], ['status:asc', 'Status'], ['depth:asc', 'Depth, top first'], ['holding_ends_at:asc', 'Holding time, first to end'],
]
/** key: [name, content(sample, { p, now, hours })] */
const COLUMNS = {
  field: ['Field ID', (s) => s.field_code], project: ['Project', (s) => s.project.name], site: ['Site', (s) => `${s.sampling_site.site_name} (${s.sampling_site.site_code})`],
  type: ['Type', (s) => typeName(s.sample_type)], qc: ['QC kind', (s) => labelOf(QC_KINDS, s.qc_kind)],
  collected: ['Collected', (s, { p }) => (s.collection_date ? <>{collectedOf(s, p)}<span className="block text-[12px] text-ink/65">{zoneOf(s)}</span></> : plannedOf(s, p) ? `Planned for ${plannedOf(s, p)}` : null)],
  depth: ['Depth', (s, { p }) => depthOf(s, p)], fraction: ['Filtered', fractionOf], collector: ['Collector', (s) => s.collector?.name],
  holding: ['Holding time', (s, { now, hours }) => <HoldingLeft sample={s} now={now} warnHours={hours} />], containers: ['Containers', (s) => s.containers_count], photos: ['Photos', (s) => s.photos_count],
  updated: ['Last changed', (s, { p }) => fmtTime(s.updated_at, p)], status: ['Status', (s) => <SampleStatus value={s.status} />],
  laboratory: ['Laboratory', (s) => <LabStatus value={s.laboratory_status} />],
}
const START = ['site', 'type', 'collected', 'depth', 'collector', 'holding', 'status']
const KEPT = 'metalindex.sample-columns'
const readColumns = () => {
  try {
    const kept = JSON.parse(localStorage.getItem(KEPT))
    return Array.isArray(kept) && kept.length ? kept.filter((key) => COLUMNS[key]) : START
  } catch {
    return START
  }
}

function ColumnChoice({ columns, onChange }) {
  return (
    <fieldset className={`${PANEL} p-4`}>
      <legend className="sr-only">Columns of the list</legend>
      <div className="grid grid-cols-2 gap-2 text-[13px] text-ink sm:grid-cols-4 xl:grid-cols-7">
        {Object.entries(COLUMNS).map(([key, [label]]) => (
          <label key={key} className="flex min-h-8 items-center gap-2"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={columns.includes(key)} disabled={columns.length === 1 && columns.includes(key)} onChange={(e) => onChange(Object.keys(COLUMNS).filter((k) => (k === key ? e.target.checked : columns.includes(k))))} /> {label}</label>
        ))}
      </div>
    </fieldset>
  )
}

/** Where the samples are on their way through the laboratory. One press filters the list. */
function LaboratoryCounts({ counts, value, onPick }) {
  return (
    <section aria-label="Laboratory status" className="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-ink/12 bg-ink/12 sm:grid-cols-4 xl:grid-cols-7">
      {Object.entries(LAB_STATUS).map(([key, [label]]) => (
        <button key={key} type="button" aria-pressed={value === key} onClick={() => onPick(value === key ? '' : key)} className={`px-3.5 py-2.5 text-left text-[12.5px] text-ink last:max-xl:col-span-2 focus-visible:-outline-offset-2 ${value === key ? 'bg-mint font-semibold' : 'bg-white hover:bg-mint/60'}`}>
          {label}<strong className="block font-display text-[20px] leading-tight tabular-nums">{counts?.[key] ?? '…'}</strong>
        </button>
      ))}
    </section>
  )
}

export default function SamplesPage() {
  const { user, p, readOnly, summary: menu } = useWorkspace()
  const [params, setParams] = useListParams({ ...FILTERS, sort: '' })
  const { sort, page, ...filters } = params
  const [column, direction] = sort.split(':')
  const request = useApi('/samples', { ...filters, page, sort: column, direction })
  const numbers = useApi(filters.project_id ? `/projects/${filters.project_id}/samples/summary` : '/samples/summary')
  const refresh = () => { request.refresh(); numbers.refresh() }
  const live = useSamplesLive(filters.project_id, refresh)
  const hours = useSampleOptions(null).data?.holding_warning_hours
  const now = useNow()
  const [columns, setColumns] = useState(readColumns)
  const [choosing, setChoosing] = useState(false)
  const [chosen, setChosen] = useState([])
  const [dialog, setDialog] = useState(null)
  const [result, setResult] = useState(null)
  const [failure, setFailure] = useState('')
  const filtered = Object.values(filters).some(Boolean)
  const mayCreate = request.meta?.can_create && !readOnly
  const here = filters.project_id ? `?project_id=${filters.project_id}` : ''
  const query = new URLSearchParams(Object.entries({ ...filters, sort: column, direction }).filter(([, value]) => value)).toString()
  const rows = request.data ?? []
  const open = rows.filter((s) => s.can.update).map((s) => s.id)
  const toggle = (ids, on) => setChosen((all) => (on ? [...new Set([...all, ...ids])] : all.filter((id) => !ids.includes(id))))
  const bulk = (action) => async ({ reason }) => {
    const { data } = await api.post('/samples/bulk', { action, ids: chosen, reason: reason ?? null })
    setDialog(null)
    setResult(data.data)
    setChosen(data.data.filter((r) => !r.ok).map((r) => r.id))
    refresh()
    menu.reload()
  }
  const keep = (next) => {
    setColumns(next)
    try { localStorage.setItem(KEPT, JSON.stringify(next)) } catch { /* the choice holds until the page is closed */ }
  }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={TestTube} title="Samples" desc={<LiveState live={live} />}>
        {rows.length > 0 && <button type="button" className={BTN_GHOST} onClick={() => { setFailure(''); downloadFromApi('/samples/export', { ...filters, sort: column, direction }, 'samples.csv').catch((err) => setFailure(apiError(err).message)) }}><Download className="h-4 w-4" aria-hidden="true" /> Export CSV</button>}
        {rows.length > 0 && can(user, 'samples.print_labels') && <Link to={`/dashboard/labels?${query}`} className={BTN_GHOST}><Barcode className="h-4 w-4" aria-hidden="true" /> Print labels</Link>}
        {mayCreate && can(user, 'field_data.import') && <Link to={`${SAMPLES_HOME}/import${here}`} className={BTN_GHOST}><FileUp className="h-4 w-4" aria-hidden="true" /> Import CSV</Link>}
        {mayCreate && <Link to={`${SAMPLES_HOME}/new${here}`} className={BTN}><Plus className="h-4 w-4" aria-hidden="true" /> New sample</Link>}
      </PageHeader>
      <SampleTabs />
      <Notice>{failure}</Notice>
      <SampleCards request={numbers} projectId={filters.project_id} />
      <LaboratoryCounts counts={numbers.data?.by_laboratory} value={filters.laboratory} onPick={(laboratory) => setParams({ laboratory })} />
      <SampleFilters params={params} setParams={setParams}>
        <Pick label="Sort by" all="Newest first" value={sort} list={SORT} onChange={(value) => setParams({ sort: value })} />
        <button type="button" className={BTN_GHOST} aria-expanded={choosing} onClick={() => setChoosing(!choosing)}><Columns3 className="h-4 w-4" aria-hidden="true" /> Columns</button>
      </SampleFilters>
      {choosing && <ColumnChoice columns={columns} onChange={keep} />}
      {result && <BulkResult rows={result} onClose={() => setResult(null)} />}
      {chosen.length > 0 && (
        <section aria-label="Chosen samples" className={`${PANEL} sticky top-2 z-20 flex flex-wrap items-center gap-2 px-4 py-3 text-[13px] text-ink`}>
          <strong className="mr-2">{chosen.length} chosen</strong>
          <button type="button" className={BTN_GHOST} onClick={() => setDialog('store')}><Archive className="h-4 w-4" aria-hidden="true" /> Store</button>
          <button type="button" className={BTN_GHOST} onClick={() => setDialog('cancel')}><Ban className="h-4 w-4" aria-hidden="true" /> Cancel samples</button>
          <button type="button" className={BTN_GHOST} onClick={() => setChosen([])}><X className="h-4 w-4" aria-hidden="true" /> Clear</button>
        </section>
      )}
      <section className={PANEL} aria-label="List of samples">
        <Loadable
          request={request}
          empty={(
            <Empty icon={TestTube} title={filtered ? 'No sample matches these filters' : 'No samples yet'}>
              {filtered ? 'Change the search or the filters.' : mayCreate ? 'Enter the first sample, import a file, or prepare the samples of a planned visit.' : 'Samples appear here when a Project Manager or Researcher of your projects enters them.'}
            </Empty>
          )}
        >
          {() => (
            <div className="overflow-x-auto">
              <DataTable className="min-w-260">
                <thead className="border-b border-ink/8">
                  <tr>
                    <th scope="col" className={TH}><span className="flex items-center gap-2">{open.length > 0 && <input type="checkbox" className="h-4 w-4 accent-leaf-600" aria-label="Choose all samples of this page" checked={open.every((id) => chosen.includes(id))} onChange={(e) => toggle(open, e.target.checked)} />} Sample</span></th>
                    {columns.map((key) => <th key={key} scope="col" className={TH}>{COLUMNS[key][0]}</th>)}
                  </tr>
                </thead>
                <tbody className="divide-y divide-ink/6">
                  {rows.map((s) => (
                    <tr key={s.id}>
                      <td className={TD}><span className="flex items-center gap-2">{s.can.update && <input type="checkbox" className="h-4 w-4 shrink-0 accent-leaf-600" aria-label={`Choose ${s.sample_code}`} checked={chosen.includes(s.id)} onChange={(e) => toggle([s.id], e.target.checked)} />}<Link to={`${SAMPLES_HOME}/${s.id}`} className={`${LINK} wrap-anywhere`}>{s.sample_code}</Link></span></td>
                      {columns.map((key) => <td key={key} className={TD}>{COLUMNS[key][1](s, { p, now, hours }) ?? '–'}</td>)}
                    </tr>
                  ))}
                </tbody>
              </DataTable>
            </div>
          )}
        </Loadable>
        <Pagination meta={request.meta} onPage={(next) => setParams({ page: next })} />
      </section>
      {dialog === 'store' && <ConfirmDialog title={`Store ${chosen.length} ${chosen.length === 1 ? 'sample' : 'samples'}?`} confirmLabel="Store" consequences={['Collected samples get the status Stored.', 'Others are left as they are, and you see why.']} onConfirm={bulk('store')} onClose={() => setDialog(null)} />}
      {dialog === 'cancel' && <ConfirmDialog title={`Cancel ${chosen.length} ${chosen.length === 1 ? 'sample' : 'samples'}?`} confirmLabel="Cancel samples" danger reason="required" consequences={['They stay in the list with the status Cancelled.', 'Their IDs are never used again.']} onConfirm={bulk('cancel')} onClose={() => setDialog(null)} />}
    </div>
  )
}
