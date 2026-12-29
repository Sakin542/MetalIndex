import { useState } from 'react'
import { Link } from 'react-router-dom'
import { ArrowRight, ChartScatter } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useLive } from '../../hooks/useLive.js'
import { fmtTime, labelOf } from '../../lib/research.js'
import { KIND_OPTIONS, SPATIAL_HOME } from '../../lib/spatial.js'
import { Badge, Empty, INPUT } from '../dashboard/ui.jsx'
import { Loadable, Section } from '../access/ui.jsx'
import { useWorkspace } from '../research/context.js'
import ResultMap, { Facts, StateBadge } from './frame.jsx'

function Shown({ analysis, connection }) {
  const { p } = useWorkspace()
  const request = useApi(`/spatial-analyses/${analysis.id}/result`, { version: analysis.result_version }, null, { live: false })
  const version = request.data
  return (
    <>
      <div className="flex flex-wrap items-center gap-x-3 gap-y-1.5 border-b border-ink/10 px-4 py-2.5 text-[13px] text-ink sm:px-5">
        <StateBadge analysis={analysis} connection={connection} />
        {analysis.is_preliminary && <Badge tone="orange">Preliminary</Badge>}
        <span>{labelOf(KIND_OPTIONS, analysis.kind)}, {analysis.project.name}</span>
        <span className="text-ink/65">Last update {fmtTime(analysis.calculated_at, p)}</span>
      </div>
      {/* The shown version stays until the next one has arrived. */}
      {version ? (
        <>
          <Facts kind={analysis.kind} version={version} p={p} />
          <ResultMap analysis={analysis} version={version} className="relative isolate h-96 overflow-hidden sm:h-110" />
        </>
      ) : <Loadable request={request} />}
    </>
  )
}

/** The newest live analysis with a result that the person may open, or the one they choose. It follows new results by itself. */
export default function DashboardSpatial() {
  const { user } = useWorkspace()
  const request = useApi('/spatial-analyses')
  const [chosen, setChosen] = useState(null)
  const rows = (request.data ?? []).filter((r) => r.result_version)
  const analysis = rows.find((r) => r.id === chosen) ?? rows.find((r) => r.mode === 'live') ?? rows[0]
  const { state: connection } = useLive((request.data ?? []).map((r) => r.project.id), user.id, 'spatial', request.reload)
  // The other boxes work without this one.
  if (request.error && !request.data) return null
  return (
    <Section
      icon={ChartScatter} title="Spatial analysis"
      action={<Link to={analysis ? `${SPATIAL_HOME}/${analysis.id}` : SPATIAL_HOME} className="inline-flex items-center gap-1 text-[12.5px] font-semibold text-[#0b7a86] hover:underline">{analysis ? 'Open analysis' : 'All analyses'} <ArrowRight className="h-3.5 w-3.5" aria-hidden="true" /></Link>}
    >
      {rows.length > 1 && (
        <div className="px-4 pt-3 sm:px-5">
          <select aria-label="Analysis shown" value={analysis.id} onChange={(e) => setChosen(Number(e.target.value))} className={`${INPUT} sm:max-w-80`}>
            {rows.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
          </select>
        </div>
      )}
      {analysis ? <Shown key={analysis.id} analysis={analysis} connection={connection} /> : !request.data ? <Loadable request={request} /> : (
        <Empty icon={ChartScatter} title={request.data.length ? 'The first result is being calculated' : 'No spatial analyses yet'}>
          {request.data.length ? 'The map appears here as soon as it is ready.' : request.meta?.can_create ? 'Make one on the Spatial analysis page. Its map appears here.' : 'Maps made for your projects appear here.'}
        </Empty>
      )}
    </Section>
  )
}
