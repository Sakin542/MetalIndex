import { Link } from 'react-router-dom'
import { Activity, CalendarRange, ClipboardList, FileText, FlaskConical, MapPin, Paperclip, Plus, ShieldCheck, Target, TestTube, Users } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { can } from '../../lib/access.js'
import { fmtDay, labelOf } from '../../lib/research.js'
import { CATEGORIES, PROJECT_ROLES } from '../../lib/projects.js'
import { Badge, BTN_GHOST, Empty, StatRow } from '../../components/dashboard/ui.jsx'
import { Loadable, Section } from '../../components/access/ui.jsx'
import Files from '../../components/research/Files.jsx'
import { Status } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { MissingList } from '../../components/project/actions.jsx'
import ActivityLines from '../../components/project/ActivityLines.jsx'
import { MilestoneState } from '../../components/project/Milestones.jsx'
import { ObjectiveProgress } from '../../components/project/Objectives.jsx'
import ProjectDetails from '../../components/project/ProjectDetails.jsx'
import { StudyAreaView } from '../../components/project/StudyArea.jsx'
import { useProject } from './ProjectLayout.jsx'

const SHOWN = 5
const All = ({ to, children }) => <Link to={to} className="text-[13px] font-semibold text-[#0b7a86] hover:underline">{children}</Link>
const Row = ({ children }) => <li className="flex items-center justify-between gap-3 px-4 py-2.5 text-[13.5px] text-ink sm:px-5">{children}</li>
const More = ({ count }) => count > SHOWN && <li className="px-4 py-2.5 text-[12.5px] text-ink/70 sm:px-5">and {count - SHOWN} more</li>

function Work({ id }) {
  const request = useApi(`/projects/${id}/progress`)
  return (
    <Loadable request={request}>
      {(g) => {
        const to = (page) => `/dashboard/${page}?project_id=${id}`
        return (
          <StatRow
            items={[
              { icon: TestTube, label: 'Samples', value: g.samples, note: `${g.samples_received} at the laboratory, ${g.sites} ${g.sites === 1 ? 'site' : 'sites'}`, to: to('samples') },
              { icon: FlaskConical, label: 'Results', value: g.results.pending + g.results.signed_off + g.results.approved, note: `${g.results.approved} approved, ${g.results.signed_off} to review`, to: to('measurements') },
              { icon: ShieldCheck, label: 'Open QA/QC checks', value: g.qaqc_open, note: 'waiting for a review', to: to('qaqc') },
              { icon: ClipboardList, label: 'Open tasks', value: g.tasks.open, note: `${g.tasks.late} late, ${g.tasks.done} done`, to: to('tasks') },
            ]}
          />
        )
      }}
    </Loadable>
  )
}

function People({ project }) {
  const request = useApi(`/projects/${project.id}/members`)
  return (
    <Section icon={Users} title="Researchers" action={<All to="researchers">All {project.members_count}</All>}>
      <Loadable request={request}>
        {(people) => (
          <ul className="divide-y divide-ink/8">
            {people.slice(0, SHOWN).map((m) => <Row key={m.id}><span className="min-w-0 wrap-anywhere">{m.name} {m.is_active === false && <Badge>No access now</Badge>}</span><span className="shrink-0 text-ink/70">{labelOf(PROJECT_ROLES, m.member_role)}</span></Row>)}
            <More count={people.length} />
          </ul>
        )}
      </Loadable>
    </Section>
  )
}

export default function ProjectOverview() {
  const { p, user } = useWorkspace()
  const { project } = useProject()
  const { objectives, next_milestones: next, milestones_count: count } = project
  return (
    <div className="space-y-5">
      {project.status === 'draft' && project.can.update && project.missing.length > 0 && (
        <section aria-label="Missing" className="space-y-2"><h2 className="font-display text-[16px] font-semibold text-ink">Before this draft can be active</h2><MissingList missing={project.missing} /></section>
      )}
      {can(user, 'projects.view_progress') && <Work id={project.id} />}
      {can(user, 'sampling_sites.view') && (
        <div className="flex flex-wrap gap-2">
          <Link to={`/dashboard/sampling-sites?project_id=${project.id}`} className={BTN_GHOST}><MapPin className="h-4 w-4" aria-hidden="true" /> Sampling sites</Link>
          {project.can.add_sites && <Link to={`/dashboard/sampling-sites/new?project_id=${project.id}`} className={BTN_GHOST}><Plus className="h-4 w-4" aria-hidden="true" /> Register site</Link>}
        </div>
      )}
      <div className="grid gap-5 xl:auto-rows-fr xl:grid-cols-2">
        <Section icon={FileText} title="About">
          <div className="px-4 pb-4 sm:px-5"><ProjectDetails project={project} dates /></div>
        </Section>
        <Section icon={MapPin} title="Study area" action={<All to="study-area">Details</All>}><StudyAreaView area={project.study_area} /></Section>
        <Section icon={Target} title="Objectives" action={<All to="objectives">All objectives</All>}>
          <ObjectiveProgress progress={project.progress} />
          <ul className="divide-y divide-ink/8 border-t border-ink/8">
            {objectives.slice(0, SHOWN).map((o) => <Row key={o.id}><span className="min-w-0 wrap-anywhere">{o.title}</span><Status value={o.status} /></Row>)}
            <More count={objectives.length} />
          </ul>
        </Section>
        <Section icon={CalendarRange} title="Next milestones" action={<All to="timeline">Timeline</All>}>
          {count.total > 0 && <p className="border-b border-ink/8 px-4 py-3 text-[13px] text-ink/75 sm:px-5">{count.done} of {count.total} done{count.overdue > 0 && `, ${count.overdue} overdue`}</p>}
          {next.length === 0 ? <Empty icon={CalendarRange} title={count.total ? 'No open milestones' : 'No milestones yet'} /> : (
            <ul className="divide-y divide-ink/8">
              {next.map((m) => <Row key={m.id}><span className="min-w-0 wrap-anywhere">{m.title}<span className="block text-[12.5px] text-ink/70">{labelOf(CATEGORIES, m.category)}, due {fmtDay(m.due_date, p)}</span></span><MilestoneState milestone={m} /></Row>)}
            </ul>
          )}
        </Section>
        <People project={project} />
        <Section icon={Activity} title="Recent activity" action={<All to="activity">All activity</All>}>
          {project.recent_activity.length ? <ActivityLines entries={project.recent_activity} /> : <Empty icon={Activity} title="Nothing has happened yet" />}
        </Section>
      </div>
      <Section icon={Paperclip} title="Files"><div className="px-4 pb-4 sm:px-5"><Files type="project" id={project.id} /></div></Section>
    </div>
  )
}
