import { fmtDay, labelOf } from '../../lib/research.js'
import { RESEARCH_TYPES, SAMPLE_ENVIRONMENTS } from '../../lib/projects.js'
import { useMetalNames } from '../metals/select.jsx'
import { Details } from '../research/fields.jsx'
import { useWorkspace } from '../research/context.js'

/** The basic details of a project, to read. */
export default function ProjectDetails({ project, dates = false }) {
  const { p } = useWorkspace()
  const metalNames = useMetalNames()
  const names = (list, keys) => keys.map((key) => list.find(([k]) => k === key)?.[1]).filter(Boolean).join(', ')
  return (
    <Details
      rows={[
        ['Code', project.project_code], ['Research type', project.research_type && labelOf(RESEARCH_TYPES, project.research_type)],
        ...(dates ? [['Start', fmtDay(project.start_date, p)], ['End', fmtDay(project.end_date, p)]] : []),
        ['Environments', names(SAMPLE_ENVIRONMENTS, project.environments)], ['Target metals', metalNames(project.target_metals)],
        ['Funding source', project.funding_source], ['Grant number', project.grant_number], ['Keywords', project.keywords.join(', '), true],
        ['Summary', project.summary, true], ['Description', project.description, true],
      ]}
    />
  )
}
