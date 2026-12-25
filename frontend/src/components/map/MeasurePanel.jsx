import { areaKm2, distanceKm, formatArea, formatDistance } from '../../lib/geo.js'

const TOOLS = [
  ['distance', 'Distance', 'Click on the map to add points along the line.'],
  ['area', 'Area', 'Click on the map to add at least three corners.'],
  ['circle', 'Circle', 'Click on the map to set the centre, for example a factory.'],
]
const CHOICE = 'flex-1 rounded-lg border px-2 py-2 text-[12.5px] font-medium transition'
const SMALL = 'rounded-lg border border-ink/12 bg-white px-2.5 py-1.5 text-[12px] font-medium text-ink transition hover:bg-mint disabled:opacity-45'

function result(tool, points, radiusKm) {
  if (tool === 'circle') return points.length && radiusKm > 0 ? [['Area', formatArea(Math.PI * radiusKm ** 2)]] : []
  if (tool === 'distance') return points.length > 1 ? [['Length', formatDistance(distanceKm(points))]] : []
  return points.length > 2 ? [['Area', formatArea(areaKm2(points))], ['Outline', formatDistance(distanceKm([...points, points[0]]))]] : []
}

export default function MeasurePanel({ tool, setTool, points, setPoints, addCentre, radius, setRadius }) {
  const km = Number(radius)
  return (
    <div>
      <div className="flex gap-1.5" role="group" aria-label="Measuring tool">
        {TOOLS.map(([key, label]) => (
          <button key={key} type="button" aria-pressed={tool === key} onClick={() => setTool(tool === key ? null : key)} className={`${CHOICE} ${tool === key ? 'border-leaf-600 bg-leaf-600 text-white' : 'border-ink/12 bg-white text-ink hover:bg-mint'}`}>
            {label}
          </button>
        ))}
      </div>
      <p className="mt-3 text-[12.5px] leading-snug text-ink/75">{TOOLS.find(([key]) => key === tool)?.[2] ?? 'Choose what you want to measure.'}</p>
      {tool === 'circle' && (
        <label className="mt-3 flex items-center gap-2 text-[12.5px] text-ink">
          Radius
          <input type="number" min="0.1" max="300" step="any" value={radius} onChange={(e) => setRadius(e.target.value)} className="w-24 rounded-lg border border-ink/15 bg-white px-2.5 py-1.5 outline-none focus:border-leaf-500 focus:ring-4 focus:ring-leaf-500/15" />
          km
        </label>
      )}
      {tool && (
        <>
          <dl className="mt-3 space-y-1" aria-live="polite">
            {result(tool, points, km).map(([label, value]) => (
              <div key={label} className="flex items-baseline justify-between gap-3 text-ink">
                <dt className="text-[12.5px]">{label}</dt>
                <dd className="font-display text-[19px] font-semibold">{value}</dd>
              </div>
            ))}
          </dl>
          <div className="mt-3 flex flex-wrap gap-1.5">
            <button type="button" className={SMALL} onClick={addCentre}>Add centre of map</button>
            {tool !== 'circle' && <button type="button" className={SMALL} disabled={!points.length} onClick={() => setPoints(points.slice(0, -1))}>Undo</button>}
            <button type="button" className={SMALL} disabled={!points.length} onClick={() => setPoints([])}>Clear</button>
          </div>
        </>
      )}
    </div>
  )
}
