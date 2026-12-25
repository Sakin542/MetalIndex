import { GitCompare } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useListParams } from '../../hooks/useListParams.js'
import { GROUPS, MEDIA } from '../../lib/research.js'
import { Empty, INPUT, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { Loadable } from '../../components/access/ui.jsx'
import { Options } from '../../components/organization/parts.jsx'
import { ProjectFilter } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { GroupStatistics } from './AnalysisPage.jsx'

export default function ComparePage() {
  const { p } = useWorkspace()
  const [params, setParams] = useListParams({ medium: 'water', group_by: 'site', project_id: '' })
  const { page: _page, ...query } = params
  const request = useApi('/compare', query)
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={GitCompare} title="Compare data" desc="Approved results side by side: sites, projects, sample types or periods." />
      <section className={PANEL} aria-label="Comparison">
        <div className="flex flex-wrap items-center gap-2 border-b border-ink/8 p-4">
          <select aria-label="Compare by" value={params.group_by} onChange={(e) => setParams({ group_by: e.target.value })} className={`${INPUT} sm:w-44`}><Options list={GROUPS.slice(1)} /></select>
          <select aria-label="Medium" value={params.medium} onChange={(e) => setParams({ medium: e.target.value })} className={`${INPUT} sm:w-44`}><Options list={MEDIA} /></select>
          <ProjectFilter value={params.project_id} onChange={(id) => setParams({ project_id: id })} />
        </div>
        <Loadable request={request}>
          {({ groups, unit }) => (groups.length === 0
            ? <Empty icon={GitCompare} title="No approved results">There is nothing to compare for this choice yet.</Empty>
            : <GroupStatistics groups={groups} unit={unit} p={p} label="Comparison" />)}
        </Loadable>
      </section>
    </div>
  )
}
