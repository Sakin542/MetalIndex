import { useMemo, useRef } from 'react'
import { Link } from 'react-router-dom'
import { Columns2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useListParams } from '../../hooks/useListParams.js'
import { useLive } from '../../hooks/useLive.js'
import { fmtNumber, labelOf } from '../../lib/research.js'
import { KIND_OPTIONS, quantiles, scaleOf, SPATIAL_HOME } from '../../lib/spatial.js'
import { BTN_GHOST, Empty, PageHeader } from '../../components/dashboard/ui.jsx'
import { Loadable, Section } from '../../components/access/ui.jsx'
import { RecordSelect } from '../../components/research/fields.jsx'
import { useWorkspace } from '../../components/research/context.js'
import ResultMap, { Facts, Notes, StateBadge } from '../../components/spatial/frame.jsx'
import { Table } from '../research/AnalysisPage.jsx'

const HAS_VALUES = ['distribution', 'interpolation', 'contours', 'zones']

/** One analysis with its newest result. */
function useSide(id, userId) {
  const analysis = useApi(id ? `/spatial-analyses/${id}` : null, {}, id)
  const { data, reload } = analysis
  const { state: connection } = useLive(data && data.state !== 'snapshot' ? [data.project.id] : [], userId, 'spatial', (event) => { if (event === null || event.id === data?.id) reload() })
  const result = useApi(data?.result_version ? `/spatial-analyses/${id}/result` : null, { version: data?.result_version }, id, { live: false })
  return { analysis: data, version: result.data, error: analysis.error ?? result.error, connection }
}

const numbers = (inputs) => {
  const v = inputs.map((s) => s.value).sort((a, b) => a - b)
  return { sites: v.length, low: v[0], high: v.at(-1), mean: v.reduce((sum, x) => sum + x, 0) / v.length, median: (v[(v.length - 1) >> 1] + v[v.length >> 1]) / 2 }
}

export default function SpatialCompare() {
  const { p, user } = useWorkspace()
  const [params, setParams] = useListParams({ a: '', b: '' })
  const sides = [useSide(params.a, user.id), useSide(params.b, user.id)]
  const maps = [useRef(null), useRef(null)]
  const moving = useRef(false)
  const versions = sides.map((s) => s.version)
  const both = versions.every(Boolean)
  const same = both && versions[0].data.unit === versions[1].data.unit && sides.every((s) => HAS_VALUES.includes(s.analysis.kind)) && (versions[0].data.unit !== null || versions[0].data.subject.symbol === versions[1].data.subject.symbol)
  // One scale for both, made from the values of both.
  const [a, b] = versions
  const breaks = useMemo(() => (same ? quantiles([...a.inputs, ...b.inputs].map((s) => s.value)) : null), [same, a, b])
  // Both maps show the same place.
  const follow = (i) => () => {
    const [from, to] = [maps[i].current?.leaflet, maps[1 - i].current?.leaflet]
    if (!from || !to || moving.current) return
    moving.current = true
    to.setView(from.getCenter(), from.getZoom(), { animate: false })
    moving.current = false
  }
  const rows = both ? versions.map((v) => { const n = numbers(v.inputs); const s = scaleOf(v.data, p); return [n.sites, s.text(n.low), s.text(n.high), s.text(n.mean), s.text(n.median)] }) : []
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Columns2} title="Compare spatial analyses" desc="Two metals, periods or methods side by side. Both maps move together."><Link to={SPATIAL_HOME} className={BTN_GHOST}>Close</Link></PageHeader>
      <div className="grid gap-4 lg:grid-cols-2">
        {[['a', 'Left map'], ['b', 'Right map']].map(([key, label], i) => <RecordSelect key={`${key}${sides[i].analysis?.id ?? ''}`} label={label} path="/spatial-analyses" name={(x) => `${x.name} (${labelOf(KIND_OPTIONS, x.kind)}, ${x.project.name})`} value={params[key]} current={sides[i].analysis} onChange={(id) => setParams({ [key]: id })} empty="Make an analysis first." />)}
      </div>
      {!params.a || !params.b ? <Section title="Maps"><Empty icon={Columns2} title="Choose two analyses">Their maps appear next to each other.</Empty></Section> : (
        <>
          {both && <p className="text-[13px] text-ink">{same ? 'Both maps have the same colour scale, made from the values of both.' : 'These analyses show different things, so each map has its own scale. Compare the places, not the colours.'}</p>}
          <div className="grid gap-5 xl:grid-cols-2">
            {sides.map(({ analysis, version, error, connection }, i) => (
              <Section key={i} title={analysis?.name ?? 'Map'} action={analysis && <span className="flex items-center gap-2 text-[12.5px]"><StateBadge analysis={analysis} connection={connection} /><Link to={`${SPATIAL_HOME}/${analysis.id}`} className="font-semibold text-[#0b7a86] hover:underline">Open</Link></span>}>
                <Loadable request={{ data: analysis && !analysis.result_version ? false : version, error, loading: false, reload: () => window.location.reload() }}>
                  {(v) => (v ? <><Facts kind={analysis.kind} version={v} p={p} /><ResultMap key={analysis.id} analysis={analysis} version={v} breaks={breaks} mapRef={maps[i]} onView={follow(i)} /><div className="px-4 pb-4 empty:hidden"><Notes version={v} /></div></> : <Empty icon={Columns2} title="There is no result yet" />)}
                </Loadable>
              </Section>
            ))}
          </div>
          {both && <Section title="Numbers"><Table heads={['Number', ...sides.map((s, i) => `${i ? 'Right' : 'Left'}: ${s.analysis.name}`)]} rows={['Sites', 'Lowest', 'Highest', 'Mean', 'Median'].map((name, k) => [name, typeof rows[0][k] === 'number' ? fmtNumber(rows[0][k], p) : rows[0][k], typeof rows[1][k] === 'number' ? fmtNumber(rows[1][k], p) : rows[1][k]])} /></Section>}
        </>
      )}
    </div>
  )
}
