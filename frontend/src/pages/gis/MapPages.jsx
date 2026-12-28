import { useEffect } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { FolderKanban, FolderX, Layers, Map as MapIcon, MapPinned } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { Empty, INPUT } from '../../components/dashboard/ui.jsx'
import { Loadable } from '../../components/access/ui.jsx'
import MapWorkspace from '../../components/gis/MapWorkspace.jsx'
import { Status } from '../../components/research/RecordPage.jsx'

const ACTION = 'inline-flex items-center gap-1.5 text-[13px] font-semibold text-[#0b7a86] hover:underline'

/** The map takes the rest of the window. */
function Page({ icon: Icon, title, actions, children }) {
  return (
    <div className="flex h-[calc(100dvh-4rem)] min-h-120 flex-col sm:h-[calc(100dvh-4.5rem)]">
      <div className="flex shrink-0 flex-wrap items-center gap-x-4 gap-y-2 border-b border-ink/12 px-4 py-2.5">
        <h1 className="flex items-center gap-2 font-display text-[20px] font-semibold text-ink"><Icon className="h-5 w-5 shrink-0 text-leaf-600" aria-hidden="true" /> {title}</h1>
        {actions}
      </div>
      {/* min-h-0 on what is inside: a long list scrolls in the panel instead of making the map taller. */}
      <div className="flex min-h-0 flex-1 flex-col *:min-h-0">{children}</div>
    </div>
  )
}
const ManageLayers = ({ project }) => <Link to={`/dashboard/map-layers${project ? `?project_id=${project}` : ''}`} className={ACTION}><Layers className="h-4 w-4" aria-hidden="true" /> Layer manager</Link>

export function ProjectMap() {
  const [search, setSearch] = useSearchParams()
  const id = /^\d+$/.test(search.get('project') ?? '') ? search.get('project') : null
  const list = useApi('/projects', { per_page: 100 })
  const rows = list.data ?? []
  const only = rows.length === 1 ? String(rows[0].id) : null
  // Another project is another map: nothing of the old address stays.
  useEffect(() => { if (!id && only) setSearch({ project: only }, { replace: true }) }, [id, only, setSearch])
  const project = useApi(id ? `/projects/${id}` : null, {}, id)
  const other = project.data && !rows.some((r) => r.id === project.data.id) ? [project.data] : []
  return (
    <Page
      icon={MapIcon} title="Project map"
      actions={(
        <>
          <select aria-label="Project" value={id ?? ''} onChange={(e) => setSearch(e.target.value ? { project: e.target.value } : {})} className={`${INPUT} w-auto! max-w-72`}>
            <option value="">Choose a project</option>
            {[...other, ...rows].map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
          </select>
          {project.data && <><Status value={project.data.status} /> <Link to={`/dashboard/projects/${id}`} className={ACTION}><FolderKanban className="h-4 w-4" aria-hidden="true" /> Open project</Link></>}
          <ManageLayers project={id} />
        </>
      )}
    >
      {!id && <Loadable request={list} empty={<Empty icon={FolderKanban} title="No projects yet">When you are a member of a project, its map is here.</Empty>}>{() => <Empty icon={MapIcon} title="Choose a project">Its sites, study area and plans are shown together with rivers, roads and land use.</Empty>}</Loadable>}
      {id && [403, 404].includes(project.error?.status) && <Empty icon={FolderX} title="Project not found">It does not exist, or you are not a member of it.</Empty>}
      {id && ![403, 404].includes(project.error?.status) && <Loadable request={project}>{(p) => <MapWorkspace key={p.id} project={p.id} title={p.name} />}</Loadable>}
    </Page>
  )
}

export function OrganizationMap() {
  const list = useApi('/projects', { per_page: 100 })
  return (
    <Page icon={MapPinned} title="Organization map" actions={<ManageLayers />}>
      <MapWorkspace title="All my projects" projects={(list.data ?? []).map((p) => [p.id, p.name])} />
    </Page>
  )
}
