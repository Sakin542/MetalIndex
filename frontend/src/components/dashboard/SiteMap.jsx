import { useEffect, useRef, useState } from 'react'
import L from 'leaflet'
import { Info } from 'lucide-react'
import 'leaflet/dist/leaflet.css'
import { esc } from './ui.jsx'
import { polygonsOf } from '../../lib/projects.js'

const BANGLADESH = [
  [20.55, 88.0],
  [26.65, 92.7],
]
const NONE = []
const LINE = { color: '#0f3445', weight: 2, fillColor: '#4a862c', fillOpacity: 0.18 }
const isPoint = (p) => Number.isFinite(p?.lat) && Number.isFinite(p?.lng) && Math.abs(p.lat) <= 90 && Math.abs(p.lng) <= 180

/**
 * Leaflet map around its points (Bangladesh while there are none).
 * points: [{ id, name, lat, lng, color, lines: [text…] }]; onPick(latlng) enables click-to-pick; picked shows the chosen spot.
 * outline: GeoJSON polygon to show; corners: [{ lat, lng }] of one that is being drawn.
 */
export default function SiteMap({ points = NONE, onPick, picked, outline = null, corners = null, className = 'h-80', label = 'Map of the sampling sites' }) {
  const el = useRef(null)
  const [credits, setCredits] = useState(false) // the licence requires them, so the button must stay
  const map = useRef(null)
  const layer = useRef(null)
  const fitMap = useRef(null)
  const area = useRef([])
  const pick = useRef(onPick)
  pick.current = onPick

  useEffect(() => {
    const m = L.map(el.current, {
      zoomSnap: 0.25,
      zoomDelta: 0.5,
      minZoom: 2,
      scrollWheelZoom: false,
      attributionControl: false,
    })
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18 }).addTo(m)
    layer.current = L.layerGroup().addTo(m)
    m.on('click', (e) => pick.current?.(e.latlng))
    const fit = () => {
      m.invalidateSize()
      m.fitBounds(area.current.length ? area.current : BANGLADESH, { padding: [32, 32], maxZoom: 12 })
    }
    fitMap.current = fit
    fit()
    const t = setTimeout(fit, 250)
    const ro = new ResizeObserver(() => m.invalidateSize())
    ro.observe(el.current)
    map.current = m
    return () => {
      clearTimeout(t)
      ro.disconnect()
      m.remove()
    }
  }, [])

  useEffect(() => {
    const g = layer.current
    g.clearLayers()
    const turn = ([lng, lat]) => [lat, lng]
    if (outline) L.polygon(polygonsOf(outline).map((rings) => rings.map((ring) => ring.map(turn))), LINE).addTo(g)
    if (corners) {
      if (corners.length > 1) L.polygon(corners, { ...LINE, dashArray: '6 5' }).addTo(g)
      corners.forEach((corner) => L.circleMarker(corner, { radius: 5, color: '#ffffff', weight: 2, fillColor: '#0f3445', fillOpacity: 1, interactive: false }).addTo(g))
    }
    for (const p of points) {
      if (!isPoint(p)) continue
      const html = `<strong>${esc(p.name)}</strong>${(p.lines || []).map((l) => `<br/>${esc(l)}`).join('')}`
      L.circleMarker([p.lat, p.lng], { radius: 8, color: '#ffffff', weight: 2, fillColor: p.color || '#4a862c', fillOpacity: 0.95 })
        .bindTooltip(esc(p.name))
        .bindPopup(html)
        .addTo(g)
    }
    if (isPoint(picked)) {
      L.circleMarker([picked.lat, picked.lng], { radius: 10, color: '#0f3445', weight: 3, fillColor: '#19a7d6', fillOpacity: 1 }).addTo(g)
    }
  }, [points, picked, outline, corners])

  // Move the view only when there are other places, not on every new array with the same ones.
  const edge = outline ? polygonsOf(outline).flatMap(([ring]) => ring.map(([lng, lat]) => ({ lat, lng }))) : []
  const places = JSON.stringify([...edge, ...points, ...(points.length || edge.length ? [] : [picked])].filter(isPoint).map((p) => [p.lat, p.lng]))
  useEffect(() => {
    area.current = JSON.parse(places)
    if (area.current.length) fitMap.current()
  }, [places])

  return (
    <div className={`relative isolate overflow-hidden rounded-xl ${onPick ? 'cursor-crosshair' : ''} ${className}`}>
      <div ref={el} className="absolute inset-0" role="application" aria-label={label} />
      {credits && (
        <p className="absolute bottom-2 right-11 z-500 rounded bg-white/90 px-2 py-0.5 text-[11.5px] text-ink">
          © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noreferrer" className="underline">OpenStreetMap</a> contributors
        </p>
      )}
      <button type="button" aria-label="Map credits" title="Map credits" aria-expanded={credits} onClick={() => setCredits(!credits)} className="absolute bottom-1.5 right-2 z-500 grid h-7 w-7 place-items-center rounded-full bg-white/90 text-ink/70 ring-1 ring-ink/10 transition hover:bg-white hover:text-ink">
        <Info className="h-4 w-4" aria-hidden="true" />
      </button>
    </div>
  )
}

export function MapLegend({ items }) {
  return (
    <ul className="flex flex-wrap gap-x-4 gap-y-1">
      {items.map(([label, color]) => (
        <li key={label} className="flex items-center gap-1.5 text-[11.5px] text-ink/70">
          <span className="h-2.5 w-2.5 rounded-full ring-2 ring-white" style={{ background: color }} />
          {label}
        </li>
      ))}
    </ul>
  )
}
