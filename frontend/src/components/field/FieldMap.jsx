import { useId, useMemo, useRef, useState } from 'react'
import { Minus, Plus, Scan } from 'lucide-react'
import { BTN_GHOST } from '../dashboard/ui.jsx'

const SIZE = 360
const rings = (area) => (!area ? [] : area.type === 'Polygon' ? area.coordinates : area.type === 'MultiPolygon' ? area.coordinates.flat() : [])

/**
 * Sites, the study area and the own position on an empty background. There are no map pictures, so it works offline.
 * onPick({ latitude, longitude }): the person sets a pin by tapping. here: { latitude, longitude, accuracy }
 */
export default function FieldMap({ sites, area, here, picked, active, onPick, onSite }) {
  const id = useId()
  const svg = useRef(null)
  const drag = useRef(null)
  const [move, setMove] = useState({ zoom: 1, x: 0, y: 0 })
  const placed = sites.filter((s) => s.latitude !== null)
  const frame = useMemo(() => {
    const focus = placed.filter((s) => s.ref === active)
    const points = [...(focus.length ? focus : placed).map((s) => [s.longitude, s.latitude]), ...(focus.length ? [] : rings(area).flat()), ...(here ? [[here.longitude, here.latitude]] : [])]
    if (!points.length) return null
    const [xs, ys] = [points.map((p) => p[0]), points.map((p) => p[1])]
    const mid = [(Math.min(...xs) + Math.max(...xs)) / 2, (Math.min(...ys) + Math.max(...ys)) / 2]
    const wide = Math.cos((mid[1] * Math.PI) / 180) || 1e-6
    // At least about 200 m, so that one site alone is not a point without a scale.
    const span = Math.max((Math.max(...xs) - Math.min(...xs)) * wide, Math.max(...ys) - Math.min(...ys), 0.002) * 1.35
    return { mid, wide, scale: SIZE / span }
  }, [sites, area, active, !here]) // eslint-disable-line react-hooks/exhaustive-deps
  if (!frame) return <p className="text-ink">None of these sites has coordinates yet.</p>
  const scale = frame.scale * move.zoom
  const at = (lng, lat) => [SIZE / 2 + (lng - frame.mid[0]) * frame.wide * scale + move.x, SIZE / 2 - (lat - frame.mid[1]) * scale + move.y]
  const back = (x, y) => ({ longitude: Number((frame.mid[0] + (x - SIZE / 2 - move.x) / scale / frame.wide).toFixed(7)), latitude: Number((frame.mid[1] - (y - SIZE / 2 - move.y) / scale).toFixed(7)) })
  const perMetre = scale / 111320
  const bar = [1, 2, 5, 10, 20, 50, 100, 200, 500, 1000, 2000, 5000, 10000, 20000, 50000].findLast((m) => m * perMetre < 130) ?? 1
  const zoom = (by) => setMove((m) => ({ zoom: Math.min(400, Math.max(0.2, m.zoom * by)), x: m.x * by, y: m.y * by }))
  const local = (e) => { const box = svg.current.getBoundingClientRect(); return [((e.clientX - box.left) * SIZE) / box.width, ((e.clientY - box.top) * SIZE) / box.height] }
  const down = (e) => { drag.current = { start: local(e), from: move, moved: false }; svg.current.setPointerCapture?.(e.pointerId) }
  const go = (e) => {
    if (!drag.current) return
    const [x, y] = local(e)
    const [dx, dy] = [x - drag.current.start[0], y - drag.current.start[1]]
    if (Math.hypot(dx, dy) > 6) drag.current.moved = true
    if (drag.current.moved) setMove({ ...drag.current.from, x: drag.current.from.x + dx, y: drag.current.from.y + dy })
  }
  const up = (e) => {
    const { moved, start } = drag.current ?? {}
    drag.current = null
    if (moved !== false) return
    if (onPick) return onPick(back(...start))
    const near = placed.map((s) => [s, Math.hypot(at(s.longitude, s.latitude)[0] - start[0], at(s.longitude, s.latitude)[1] - start[1])]).sort((a, b) => a[1] - b[1])[0]
    if (near?.[1] < 28) onSite?.(near[0])
    e.preventDefault()
  }
  const pin = (p, content) => { const [x, y] = at(p.longitude, p.latitude); return <g transform={`translate(${x} ${y})`}>{content}</g> }
  return (
    <div className="space-y-2">
      <svg ref={svg} viewBox={`0 0 ${SIZE} ${SIZE}`} role="img" aria-labelledby={id} className={`block aspect-square max-h-[60vh] w-full touch-none rounded-xl border border-ink/20 bg-white text-ink ${onPick ? 'cursor-crosshair' : 'cursor-grab'}`} onPointerDown={down} onPointerMove={go} onPointerUp={up} onPointerCancel={() => { drag.current = null }}>
        <title id={id}>{`Map without pictures: ${placed.length} sites${area ? ', the study area' : ''}${here ? ', your position' : ''}. North is up.`}</title>
        {rings(area).map((ring, i) => <polygon key={i} points={ring.map(([lng, lat]) => at(lng, lat).join(',')).join(' ')} fill="var(--color-mint)" stroke="currentColor" strokeDasharray="6 4" strokeWidth="1.5" />)}
        {here && pin(here, <><circle r={Math.max(6, here.accuracy * perMetre)} fill="#1d6fa8" fillOpacity="0.18" stroke="#1d6fa8" /><circle r="6" fill="#1d6fa8" stroke="var(--color-white)" strokeWidth="2" /><text x="10" y="-8" fontSize="13" fill="currentColor">You</text></>)}
        {placed.map((s) => <g key={s.ref}>{pin(s, <><rect x="-7" y="-7" width="14" height="14" transform="rotate(45)" fill={s.ref === active ? 'currentColor' : 'var(--color-leaf-600)'} stroke="var(--color-white)" strokeWidth="2" /><text y="25" textAnchor="middle" fontSize="13" fontWeight="600" fill="currentColor" stroke="var(--color-white)" strokeWidth="3" paintOrder="stroke">{s.site_name.slice(0, 22)}</text></>)}</g>)}
        {picked && pin(picked, <><circle r="11" fill="none" stroke="currentColor" strokeWidth="3" /><path d="M-18 0H18M0-18V18" stroke="currentColor" strokeWidth="2" /></>)}
        <g transform={`translate(14 34)`}><path d={`M0 -5V0H${bar * perMetre}V-5`} fill="none" stroke="currentColor" strokeWidth="2" /><text x="4" y="-9" fontSize="13" fill="currentColor">{bar < 1000 ? `${bar} m` : `${bar / 1000} km`}</text></g>
        <g transform={`translate(${SIZE - 22} 26)`}><path d="M0 -14L6 6L0 2L-6 6Z" fill="currentColor" /><text y="20" textAnchor="middle" fontSize="12" fill="currentColor">N</text></g>
      </svg>
      <div className="grid grid-cols-3 gap-2">
        <button type="button" className={BTN_GHOST} style={{ minWidth: 0 }} onClick={() => zoom(1.6)}><Plus className="h-5 w-5" aria-hidden="true" /> Closer</button>
        <button type="button" className={BTN_GHOST} style={{ minWidth: 0 }} onClick={() => zoom(1 / 1.6)}><Minus className="h-5 w-5" aria-hidden="true" /> Wider</button>
        <button type="button" className={BTN_GHOST} style={{ minWidth: 0 }} onClick={() => setMove({ zoom: 1, x: 0, y: 0 })}><Scan className="h-5 w-5" aria-hidden="true" /> All</button>
      </div>
    </div>
  )
}
