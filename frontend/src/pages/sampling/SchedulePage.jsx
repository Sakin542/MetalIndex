import { CalendarDays } from 'lucide-react'
import { useListParams } from '../../hooks/useListParams.js'
import { VISIT_STATUS } from '../../lib/sampling.js'
import { INPUT, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { Options } from '../../components/organization/parts.jsx'
import { ProjectFilter } from '../../components/research/RecordPage.jsx'
import VisitPanel from '../../components/sampling/Visits.jsx'

/** The visits of all plans the person sees. New ones are planned in their plan. */
export default function SchedulePage() {
  const [params, setParams] = useListParams({ project_id: '', status: '', mine: '' })
  const { project_id: project, status, mine } = params
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={CalendarDays} title="Schedule" desc="Visits to the field in all of your projects. Plan a new one on the page of its sampling plan." />
      <section className={`${PANEL} filter-row p-4`} aria-label="Filters">
        <ProjectFilter value={project} onChange={(id) => setParams({ project_id: id })} />
        <select aria-label="Status" value={status} onChange={(e) => setParams({ status: e.target.value })} className={`${INPUT} sm:w-44`}><option value="">All visits</option><option value="overdue">Overdue</option><Options list={VISIT_STATUS} /></select>
        <label className="flex items-center gap-2 text-[13px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={mine === '1'} onChange={(e) => setParams({ mine: e.target.checked ? '1' : '' })} /> Only my visits</label>
      </section>
      <VisitPanel path="/sampling-visits" filters={{ project_id: project, status, mine }} />
    </div>
  )
}
