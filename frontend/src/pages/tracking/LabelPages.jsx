import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { Barcode, StickyNote, TestTube } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { useTrackingLive } from '../../hooks/useTracking.js'
import { SAMPLE_STATUS } from '../../lib/research.js'
import { nameOf, TYPES, typeName } from '../../lib/samples.js'
import { BTN_GHOST, DataTable, Empty, Field, INPUT, PageHeader, PANEL, SearchBox, TD, TH } from '../../components/dashboard/ui.jsx'
import { Loadable, Notice, Pagination } from '../../components/access/ui.jsx'
import { ProjectFilter } from '../../components/research/RecordPage.jsx'
import { LiveState, Pick, SampleStatus, useSampleOptions } from '../../components/samples/parts.jsx'
import { LabelFiles, LabelForm, useLabelFiles } from '../../components/tracking/labels.jsx'
import { containerName, useTrackingOptions } from '../../components/tracking/parts.jsx'

const FILTERS = { project_id: '', search: '', sampling_visit_id: '', sampling_site_id: '', sample_type: '', status: '', only: '', container_ids: '', sample_ids: '' }
const numbers = (text) => text.split(',').map(Number).filter(Boolean)

/** Containers of the project to print for: single ones, or all of a visit. */
function Choice({ projectId, params, setParams, chosen, setChosen }) {
  const [search, setSearch] = useDebouncedInput(params.search, (text) => setParams({ search: text }))
  const options = useSampleOptions(projectId).data
  const { project_id: _p, page, container_ids: ids, sample_ids: samples, status, ...filters } = params
  // The list of samples can be filtered by several statuses; here it is one.
  const request = useApi(`/projects/${projectId}/containers`, { ...filters, status: status.includes(',') ? '' : status, page, per_page: 25, container_ids: ids ? numbers(ids) : null, sample_ids: samples ? numbers(samples) : null }, String(projectId))
  const rows = request.data ?? []
  const toggle = (list, on) => setChosen((all) => (on ? [...new Set([...(all.visit ? [] : all.ids), ...list])] : all.ids.filter((id) => !list.includes(id))))
  const pick = (key, label, all, list) => <Pick label={label} all={all} value={params[key]} list={list} onChange={(value) => setParams({ [key]: value })} />
  const box = 'h-4 w-4 shrink-0 accent-leaf-600'
  return (
    <section aria-label="Containers" className={PANEL}>
      <div className="filter-row border-b border-ink/10 p-4">
        <SearchBox value={search} onChange={setSearch} placeholder="Sample ID or field ID" />
        {pick('sampling_visit_id', 'Visit', 'All visits', (options?.visits ?? []).map((v) => [v.id, `${v.start_date}, ${v.plan}`]))}
        {pick('sampling_site_id', 'Site', 'All sites', (options?.sites ?? []).map((s) => [s.id, `${s.site_name} (${s.site_code})`]))}
        {pick('sample_type', 'Type', 'All types', TYPES)}
        <Pick label="Status" all="All statuses" value={status.includes(',') ? '' : status} list={SAMPLE_STATUS} onChange={(value) => setParams({ status: value })} />
        {pick('only', 'Labels', 'With and without a label', [['unprinted', 'No label made yet']])}
        {(ids || samples) && <button type="button" className={BTN_GHOST} onClick={() => setParams({ container_ids: '', sample_ids: '' })}>Show all containers</button>}
      </div>
      <Loadable request={request} empty={<Empty icon={TestTube} title="No container found">Change the filters, or add containers to the samples of this project.</Empty>}>
        {() => (
          <div className="overflow-x-auto">
            <DataTable className="dash-table-small">
              <thead className="border-b border-ink/8"><tr><th scope="col" className={TH}><label className="flex items-center gap-2"><input type="checkbox" className={box} aria-label="Choose all containers of this page" checked={rows.every((c) => chosen.ids.includes(c.id))} onChange={(e) => toggle(rows.map((c) => c.id), e.target.checked)} /> Container</label></th>{['Sample type', 'Status', 'Labels made'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
              <tbody className="divide-y divide-ink/6">
                {rows.map((c) => (
                  <tr key={c.id}>
                    <td className={TD}><label className="flex items-center gap-2.5"><input type="checkbox" className={box} aria-label={`Choose ${containerName(c)}`} checked={chosen.ids.includes(c.id)} onChange={(e) => toggle([c.id], e.target.checked)} /><span className="wrap-anywhere"><strong>{c.sample.sample_code}</strong><span className="block text-[12px] text-ink/70">Container {c.number}, {nameOf(c.type)}</span></span></label></td>
                    <td className={TD}>{typeName(c.sample.sample_type)}</td><td className={TD}><SampleStatus value={c.sample.status} /></td><td className={`${TD} tabular-nums`}>{c.prints}</td>
                  </tr>
                ))}
              </tbody>
            </DataTable>
          </div>
        )}
      </Loadable>
      <div className="flex flex-wrap items-center gap-2 border-t border-ink/8 px-4 py-3 text-[13px] text-ink">
        <strong className="mr-1" role="status">{chosen.visit ? 'All containers of the visit' : `${chosen.ids.length} chosen`}</strong>
        {params.sampling_visit_id && !chosen.visit && <button type="button" className={BTN_GHOST} onClick={() => setChosen({ ids: [], visit: params.sampling_visit_id })}>Choose the whole visit</button>}
        {(chosen.visit || chosen.ids.length > 0) && <button type="button" className={BTN_GHOST} onClick={() => setChosen([])}>Clear</button>}
      </div>
      <Pagination meta={request.meta} onPage={(next) => setParams({ page: next })} />
    </section>
  )
}

export function PrintLabels() {
  const [params, setParams] = useListParams(FILTERS)
  const { project_id: projectId } = params
  const [chosen, keep] = useState({ ids: numbers(params.container_ids), visit: null })
  const setChosen = (next) => keep((old) => { const value = next instanceof Function ? next(old) : next; return Array.isArray(value) ? { ids: value, visit: null } : value })
  const [page, setPage] = useState(1)
  const [message, setMessage] = useState('')
  const options = useTrackingOptions(projectId || null)
  const files = useLabelFiles(projectId || null, 'labels', page)
  const live = useTrackingLive(projectId, files.refresh, (m) => m.type === 'label')
  const change = (patch) => { if ('sampling_visit_id' in patch && chosen.visit) setChosen([]); setParams(patch) }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Barcode} title="Print labels" desc={projectId ? <LiveState live={live} /> : 'QR codes and barcodes for the containers of a project.'}>
        <Link to={`/dashboard/preprinted-labels${projectId && `?project_id=${projectId}`}`} className={BTN_GHOST}><StickyNote className="h-4 w-4" aria-hidden="true" /> Pre-printed labels</Link>
      </PageHeader>
      <section aria-label="Project" className={`${PANEL} p-4`}><div className="sm:w-72"><ProjectFilter required value={projectId} onChange={(id) => { setChosen([]); setPage(1); setParams({ ...FILTERS, project_id: id }) }} /></div></section>
      <Notice ok>{message}</Notice>
      <Notice>{options.error?.message}</Notice>
      {!projectId ? <section className={PANEL}><Empty icon={Barcode} title="Choose a project" /></section> : options.data && (
        <>
          {options.data.can.print ? (
            <>
              <Choice key={projectId} projectId={projectId} params={params} setParams={change} chosen={chosen} setChosen={setChosen} />
              <LabelForm key={`${projectId} form`} projectId={projectId} options={options.data} path={`/projects/${projectId}/labels`} chosen={chosen.visit ? { sampling_visit_id: Number(chosen.visit) } : chosen.ids.length ? { container_ids: chosen.ids } : null} onMade={(body) => { setMessage(body.message); files.refresh() }} />
            </>
          ) : <Notice ok>You can make labels again, but no new ones here. New labels need a Project Manager or Researcher and an active project.</Notice>}
          <LabelFiles request={files} onPage={setPage} />
        </>
      )}
    </div>
  )
}

export function PreprintedLabels() {
  const [search, setSearch] = useSearchParams()
  const projectId = search.get('project_id') ?? ''
  const [count, setCount] = useState('21')
  const [page, setPage] = useState(1)
  const [message, setMessage] = useState('')
  const options = useTrackingOptions(projectId || null)
  const files = useLabelFiles(projectId || null, 'label-batches', page)
  const live = useTrackingLive(projectId, files.refresh, (m) => ['label', 'code'].includes(m.type))
  const number = Number(count)
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={StickyNote} title="Pre-printed labels" desc="Print labels now. Scan one later to link it to its container.">
        <Link to={`/dashboard/labels${projectId && `?project_id=${projectId}`}`} className={BTN_GHOST}><Barcode className="h-4 w-4" aria-hidden="true" /> Print labels</Link>
      </PageHeader>
      <section aria-label="Project" className={`${PANEL} flex flex-wrap items-center gap-3 p-4`}><div className="w-full sm:w-72"><ProjectFilter required value={projectId} onChange={(id) => { setPage(1); setSearch(id ? { project_id: id } : {}, { replace: true }) }} /></div>{projectId && <LiveState live={live} />}</section>
      <Notice ok>{message}</Notice>
      <Notice>{options.error?.message}</Notice>
      {!projectId ? <section className={PANEL}><Empty icon={StickyNote} title="Choose a project" /></section> : options.data && (
        <>
          {options.data.can.preprint ? (
            <LabelForm key={projectId} preprinted projectId={projectId} options={options.data} path={`/projects/${projectId}/label-batches`} chosen={Number.isInteger(number) && number > 0 ? { count: number } : null} onMade={(body) => { setMessage(body.message); files.refresh() }}>
              <Field label="How many labels?" hint="1 to 1,000. Each gets its own code."><input type="number" min={1} max={1000} value={count} onChange={(e) => setCount(e.target.value)} className={INPUT} /></Field>
            </LabelForm>
          ) : <Notice ok>New pre-printed labels need a Project Manager and an active project.</Notice>}
          <LabelFiles preprinted request={files} onPage={setPage} />
        </>
      )}
    </div>
  )
}
