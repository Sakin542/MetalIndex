import { useEffect, useRef } from 'react'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { esc } from './ui.jsx'

export const BANGLADESH = [
  [20.55, 88.0],
  [26.65, 92.7],
]

/**
 * Leaflet map of Bangladesh.
 * points: [{ id, name, lat, lng, color, lines: [text…] }]; onPick(latlng) enables click-to-pick; picked shows the chosen spot.
 */
export default function SiteMap({ points = [], onPick, picked, className = 'h-80', label = 'Map of Bangladesh' }) {
  const el = useRef(null)
  const map = useRef(null)
  const layer = useRef(null)
  const pick = useRef(onPick)
  pick.current = onPick

  useEffect(() => {
    const m = L.map(el.current, {
      zoomSnap: 0.25,
      zoomDelta: 0.5,
      minZoom: 5.5,
      maxBounds: [
        [19.0, 85.0],
        [28.5, 95.5],
      ],
      maxBoundsViscosity: 0.8,
      scrollWheelZoom: false,
      attributionControl: false,
    })
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18 }).addTo(m)
    layer.current = L.layerGroup().addTo(m)
    m.on('click', (e) => pick.current?.(e.latlng))
    const fit = () => {
      m.invalidateSize()
      m.fitBounds(BANGLADESH, { padding: [12, 12] })
    }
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
    for (const p of points) {
      if (!Number.isFinite(p.lat) || !Number.isFinite(p.lng)) continue
      const html = `<strong>${esc(p.name)}</strong>${(p.lines || []).map((l) => `<br/>${esc(l)}`).join('')}`
      L.circleMarker([p.lat, p.lng], { radius: 8, color: '#ffffff', weight: 2, fillColor: p.color || '#4a862c', fillOpacity: 0.95 })
        .bindTooltip(esc(p.name))
        .bindPopup(html)
        .addTo(g)
    }
    if (picked && Number.isFinite(picked.lat) && Number.isFinite(picked.lng)) {
      L.circleMarker([picked.lat, picked.lng], { radius: 10, color: '#0f3445', weight: 3, fillColor: '#19a7d6', fillOpacity: 1 }).addTo(g)
    }
  }, [points, picked])

  return (
    <div className={`relative isolate overflow-hidden rounded-xl ${onPick ? 'cursor-crosshair' : ''} ${className}`}>
      <div ref={el} className="absolute inset-0" role="application" aria-label={label} />
      <p className="absolute bottom-1 right-1.5 z-500 rounded bg-white/80 px-1.5 text-[9.5px] text-ink/55">
        ©{' '}
        <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noreferrer" className="underline">
          OpenStreetMap
        </a>{' '}
        contributors
      </p>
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
