import { useCallback } from 'react'
import { Link } from 'react-router-dom'
import { GitCompare, Grid3x3, Plus } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { fmtDay, labelOf } from '../../lib/research.js'
import { METHODS, PLAN_STATUS, PLANS_HOME } from '../../lib/sampling.js'
import { BTN, BTN_GHOST, Empty, INPUT, PageHeader, PANEL, SearchBox } from '../../components/dashboard/ui.jsx'
import { Loadable, Pagination } from '../../components/access/ui.jsx'
import { Options } from '../../components/organization/parts.jsx'
import { ProjectFilter, RecordTable, Status } from '../../components/research/RecordPage.jsx'

const TABLE = {
  noActions: true, href: (r) => `${PLANS_HOME}/${r.id}`,
  columns: [
    ['Name', (r) => r.name], ['Version', (r) => r.version_number], ['Project', (r) => r.project.name], ['Method', (r) => labelOf(METHODS, r.method)], ['Points', (r) => `${r.points}${r.target_points ? ` of ${r.target_points}` : ''}`],
    ['No decision yet', (r) => r.undecided], ['Visits', (r) => r.visits], ['Created by', (r) => r.created_by], ['Changed', (r, p) => fmtDay(r.updated_at, p)], ['Status', (r) => <Status value={r.status} />],
  ],
}

export default function PlansPage() {
  const [params, setParams] = useListParams({ search: '', project_id: '', status: '', method: '' })
  const { page, ...filters } = params
  const request = useApi('/sampling-plans', { ...filters, page })
  const [search, setSearch] = useDebouncedInput(params.search, useCallback((text) => setParams({ search: text }), [setParams]))
  const filtered = Object.values(filters).some(Boolean)
  const mayCreate = request.meta?.can_create
  const select = (key, label, all, options) => <select aria-label={label} value={params[key]} onChange={(e) => setParams({ [key]: e.target.value })} className={`${INPUT} sm:w-44`}><option value="">{all}</option><Options list={options.map(([value, text]) => [value, text])} /></select>
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Grid3x3} title="Sampling plans" desc="Where, how many and when to sample, decided before anybody goes to the field.">
        {request.data?.length > 0 && <Link to={`${PLANS_HOME}/compare`} className={BTN_GHOST}><GitCompare className="h-4 w-4" aria-hidden="true" /> Compare</Link>}
        {mayCreate && <Link to={`${PLANS_HOME}/new${params.project_id ? `?project_id=${params.project_id}` : ''}`} className={BTN}><Plus className="h-4 w-4" aria-hidden="true" /> New plan</Link>}
      </PageHeader>
      <section className={`${PANEL} filter-row p-4`} aria-label="Filters">
        <SearchBox value={search} onChange={setSearch} placeholder="Search plans" />
        <ProjectFilter value={params.project_id} onChange={(id) => setParams({ project_id: id })} />
        {select('method', 'Method', 'All methods', METHODS)}
        {select('status', 'Status', 'All but archived', PLAN_STATUS)}
      </section>
      <section className={PANEL} aria-label="Sampling plans">
        <Loadable
          request={request}
          empty={(
            <Empty icon={Grid3x3} title={filtered ? 'No plan matches these filters' : 'No sampling plans yet'}>
              {filtered ? 'Change the search or the filters. Archived plans show only with the status Archived.' : mayCreate ? 'Start with a project and the area you want to study.' : 'Plans appear here when they are made for one of your projects. Viewers see them after approval.'}
            </Empty>
          )}
        >
          {(rows) => <RecordTable config={TABLE} rows={rows} />}
        </Loadable>
        <Pagination meta={request.meta} onPage={(next) => setParams({ page: next })} />
      </section>
    </div>
  )
}
