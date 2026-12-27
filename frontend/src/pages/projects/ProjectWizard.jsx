import { Link, Navigate, useNavigate, useSearchParams } from 'react-router-dom'
import { ArrowLeft, ArrowRight, Check, FolderPlus } from 'lucide-react'
import { fmtDay } from '../../lib/research.js'
import { BTN, BTN_GHOST, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { Notice, Section } from '../../components/access/ui.jsx'
import { Details } from '../../components/research/fields.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { MissingList, StatusButtons } from '../../components/project/actions.jsx'
import { DatesForm, DetailsForm } from '../../components/project/DetailsForms.jsx'
import Milestones from '../../components/project/Milestones.jsx'
import Objectives from '../../components/project/Objectives.jsx'
import People from '../../components/project/People.jsx'
import ProjectDetails from '../../components/project/ProjectDetails.jsx'
import { StudyAreaForm } from '../../components/project/StudyArea.jsx'
import { WithProject } from './ProjectLayout.jsx'

const STEPS = [['details', 'Basic details'], ['objectives', 'Objectives'], ['area', 'Study area'], ['people', 'Researchers'], ['timeline', 'Timeline'], ['review', 'Review']]
const SAVE = [['next', 'Save and continue'], ['close', 'Save and close']]
const SAVED = { state: { saved: true } } // see LeaveGuard

/** The steps along the top. Without a project only the first one can be opened. */
function Steps({ open, project }) {
  const done = project && {
    details: true, objectives: project.objectives.length > 0, area: !!project.study_area, people: project.members_count > 1, timeline: !!project.start_date,
  }
  return (
    <nav aria-label="Steps">
      <ol className="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-6">
        {STEPS.map(([key, label], i) => {
          const here = key === open
          const style = `flex h-full items-center gap-2 rounded-lg border px-3 py-2 text-[13px] font-semibold ${here ? 'border-leaf-600 bg-mint text-leaf-700' : 'border-ink/12 bg-white text-ink/75'}`
          const content = <><span className="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-ink/8 text-[11.5px] tabular-nums">{done?.[key] && !here ? <Check className="h-3.5 w-3.5" aria-label="filled in" /> : i + 1}</span>{label}</>
          return <li key={key}>{project ? <Link to={`?step=${key}`} aria-current={here ? 'step' : undefined} className={`${style} hover:bg-mint`}>{content}</Link> : <span aria-current={here ? 'step' : undefined} className={style}>{content}</span>}</li>
        })}
      </ol>
    </nav>
  )
}

function Review({ project, onDone }) {
  const { p } = useWorkspace()
  const { objectives, study_area: area, milestones_count: count } = project
  return (
    <div className="space-y-5">
      {project.missing.length > 0 ? <><p className="text-[13.5px] text-ink">The draft is saved. Before it can be active, it still needs:</p><MissingList missing={project.missing} /></> : <Notice ok>Everything is there. You can activate the project now, or keep it as a draft.</Notice>}
      <ProjectDetails project={project} />
      <Details
        rows={[
          ['Dates', project.start_date && `${fmtDay(project.start_date, p)} – ${project.end_date ? fmtDay(project.end_date, p) : 'open'}`], ['Study area', area?.name],
          ['Researchers', String(project.members_count)], ['Milestones', String(count.total)], ['Objectives', objectives.map((o, i) => `${i + 1}. ${o.title}`).join('\n'), true],
        ]}
      />
      <div className="flex flex-wrap gap-2 border-t border-ink/8 pt-4">
        <StatusButtons project={project} onDone={onDone} />
        <Link to={`/dashboard/projects/${project.id}`} className={BTN_GHOST}>Keep as draft</Link>
      </div>
    </div>
  )
}

function Setup({ context }) {
  const { project, setProject, reload } = context
  const [query] = useSearchParams()
  const navigate = useNavigate()
  const at = Math.max(0, STEPS.findIndex(([key]) => key === query.get('step')))
  const [step, title] = STEPS[at]
  const home = `/dashboard/projects/${project.id}`
  if (!project.can.update || project.status !== 'draft') return <Navigate to={home} replace />

  const go = (button) => navigate(button === 'close' ? home : `?step=${STEPS[at + 1][0]}`, SAVED)
  const onSaved = ({ data }, button) => {
    setProject(data)
    go(button)
  }
  const form = { project, buttons: SAVE, onReload: reload, onSaved }
  // These save every change at once, so they only need a way on.
  const next = (
    <div className="flex flex-wrap gap-2">
      <Link to={`?step=${STEPS[at + 1]?.[0]}`} className={BTN}>Continue <ArrowRight className="h-4 w-4" aria-hidden="true" /></Link>
      <Link to={home} className={BTN_GHOST}>Close, keep the draft</Link>
    </div>
  )
  const content = {
    details: () => <DetailsForm {...form} />,
    area: () => <StudyAreaForm {...form} onSaved={(body, button) => { setProject({ ...project, study_area: body.data }); reload(); go(button) }} />,
    review: () => <Review project={project} onDone={({ data }) => { setProject(data); navigate(home) }} />,
  }[step]
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={FolderPlus} title={project.name} desc={`${project.project_code}, saved as a draft. You can stop at any step and come back.`}>
        {at > 0 && <Link to={`?step=${STEPS[at - 1][0]}`} className={BTN_GHOST}><ArrowLeft className="h-4 w-4" aria-hidden="true" /> Back</Link>}
      </PageHeader>
      <Steps open={step} project={project} />
      {/* A form keeps the version it was opened with; a new version opens it again. */}
      {content && <Section key={`${step}-${project.version}-${project.study_area?.version ?? 0}`} title={title}><div className="p-4 sm:px-5">{content()}</div></Section>}
      {step === 'objectives' && <><Objectives project={project} onChange={reload} />{next}</>}
      {step === 'people' && <><People project={project} onChange={reload} />{next}</>}
      {step === 'timeline' && (
        <>
          <Section key={project.version} title="Project dates"><div className="p-4 sm:px-5"><DatesForm project={project} onReload={reload} onSaved={({ data }) => setProject(data)} buttons={[['save', 'Save dates']]} /></div></Section>
          <Milestones key={`m${project.version}`} project={project} onChange={reload} />
          {next}
        </>
      )}
    </div>
  )
}

export function ProjectSetup() {
  return <WithProject live={false}>{(context) => <Setup context={context} />}</WithProject>
}

export function NewProject() {
  const { summary } = useWorkspace()
  const navigate = useNavigate()
  const onSaved = ({ data }, button) => {
    summary.reload()
    navigate(`/dashboard/projects/${data.id}${button === 'close' ? '' : '/setup?step=objectives'}`, { ...SAVED, replace: true })
  }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={FolderPlus} title="New project" desc="A title is enough to save a draft. You become its first Project Manager." />
      <Steps open="details" />
      <section className={`${PANEL} p-4 sm:px-5`} aria-label="Basic details"><DetailsForm buttons={SAVE} onSaved={onSaved} onCancel={() => navigate('/dashboard/projects')} /></section>
    </div>
  )
}
