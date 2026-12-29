import { useCallback, useMemo } from 'react'
import { Link } from 'react-router-dom'
import { ChartScatter, Columns2, Plus } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { useLive } from '../../hooks/useLive.js'
import { fmtTime, SAMPLE_TYPES, labelOf } from '../../lib/research.js'
import { KIND_OPTIONS, SPATIAL_HOME } from '../../lib/spatial.js'
import { Badge, BTN, BTN_GHOST, Empty, INPUT, PageHeader, PANEL, SearchBox } from '../../components/dashboard/ui.jsx'
import { Loadable, Pagination } from '../../components/access/ui.jsx'
import { Options } from '../../components/organization/parts.jsx'
import { ProjectFilter, RecordTable } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { StateBadge } from '../../components/spatial/frame.jsx'

const table = (connection) => ({
  noActions: true, href: (r) => `${SPATIAL_HOME}/${r.id}`,
  columns: [
    ['Name', (r) => r.name], ['Method', (r) => labelOf(KIND_OPTIONS, r.kind)], ['Project', (r) => r.project.name], ['Metal or index', (r) => r.subject], ['Environment', (r) => labelOf(SAMPLE_TYPES, r.environment)],
    ['Sites', (r) => r.sites_count], ['Last update', (r, p) => (r.calculated_at ? fmtTime(r.calculated_at, p) : null)], ['Created by', (r) => r.created_by],
    ['State', (r) => <span className="flex flex-wrap gap-1"><StateBadge analysis={r} connection={connection} />{r.is_preliminary && <Badge tone="orange">Preliminary</Badge>}</span>],
  ],
})

export default function SpatialPage() {
  const { user } = useWorkspace()
  const [params, setParams] = useListParams({ search: '', project_id: '', kind: '', mode: '', archived: '' })
  const { page, ...filters } = params
  const request = useApi('/spatial-analyses', { ...filters, page })
  const [search, setSearch] = useDebouncedInput(params.search, useCallback((text) => setParams({ search: text }), [setParams]))
  const { state: connection } = useLive((request.data ?? []).map((r) => r.project.id), user.id, 'spatial', request.reload)
  const config = useMemo(() => table(connection), [connection])
  const filtered = Object.values(filters).some(Boolean)
  const mayCreate = request.meta?.can_create
  const select = (key, label, all, list) => <select aria-label={label} value={params[key]} onChange={(e) => setParams({ [key]: e.target.value })} className={INPUT}><option value="">{all}</option><Options list={list} /></select>
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={ChartScatter} title="Spatial analysis" desc="Where metals are high, how they spread, and how certain the picture is. Live maps follow the approved results.">
        {request.data?.length > 1 && <Link to={`${SPATIAL_HOME}/compare`} className={BTN_GHOST}><Columns2 className="h-4 w-4" aria-hidden="true" /> Compare</Link>}
        {mayCreate && <Link to={`${SPATIAL_HOME}/new${params.project_id ? `?project_id=${params.project_id}` : ''}`} className={BTN}><Plus className="h-4 w-4" aria-hidden="true" /> New analysis</Link>}
      </PageHeader>
      <section className={`${PANEL} filter-row p-4`} aria-label="Filters">
        <SearchBox value={search} onChange={setSearch} placeholder="Search analyses" />
        <ProjectFilter value={params.project_id} onChange={(id) => setParams({ project_id: id })} />
        {select('kind', 'Method', 'All methods', KIND_OPTIONS)}
        {select('mode', 'Live or snapshot', 'Live and snapshots', [['live', 'Live'], ['snapshot', 'Snapshots']])}
        {select('archived', 'Archived', 'Not archived', [['1', 'Archived']])}
      </section>
      <section className={PANEL} aria-label="Spatial analyses">
        <Loadable
          request={{ ...request, loading: false, error: request.data && request.error?.status === 0 ? null : request.error }}
          empty={(
            <Empty icon={ChartScatter} title={filtered ? 'No analysis matches these filters' : 'No spatial analyses yet'}>
              {filtered ? 'Change the search or the filters.' : mayCreate ? 'Start with a project that has approved results.' : 'Analyses appear here when somebody makes one for your projects. Viewers see those that were shared.'}
            </Empty>
          )}
        >
          {(rows) => <RecordTable config={config} rows={rows} />}
        </Loadable>
        <Pagination meta={request.meta} onPage={(next) => setParams({ page: next })} />
      </section>
    </div>
  )
}
