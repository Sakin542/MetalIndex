import { useEffect, useRef, useState } from 'react'
import { Link, NavLink, Outlet, useLocation, useOutletContext, useParams } from 'react-router-dom'
import { FolderKanban, FolderX, ListChecks, Lock, Map } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { can } from '../../lib/access.js'
import { BTN, BTN_GHOST, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { Loadable, Notice } from '../../components/access/ui.jsx'
import { Status } from '../../components/research/RecordPage.jsx'
import { StatusButtons } from '../../components/project/actions.jsx'
import AccessDenied from '../dash/AccessDenied.jsx'

const TABS = [['Overview', ''], ['Objectives', 'objectives'], ['Study area', 'study-area'], ['Target metals', 'target-metals'], ['Researchers', 'researchers'], ['Timeline', 'timeline'], ['Activity', 'activity'], ['Settings', 'settings']]

function ProjectNotFound() {
  return (
    <div className="p-4 sm:p-6">
      <section className={`${PANEL} mx-auto max-w-lg px-6 py-12 text-center`} role="alert">
        <FolderX className="mx-auto h-8 w-8 text-ink/45" aria-hidden="true" />
        <h1 className="mt-4 font-display text-[24px] font-bold text-ink">Project not found</h1>
        <p className="mt-2 text-[14px] text-ink/70">It does not exist, or you are not a member of it. A Project Manager can add you.</p>
        <Link to="/dashboard/projects" className={`${BTN} mt-6`}>Open my projects</Link>
      </section>
    </div>
  )
}

/**
 * Loads one project for the pages below it. children(context) gets
 * project, setProject (the project a save sent back) and reload. live: false keeps the project as it was opened.
 */
export function WithProject({ live, children }) {
  const { id } = useParams()
  return <Loaded key={id} id={id} live={live}>{children}</Loaded>
}

function Loaded({ id, live, children }) {
  const context = useOutletContext()
  const request = useApi(`/projects/${id}`, {}, null, { live })
  if (request.error?.status === 404) return <ProjectNotFound />
  if (request.error?.status === 403) return <AccessDenied />
  const change = () => {
    request.reload()
    context.summary.reload()
  }
  return <Loadable request={request}>{(project) => children({ ...context, project, setProject: (next) => { request.mutate(() => next); context.summary.reload() }, reload: change })}</Loadable>
}

export const useProject = () => useOutletContext()

function Frame({ context }) {
  const { project, setProject } = context
  const [message, setMessage] = useState('')
  const nav = useRef(null)
  const { pathname } = useLocation()
  // On a phone the row scrolls sideways: keep the open tab in sight.
  useEffect(() => {
    const tab = nav.current.querySelector('[aria-current=page]')
    if (tab) nav.current.scrollLeft = tab.offsetLeft - (nav.current.clientWidth - tab.offsetWidth) / 2
  }, [pathname])
  const closed = ['completed', 'archived'].includes(project.status)
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={FolderKanban} title={project.name} desc={<span className="flex flex-wrap items-center gap-2">{project.project_code} <Status value={project.status} /></span>}>
        {project.status === 'draft' && project.can.update && <Link to="setup" className={BTN_GHOST}><ListChecks className="h-4 w-4" aria-hidden="true" /> Finish setup</Link>}
        {can(context.user, 'gis.view') && <Link to={`/dashboard/project-map?project=${project.id}`} className={BTN_GHOST}><Map className="h-4 w-4" aria-hidden="true" /> Map</Link>}
        <StatusButtons project={project} onDone={(body) => { setProject(body.data); setMessage(body.message) }} />
      </PageHeader>
      <Notice ok>{message}</Notice>
      {closed && (
        <p role="status" className="flex items-center gap-2 rounded-xl border border-amber-300/60 bg-amber-50 px-4 py-2.5 text-[13px] text-amber-900">
          <Lock className="h-4 w-4 shrink-0" aria-hidden="true" />
          {project.status === 'completed' ? 'This project is completed: everything can be read, but nothing can be changed. A Project Manager can reopen it.' : 'This project is archived: everything can be read, but nothing can be changed. A Project Manager can restore it in the settings.'}
        </p>
      )}
      {!project.has_active_manager && (
        <Notice>This project has no active Project Manager. {project.can.name_manager ? <Link to="researchers" className="font-semibold underline">Name one</Link> : 'The Owner or an Admin of the organization can name one.'}</Notice>
      )}
      <nav ref={nav} aria-label="Project" className="relative flex gap-1 overflow-x-auto border-b border-ink/12 [scrollbar-width:none]">
        {TABS.map(([label, path]) => (
          <NavLink key={label} to={path} end={!path} className={({ isActive }) => `whitespace-nowrap border-b-2 px-3.5 py-2 text-[13.5px] font-semibold focus-visible:-outline-offset-2 ${isActive ? 'border-leaf-600 text-leaf-700' : 'border-transparent text-ink/70 hover:text-ink'}`}>{label}</NavLink>
        ))}
      </nav>
      <Outlet context={context} />
    </div>
  )
}

export default function ProjectLayout() {
  return <WithProject>{(context) => <Frame context={context} />}</WithProject>
}
