import { useMemo, useState } from 'react'
import { useApi } from '../../hooks/useApi.js'
import { fmtLength, POINT_LOOK, POINT_STATUS, REASONS, stratumColor } from '../../lib/sampling.js'
import { labelOf } from '../../lib/research.js'
import { Loadable } from '../access/ui.jsx'
import { MapLegend } from '../map/controls.jsx'
import { BoundaryMap } from '../project/StudyArea.jsx'
import { useWorkspace } from '../research/context.js'

/** Everything on the map of a plan. shortcut: a plan with more than 1,000 points is not asked for again on its own, the answer takes seconds. */
export const usePlanMap = (plan) => useApi(`/sampling-plans/${plan.id}/map`, {}, null, { live: plan.points <= 1000 })

/** The area, zones and line of a plan as shapes for SiteMap. data: a plan, or the answer of /map. */
export function shapesOf({ area, line, exclusions = [], strata = [], grid, overlap, uncovered }) {
  return [
    area && { kind: 'area', geometry: area }, ...strata.map((s, i) => ({ kind: 'stratum', geometry: s.geometry, name: s.name, color: stratumColor(i) })),
    uncovered && { kind: 'uncovered', geometry: uncovered, name: 'No stratum' }, overlap && { kind: 'overlap', geometry: overlap, name: 'Strata overlap' }, grid && { kind: 'grid', geometry: grid },
    ...exclusions.map((e) => ({ kind: 'exclusion', geometry: e.geometry, name: `${e.name}: ${labelOf(REASONS, e.reason).toLowerCase()}` })), line && { kind: 'line', geometry: line },
  ].filter(Boolean)
}

/** A plan on the map: shapes, grid lines, points and gaps, with a legend. The table of points says the same in words. */
export function PlanMapView({ data, label, className, children }) {
  const { p } = useWorkspace()
  const [labels, setLabels] = useState(data.points.length <= 60)
  const [hidden, setHidden] = useState(true)
  const { gaps } = data.density
  const shapes = useMemo(() => shapesOf(data), [data])
  const points = useMemo(() => data.points.filter((x) => !hidden || !['rejected', 'replaced'].includes(x.status)).map((x) => ({
    id: x.id, name: x.label, lat: x.latitude, lng: x.longitude, ...POINT_LOOK[x.status], from: x.moved_from ? { lat: x.moved_from[0], lng: x.moved_from[1] } : null,
    lines: [labelOf(POINT_STATUS, x.status), `${x.latitude.toFixed(6)}, ${x.longitude.toFixed(6)}`, x.stratum && `Stratum: ${x.stratum}`, x.moved_from && 'Moved from the suggested place', x.is_background && 'Background location', x.has_site && 'Has a sampling site'].filter(Boolean),
  })), [data.points, hidden])
  const circles = useMemo(() => gaps.filter((g) => g.large).map((g) => ({ lat: g.latitude, lng: g.longitude, metres: g.distance_m, name: `Large gap: nearest point ${fmtLength(g.distance_m, p)} away` })), [gaps, p])
  const seen = new Set(data.points.map((x) => x.status))
  const box = (text, checked, onChange) => <label className="flex items-center gap-2 text-[12.5px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={checked} onChange={(e) => onChange(e.target.checked)} /> {text}</label>
  return (
    <div className="space-y-3 p-4">
      <BoundaryMap shapes={shapes} points={points} gaps={circles} labels={labels} label={label} className={className ?? 'h-96 sm:h-[32rem]'} />
      <div className="flex flex-wrap items-center gap-x-5 gap-y-2">
        <MapLegend
          items={[
            ...POINT_STATUS.filter(([value]) => seen.has(value) && (!hidden || !['rejected', 'replaced'].includes(value))).map(([value, text]) => [text, POINT_LOOK[value].color, POINT_LOOK[value].hollow]),
            ...(data.strata.length <= 6 ? data.strata.map((s, i) => [s.name, stratumColor(i)]) : []), ...(data.exclusions.length ? [['Exclusion zone', '#b3261e']] : []), ...(circles.length ? [['Large gap', '#c2410c', true]] : []),
          ]}
        />
        <span className="ml-auto flex flex-wrap gap-4 print:hidden">
          {box('Labels', labels, setLabels)}
          {(seen.has('rejected') || seen.has('replaced')) && box('Rejected and replaced points', !hidden, (on) => setHidden(!on))}
        </span>
      </div>
      {children}
    </div>
  )
}

export default function PlanMap({ request, ...props }) {
  return <Loadable request={request}>{(data) => <PlanMapView data={data} {...props} />}</Loadable>
}
