import { useCallback, useState } from 'react'
import { Link } from 'react-router-dom'
import { CalendarDays, Download, FolderKanban, LayoutGrid, Plus, SlidersHorizontal, Table2, UserRound, Users } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { apiError } from '../../lib/api.js'
import { fmtDay, labelOf, PROJECT_STATUS } from '../../lib/research.js'
import { progressText, RESEARCH_TYPES, SAMPLE_ENVIRONMENTS } from '../../lib/projects.js'
import { BTN, BTN_GHOST, Empty, Field, INPUT, PageHeader, PANEL, SearchBox } from '../../components/dashboard/ui.jsx'
import { downloadFromApi, Loadable, Notice, Pagination } from '../../components/access/ui.jsx'
import { MemberField, Options } from '../../components/organization/parts.jsx'
import { LINK, RecordTable, Status } from '../../components/research/RecordPage.jsx'
import { useMetals } from '../../components/research/fields.jsx'
import { useWorkspace } from '../../components/research/context.js'
import BrowserImport from '../../components/project/BrowserImport.jsx'

const SORT = [['', 'Newest first'], ['updated_at:desc', 'Last changed'], ['name:asc', 'Title A–Z'], ['project_code:asc', 'Code'], ['status:asc', 'Status'], ['start_date:desc', 'Start date'], ['end_date:asc', 'End date']]
const VIEWS = [['', 'Cards', LayoutGrid], ['table', 'Table', Table2]]
const MORE = ['environment', 'metal_id', 'manager_id', 'from', 'to']

const managers = (project) => project.managers.map((m) => m.name).join(', ') || 'No manager'
const days = (project, p) => (project.start_date ? `${fmtDay(project.start_date, p)} – ${project.end_date ? fmtDay(project.end_date, p) : 'open'}` : 'No dates yet')

const TABLE = {
  noActions: true, href: (r) => `/dashboard/projects/${r.id}`,
  columns: [
    ['Title', (r) => r.name], ['Code', (r) => r.project_code], ['Status', (r) => <Status value={r.status} />], ['Type', (r) => r.research_type && labelOf(RESEARCH_TYPES, r.research_type)],
    ['Manager', managers], ['Start', (r, p) => fmtDay(r.start_date, p)], ['End', (r, p) => fmtDay(r.end_date, p)], ['Objectives', (r) => progressText(r.progress)],
  ],
}

function ProjectCard({ project }) {
  const { p } = useWorkspace()
  const { percent } = project.progress
  return (
    <li className={`${PANEL} relative flex min-w-0 flex-col p-4 transition-colors hover:border-leaf-500 focus-within:border-leaf-500`}>
      <div className="flex items-center justify-between gap-2 text-[12.5px] text-ink/70"><span className="min-w-0 wrap-anywhere">{project.project_code}</span><Status value={project.status} /></div>
      <h2 className="mt-2 line-clamp-2 font-display text-[17px] font-semibold leading-snug"><Link to={`/dashboard/projects/${project.id}`} className={`${LINK} text-ink! after:absolute after:inset-0`}>{project.name}</Link></h2>
      <p className="mt-1 line-clamp-2 text-[13px] text-ink/75 wrap-anywhere">{project.summary || (project.research_type ? labelOf(RESEARCH_TYPES, project.research_type) : 'No summary yet.')}</p>
      <ul className="mt-auto space-y-1 pt-3 text-[12.5px] text-ink/80">
        <li className="flex items-center gap-2"><UserRound className="h-4 w-4 shrink-0 text-ink/55" aria-hidden="true" /><span className="truncate">{managers(project)}</span></li>
        <li className="flex items-center gap-2"><CalendarDays className="h-4 w-4 shrink-0 text-ink/55" aria-hidden="true" />{days(project, p)}</li>
        <li className="flex items-center gap-2"><Users className="h-4 w-4 shrink-0 text-ink/55" aria-hidden="true" />{project.members_count} {project.members_count === 1 ? 'person' : 'people'}</li>
      </ul>
      <p className="mt-3 flex justify-between gap-2 border-t border-ink/8 pt-3 text-[12.5px] text-ink/80"><span>{progressText(project.progress)}</span>{percent !== null && <strong className="tabular-nums text-ink">{percent} %</strong>}</p>
      <span className="mt-1.5 block h-1.5 overflow-hidden rounded-full bg-ink/8" aria-hidden="true"><span className="grow-x block h-full rounded-full bg-leaf-600" style={{ width: `${percent ?? 0}%` }} /></span>
    </li>
  )
}

export default function ProjectsPage() {
  const { org, summary } = useWorkspace()
  const [params, setParams] = useListParams({ search: '', status: '', research_type: '', environment: '', metal_id: '', manager_id: '', from: '', to: '', mine: '', sort: '', view: '' })
  const { view, sort, ...rest } = params
  const [column, direction] = sort.split(':')
  const filters = { ...rest, sort: column, direction }
  const request = useApi('/projects', { ...filters, per_page: 12 })
  const metals = useMetals('id')
  const [search, setSearch] = useDebouncedInput(params.search, useCallback((text) => setParams({ search: text }), [setParams]))
  const extra = MORE.filter((key) => params[key]).length
  const [more, setMore] = useState(extra > 0)
  const [failure, setFailure] = useState('')
  const filtered = params.search || params.status || params.research_type || params.mine || extra > 0
  const mayCreate = request.meta?.can_create
  const exportCsv = async () => {
    const { page: _page, ...all } = filters
    setFailure('')
    await downloadFromApi('/projects/export', all, 'projects.csv').catch((err) => setFailure(apiError(err).message))
  }
  const select = (key, label, all, options) => (
    <select aria-label={label} value={params[key]} onChange={(e) => setParams({ [key]: e.target.value })} className={`${INPUT} sm:w-44`}><option value="">{all}</option><Options list={options} /></select>
  )
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={FolderKanban} title="Projects" desc="Plan, run and close your studies. Sites, samples, results and reports belong to a project.">
        {request.data?.length > 0 && <button type="button" className={BTN_GHOST} onClick={exportCsv}><Download className="h-4 w-4" aria-hidden="true" /> Export CSV</button>}
        {mayCreate && <Link to="/dashboard/projects/new" className={BTN}><Plus className="h-4 w-4" aria-hidden="true" /> New project</Link>}
      </PageHeader>
      <Notice>{failure}</Notice>
      {mayCreate && <BrowserImport onImported={() => { request.reload(); summary.reload() }} />}
      <section aria-label="Projects" className="space-y-4">
        <div className={`${PANEL} p-4`}>
          <div className="flex flex-wrap items-center gap-2">
            <SearchBox value={search} onChange={setSearch} placeholder="Search projects" />
            {select('status', 'Status', 'All but archived', PROJECT_STATUS)}
            {select('research_type', 'Research type', 'All types', RESEARCH_TYPES)}
            <select aria-label="Sort by" value={sort} onChange={(e) => setParams({ sort: e.target.value })} className={`${INPUT} sm:w-40`}><Options list={SORT} /></select>
            <label className="flex items-center gap-2 px-1 py-2 text-[13px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={params.mine === '1'} onChange={(e) => setParams({ mine: e.target.checked ? '1' : '' })} /> My projects</label>
            <button type="button" className={BTN_GHOST} aria-expanded={more} onClick={() => setMore(!more)}><SlidersHorizontal className="h-4 w-4" aria-hidden="true" /> More filters{extra > 0 && ` (${extra})`}</button>
            <span role="group" aria-label="View" className="flex overflow-hidden rounded-lg ring-1 ring-ink/12 xl:ml-auto">
              {VIEWS.map(([key, label, Icon]) => <button key={label} type="button" aria-pressed={view === key} onClick={() => setParams({ view: key, page: params.page })} className={`flex items-center gap-1.5 px-3 py-2 text-[13px] font-semibold focus-visible:-outline-offset-2 ${view === key ? 'bg-mint text-leaf-700' : 'bg-white text-ink/75 hover:bg-mint'}`}><Icon className="h-4 w-4" aria-hidden="true" /> {label}</button>)}
            </span>
          </div>
          {more && (
            <div className="mt-4 grid items-end gap-3 border-t border-ink/8 pt-4 sm:grid-cols-2 xl:grid-cols-5">
              <Field label="Environment"><select value={params.environment} onChange={(e) => setParams({ environment: e.target.value })} className={INPUT}><option value="">All environments</option><Options list={SAMPLE_ENVIRONMENTS} /></select></Field>
              <Field label="Target metal"><select value={params.metal_id} onChange={(e) => setParams({ metal_id: e.target.value })} className={INPUT}><option value="">All metals</option><Options list={metals} /></select></Field>
              <Field label="Running from"><input type="date" value={params.from} onChange={(e) => setParams({ from: e.target.value })} className={INPUT} /></Field>
              <Field label="Running until"><input type="date" value={params.to} onChange={(e) => setParams({ to: e.target.value })} className={INPUT} /></Field>
              <MemberField orgId={org.id} label="Project Manager" value={params.manager_id ? Number(params.manager_id) : null} onChange={(id) => setParams({ manager_id: id })} />
            </div>
          )}
        </div>
        <Loadable
          request={request}
          empty={(
            <div className={PANEL}>
              <Empty icon={FolderKanban} title={filtered ? 'No project matches these filters' : 'No projects yet'}>
                {filtered ? 'Change the search or the filters. Archived projects show only with the status Archived.' : mayCreate ? 'Start with a title. Everything else can be added later.' : 'A Project Manager adds you to a project.'}
              </Empty>
            </div>
          )}
        >
          {(rows) => (view === 'table'
            ? <div className={PANEL}><RecordTable config={TABLE} rows={rows} /></div>
            : <ul className="grid auto-rows-fr gap-4 sm:grid-cols-2 xl:grid-cols-3">{rows.map((project) => <ProjectCard key={project.id} project={project} />)}</ul>)}
        </Loadable>
        {(request.meta?.last_page ?? 1) > 1 && <div className={PANEL}><Pagination meta={request.meta} onPage={(page) => setParams({ page })} /></div>}
      </section>
    </div>
  )
}
