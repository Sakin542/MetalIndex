import { useState } from 'react'
import { Activity, CalendarDays, FileText, MapPin, Pencil, Settings } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { fmtDay } from '../../lib/research.js'
import { BTN_GHOST, Empty } from '../../components/dashboard/ui.jsx'
import { Loadable, Notice, Pagination, Section } from '../../components/access/ui.jsx'
import { Details } from '../../components/research/fields.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { ProjectLifecycle } from '../../components/project/actions.jsx'
import ActivityLines from '../../components/project/ActivityLines.jsx'
import { DatesForm, DetailsForm } from '../../components/project/DetailsForms.jsx'
import Milestones from '../../components/project/Milestones.jsx'
import Objectives from '../../components/project/Objectives.jsx'
import People from '../../components/project/People.jsx'
import ProjectDetails from '../../components/project/ProjectDetails.jsx'
import { StudyAreaForm, StudyAreaView } from '../../components/project/StudyArea.jsx'
import { useProject } from './ProjectLayout.jsx'

/**
 * Parts of a project that are read first and edited one at a time.
 * parts: [{ key, icon, title, view, form(props) }]
 */
function EditableParts({ parts }) {
  const { project, reload } = useProject()
  const [editing, setEditing] = useState(null)
  const [message, setMessage] = useState('')
  const close = () => setEditing(null)
  const props = {
    onCancel: close, onReload: () => { close(); reload() },
    onSaved: (body) => { close(); setMessage(body.message); reload() },
  }
  return (
    <>
      <Notice ok>{message}</Notice>
      {parts.map(({ key, icon, title, view, form }) => (
        <Section key={key} icon={icon} title={title} action={project.can.update && !editing && <button type="button" className={BTN_GHOST} aria-label={`Edit ${title.toLowerCase()}`} onClick={() => { setMessage(''); setEditing(key) }}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit</button>}>
          {editing === key ? <div className="p-4 sm:px-5">{form(props)}</div> : view}
        </Section>
      ))}
    </>
  )
}

function Dates() {
  const { p } = useWorkspace()
  const { project } = useProject()
  return {
    key: 'dates', icon: CalendarDays, title: 'Project dates', form: (props) => <DatesForm project={project} {...props} />,
    view: <div className="px-4 pb-3 sm:px-5"><Details rows={[['Start', fmtDay(project.start_date, p)], ['End', fmtDay(project.end_date, p)]]} /></div>,
  }
}

export function ObjectivesPage() {
  const { project, reload } = useProject()
  return <Objectives project={project} onChange={reload} />
}

export function StudyAreaPage() {
  const { project } = useProject()
  return (
    <div className="space-y-5">
      <EditableParts parts={[{ key: 'area', icon: MapPin, title: 'Study area', view: <StudyAreaView area={project.study_area} full action={project.can.update && 'Choose Edit to describe where the study takes place.'} />, form: (props) => <StudyAreaForm project={project} {...props} /> }]} />
    </div>
  )
}

export function ResearchersPage() {
  const { project, reload } = useProject()
  return <People project={project} onChange={reload} />
}

export function TimelinePage() {
  const { project, reload } = useProject()
  return (
    <div className="space-y-5">
      <EditableParts parts={[Dates()]} />
      {/* The dates of the project can move milestones. */}
      <Milestones key={project.version} project={project} onChange={reload} />
    </div>
  )
}

export function ActivityPage() {
  const { project } = useProject()
  const [page, setPage] = useState(1)
  const request = useApi(`/projects/${project.id}/activity`, { page })
  return (
    <Section icon={Activity} title="Activity">
      <Loadable request={request} empty={<Empty icon={Activity} title="Nothing has happened yet" />}>{(entries) => <ActivityLines entries={entries} changes />}</Loadable>
      <Pagination meta={request.meta} onPage={setPage} />
    </Section>
  )
}

export function SettingsPage() {
  const { project, setProject } = useProject()
  const [message, setMessage] = useState('')
  const details = { key: 'details', icon: FileText, title: 'Basic details', view: <div className="px-4 pb-3 sm:px-5"><ProjectDetails project={project} /></div>, form: (props) => <DetailsForm project={project} {...props} /> }
  return (
    <div className="space-y-5">
      <EditableParts parts={[details, Dates()]} />
      <Notice ok>{message}</Notice>
      <Section icon={Settings} title="Archive and more"><ProjectLifecycle project={project} onDone={(body) => { setMessage(body.message); setProject(body.data) }} /></Section>
    </div>
  )
}
