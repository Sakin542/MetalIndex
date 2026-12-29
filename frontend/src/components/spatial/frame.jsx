import { useEffect, useMemo, useRef, useState } from 'react'
import { FileWarning, LineChart, Loader2, Pause, Play, Square } from 'lucide-react'
import { fmtDay, fmtTime } from '../../lib/research.js'
import { GIS_BASES } from '../../lib/mapBases.js'
import { boxOfSites, daysOf, drawingOf, methodName, periodOf, scaleOf, STATES, SURFACES } from '../../lib/spatial.js'
import { useApi } from '../../hooks/useApi.js'
import { Badge, BTN_GHOST, Empty, INPUT } from '../dashboard/ui.jsx'
import { Options } from '../organization/parts.jsx'
import { useWorkspace } from '../research/context.js'
import { TimeSlider } from './charts.jsx'
import SpatialMap, { siteLines } from './SpatialMap.jsx'

/** The state in words and colour. connection: see useLive. */
export function StateBadge({ analysis, connection }) {
  const [label, tone, meaning] = STATES[connection === 'offline' && analysis.state !== 'snapshot' ? 'offline' : analysis.state] ?? [analysis.state, 'gray', '']
  return <span title={meaning}><Badge tone={tone}>{label}</Badge></span>
}

const SWATCH = 'h-3.5 w-5 shrink-0 rounded-[3px]'
/** Rows of drawingOf(). */
export function SpatialLegend({ rows }) {
  return (
    <ul aria-label="Legend" className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,15rem),1fr))] gap-x-5 gap-y-1.5 text-[12.5px] text-ink">
      {rows.map((row, i) => (row.title
        ? <li key={i} className="col-span-full font-semibold not-first:mt-1">{row.title}</li>
        : (
          <li key={i} className="flex items-center gap-2">
            <span
              aria-hidden="true"
              className={row.line ? 'h-0.5 w-5 shrink-0' : row.dot || row.hollow || row.ring ? `h-3.5 w-3.5 shrink-0 rounded-full ${row.hollow ? 'border-3 border-[#b9530f]' : row.ring ? 'border-2 border-ink' : 'border border-ink/50'}` : `${SWATCH} border border-ink/15`}
              style={row.hatch ? { background: 'repeating-linear-gradient(135deg,#0f3445 0 1.5px,transparent 1.5px 5px)' } : row.color ? { background: row.color } : undefined}
            />
            {row.label}
          </li>
        )))}
    </ul>
  )
}

/** What the map shows, in one row of facts. */
export function Facts({ kind, version, p }) {
  const { data, sites_count: sites, results_count: results } = version
  const rows = [['Shows', `${data.subject.name}${data.unit ? `, ${scaleOf(data, p).unit}` : ''}`], ['Environment', data.environment], ['Period', periodOf(data, p)], ['Sites', sites], ['Results', results], ['Method', methodName(kind, version)]]
  return (
    <dl className="grid grid-cols-2 gap-px bg-ink/10 text-[13px] text-ink sm:grid-cols-3 xl:grid-cols-6">
      {rows.map(([label, value]) => <div key={label} className="bg-white px-4 py-2.5"><dt className="text-[12px] text-ink/65">{label}</dt><dd className="font-semibold wrap-anywhere">{value}</dd></div>)}
    </dl>
  )
}

/** The line under the title: state, when, how many, and what can be done about it. */
export function StateBar({ analysis, connection, shown, paused, onPause, onRun, onCancel, busy }) {
  const { p } = useWorkspace()
  const snapshot = analysis.state === 'snapshot'
  const updating = analysis.state === 'updating'
  const newer = shown && analysis.result_version > shown ? `Version ${shown} is shown, version ${analysis.result_version} is the newest.` : null
  return (
    <section aria-label="State" className="rounded-xl border border-ink/12 bg-white">
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 text-[13px] text-ink sm:px-5">
        <StateBadge analysis={analysis} connection={connection} />
        {analysis.is_preliminary && <Badge tone="orange">Preliminary</Badge>}
        <span>{analysis.calculated_at ? `Last update ${fmtTime(analysis.calculated_at, p)}, from ${analysis.results_count} ${analysis.results_count === 1 ? 'result' : 'results'}` : 'No result yet'}</span>
        {!snapshot && !analysis.archived_at && <span className="text-ink/65">{{ live: 'Updates by itself', checking: 'Checked every 30 seconds', reconnecting: 'Checked every 30 seconds', offline: 'No connection, trying again' }[connection]}</span>}
        <span className="ml-auto flex flex-wrap gap-2">
          {!snapshot && shown && <button type="button" className={BTN_GHOST} aria-pressed={paused} onClick={onPause}>{paused ? <><Play className="h-4 w-4" aria-hidden="true" /> Show the newest</> : <><Pause className="h-4 w-4" aria-hidden="true" /> Pause updates</>}</button>}
          {analysis.can.cancel && <button type="button" className={BTN_GHOST} disabled={busy} onClick={onCancel}><Square className="h-4 w-4" aria-hidden="true" /> Stop</button>}
          {analysis.can.run && <button type="button" className={BTN_GHOST} disabled={busy} onClick={onRun}><Play className="h-4 w-4" aria-hidden="true" /> Calculate again</button>}
        </span>
      </div>
      {(updating || newer || analysis.message || (analysis.reasons && analysis.state === 'outdated')) && (
        <div className="space-y-2 border-t border-ink/10 px-4 py-2.5 text-[13px] text-ink sm:px-5">
          {updating && (
            <div className="flex items-center gap-3">
              <span className="shrink-0">{analysis.progress > 0 ? `Calculating, ${analysis.progress} %` : 'Waiting to be calculated'}</span>
              <progress max="100" value={analysis.progress || undefined} aria-label="Progress" className="h-2 w-full max-w-80 accent-leaf-600" />
            </div>
          )}
          {analysis.reasons && ['updating', 'outdated'].includes(analysis.state) && analysis.reasons !== 'Created' && <p>Changed: {analysis.reasons}</p>}
          {analysis.message && !updating && <p className={analysis.state === 'failed' ? 'text-red-700' : ''} role={analysis.state === 'failed' ? 'alert' : undefined}>{analysis.message}</p>}
          {newer && <p>{paused ? 'Paused. ' : ''}{newer}</p>}
        </div>
      )}
    </section>
  )
}

/** Warnings and notes that belong to a result, also in its exports. */
export function notesOf(version) {
  const { data, filters, result } = version
  const accepted = data.mixes.filter((m) => filters.accepted.includes(m.code)).map((m) => m.message)
  return [...new Set([...accepted, ...data.notes, ...(result.notes ?? [])])]
}
export function Notes({ version }) {
  const rows = notesOf(version)
  if (!rows.length) return null
  return (
    <div className="flex gap-2.5 rounded-xl border border-ink/12 bg-[#fdf6d8] px-4 py-3 text-[13px] text-ink">
      <FileWarning className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
      <ul className="space-y-1">{rows.map((text) => <li key={text}>{text}</li>)}</ul>
    </div>
  )
}

/** The study area, when the calculation used it as border. */
const useStudyArea = (projectId, wanted) => {
  const boundary = useApi(wanted ? `/projects/${projectId}` : null, {}, null, { live: false }).data?.study_area?.boundary
  return useMemo(() => (boundary ? { study_areas: [{ geometry: boundary }] } : null), [boundary])
}

/**
 * Map, legend and switches of one result. breaks: a scale shared with another map; chosen/onChoose: sites pointed out by a chart or table.
 * drawn.current gets what an export needs.
 */
export default function ResultMap({ analysis, version, breaks = null, chosen = null, onChoose, mapRef, drawn, onView, className }) {
  const { p } = useWorkspace()
  const { kind } = analysis
  const [surface, setSurface] = useState('values')
  const [sites, setSites] = useState(true)
  const [over, setOver] = useState(true)
  const [base, setBase] = useState('street')
  const [opacity, setOpacity] = useState(75)
  const [day, setDay] = useState(null)
  const days = useMemo(() => (kind === 'distribution' ? daysOf(version.inputs) : []), [kind, version.inputs])
  const at = days.includes(day) ? day : null
  const drawing = useMemo(() => drawingOf(kind, version, p, { surface, sites, over, breaks, day: at }), [kind, version, p, surface, sites, over, breaks, at])
  const area = useStudyArea(analysis.project.id, version.data.area === 'study_area')
  const start = useRef(boxOfSites(version.inputs)).current
  const scale = scaleOf(version.data, p)
  useEffect(() => { if (drawn) drawn.current = { drawing, base, area, day: at } })
  const surfaces = version.result.grid && kind !== 'heatmap' ? Object.entries(SURFACES).filter(([key]) => version.result.grid[key]) : []
  const box = (text, checked, onChange) => <label className="flex cursor-pointer items-center gap-2 text-[13px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={checked} onChange={(e) => onChange(e.target.checked)} /> {text}</label>
  return (
    <div>
      <SpatialMap
        mapRef={mapRef} drawing={drawing} start={start} base={base} area={area} opacity={opacity / 100} chosen={chosen} label={`Map of ${analysis.name}`} onView={onView} className={className}
        popup={(site) => siteLines(site, scale, p, fmtDay)} onSelect={onChoose && ((site) => onChoose(new Set([site.id])))}
      />
      <div className="space-y-3 border-t border-ink/10 p-4">
        <TimeSlider days={days} day={at} onChange={setDay} p={p} />
        <div className="filter-row print:hidden">
          {surfaces.length > 1 && <select aria-label="Area shows" value={surface} onChange={(e) => setSurface(e.target.value)} className={INPUT}><Options list={surfaces} /></select>}
          <select aria-label="Background" value={base} onChange={(e) => setBase(e.target.value)} className={INPUT}><Options list={Object.entries(GIS_BASES).map(([key, { label }]) => [key, label])} /></select>
          {(drawing.grid || drawing.shapes.length > 0) && <label className="flex items-center gap-2 text-[13px] text-ink">Opacity <input type="range" min="10" max="100" step="5" value={opacity} onChange={(e) => setOpacity(Number(e.target.value))} className="min-w-0 flex-1 accent-leaf-600" /></label>}
          {!['distribution', 'hotspots'].includes(kind) && box('Sites', sites, setSites)}
          {version.data.limit?.values && (sites || kind === 'hotspots') && box('Mark sites above the limit', over, setOver)}
        </div>
        <SpatialLegend rows={drawing.legend} />
      </div>
    </div>
  )
}

/** Before the first result: waiting, or why there is none. */
export function NoResult({ analysis }) {
  if (analysis.state === 'updating') return <Empty icon={Loader2} title="The first result is being calculated"><span role="status">{analysis.progress > 0 ? `${analysis.progress} %` : 'It waits for the calculation to start.'} This page shows it as soon as it is ready.</span></Empty>
  return <Empty icon={LineChart} title="There is no result yet">{analysis.message ?? 'Calculate the analysis to see the map.'}</Empty>
}
