import { useCallback, useState } from 'react'
import { Link } from 'react-router-dom'
import { Download, FileUp, MapPin, Plus, SlidersHorizontal } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { apiError } from '../../lib/api.js'
import { fmtDay } from '../../lib/research.js'
import { coverOf, PURPOSES, SITE_STATUS, SITE_TYPES } from '../../lib/sites.js'
import { BTN, BTN_GHOST, Empty, Field, INPUT, PageHeader, PANEL, SearchBox } from '../../components/dashboard/ui.jsx'
import { downloadFromApi, Loadable, Notice, Pagination } from '../../components/access/ui.jsx'
import { Options } from '../../components/organization/parts.jsx'
import { ProjectFilter, RecordTable, Status } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import BrowserSites from '../../components/site/BrowserSites.jsx'
import PointsMap, { typeOf } from '../../components/site/PointsMap.jsx'
import { SITES_HOME } from '../../components/site/frame.jsx'
import { SitePicture } from '../../components/site/SitePhotos.jsx'

const SORT = [['', 'Newest first'], ['updated_at:desc', 'Last changed'], ['site_code:asc', 'Site ID'], ['site_name:asc', 'Name A–Z'], ['site_type:asc', 'Type'], ['site_status:asc', 'Status'], ['district:asc', 'District']]
const MORE = ['purpose', 'area', 'from', 'to']

const photoOf = (site) => {
  const cover = coverOf(site)
  return <span className="flex h-11 w-16 items-center text-[12px] text-ink/70">{cover ? <SitePicture {...cover} className="h-11 w-16 rounded-md object-cover" /> : 'No photo'}</span>
}

const TABLE = {
  noActions: true, href: (r) => `${SITES_HOME}/${r.id}`,
  columns: [
    ['Name', (r) => r.site_name], ['Photo', photoOf], ['Site ID', (r) => r.site_code], ['Project', (r) => r.project.name], ['Type', typeOf], ['District', (r) => r.district], ['Coordinates', (r) => `${r.latitude.toFixed(7)}, ${r.longitude.toFixed(7)}`],
    ['Samples', (r) => r.samples_count], ['Registered', (r, p) => fmtDay(r.created_at, p)], ['Status', (r) => <Status value={r.site_status} />],
  ],
}

export default function SitesPage() {
  const { summary } = useWorkspace()
  const [params, setParams] = useListParams({ search: '', project_id: '', site_type: '', purpose: '', site_status: '', area: '', from: '', to: '', sort: '' })
  const { sort, page, ...filters } = params
  const [column, direction] = sort.split(':')
  const request = useApi('/sites', { ...filters, page, sort: column, direction })
  const [search, setSearch] = useDebouncedInput(params.search, useCallback((text) => setParams({ search: text }), [setParams]))
  const [area, setArea] = useDebouncedInput(params.area, useCallback((text) => setParams({ area: text }), [setParams]))
  const extra = MORE.filter((key) => params[key]).length
  const [more, setMore] = useState(extra > 0)
  const [failure, setFailure] = useState('')
  const filtered = Object.values(filters).some(Boolean)
  const mayCreate = request.meta?.can_create
  const here = params.project_id ? `?project_id=${params.project_id}` : ''
  const download = (format) => async () => {
    setFailure('')
    await downloadFromApi('/sites/export', { ...filters, sort: column, direction, format }, `sampling-sites.${format}`).catch((err) => setFailure(apiError(err).message))
  }
  const select = (key, label, all, options) => (
    <select aria-label={label} value={params[key]} onChange={(e) => setParams({ [key]: e.target.value })} className={`${INPUT} sm:w-44`}><option value="">{all}</option><Options list={options} /></select>
  )
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={MapPin} title="Sampling sites" desc="The places where samples are taken, described so that anyone can find them again.">
        {request.data?.length > 0 && ['csv', 'geojson'].map((format) => <button key={format} type="button" className={BTN_GHOST} onClick={download(format)}><Download className="h-4 w-4" aria-hidden="true" /> {format === 'csv' ? 'CSV' : 'GeoJSON'}</button>)}
        {mayCreate && <Link to={`${SITES_HOME}/import${here}`} className={BTN_GHOST}><FileUp className="h-4 w-4" aria-hidden="true" /> Import CSV</Link>}
        {mayCreate && <Link to={`${SITES_HOME}/new${here}`} className={BTN}><Plus className="h-4 w-4" aria-hidden="true" /> Register site</Link>}
      </PageHeader>
      <Notice>{failure}</Notice>
      {mayCreate && <BrowserSites onImported={() => { request.reload(); summary.reload() }} />}
      <section className={`${PANEL} p-4`} aria-label="Filters">
        <div className="flex flex-wrap items-center gap-2">
          <SearchBox value={search} onChange={setSearch} placeholder="Search sites" />
          <ProjectFilter value={params.project_id} onChange={(id) => setParams({ project_id: id })} />
          {select('site_type', 'Type', 'All types', SITE_TYPES)}
          {select('site_status', 'Status', 'All but archived', SITE_STATUS)}
          <select aria-label="Sort by" value={sort} onChange={(e) => setParams({ sort: e.target.value })} className={`${INPUT} sm:w-40`}><Options list={SORT} /></select>
          <button type="button" className={BTN_GHOST} aria-expanded={more} onClick={() => setMore(!more)}><SlidersHorizontal className="h-4 w-4" aria-hidden="true" /> More filters{extra > 0 && ` (${extra})`}</button>
        </div>
        {more && (
          <div className="mt-4 grid items-end gap-3 border-t border-ink/8 pt-4 sm:grid-cols-2 xl:grid-cols-4">
            <Field label="Area"><input value={area} onChange={(e) => setArea(e.target.value)} placeholder="Division, district, upazila…" className={INPUT} /></Field>
            <Field label="Purpose"><select value={params.purpose} onChange={(e) => setParams({ purpose: e.target.value })} className={INPUT}><option value="">All purposes</option><Options list={PURPOSES} /></select></Field>
            <Field label="Registered from"><input type="date" value={params.from} onChange={(e) => setParams({ from: e.target.value })} className={INPUT} /></Field>
            <Field label="Registered until"><input type="date" value={params.to} onChange={(e) => setParams({ to: e.target.value })} className={INPUT} /></Field>
          </div>
        )}
      </section>
      {(request.data?.length > 0 || request.loading) && <section aria-label="Map" className={PANEL}><PointsMap filters={filters} label="Map of the sites in this list" /></section>}
      <section className={PANEL} aria-label="Sampling sites">
        <Loadable
          request={request}
          empty={(
            <Empty icon={MapPin} title={filtered ? 'No site matches these filters' : 'No sampling sites yet'}>
              {filtered ? 'Change the search or the filters. Archived sites show only with the status Archived.' : mayCreate ? 'Register the first place where you take samples.' : 'Sites appear here when a Project Manager or Researcher of your projects registers them.'}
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
