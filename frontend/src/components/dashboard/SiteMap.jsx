import { useEffect, useRef, useState } from 'react'
import L from 'leaflet'
import { ChevronDown, SlidersHorizontal } from 'lucide-react'
import 'leaflet/dist/leaflet.css'
import { esc } from './ui.jsx'
import { loadPhoto } from '../../lib/photos.js'
import { linesOf, polygonsOf } from '../../lib/projects.js'
import { BASES } from '../../lib/mapBases.js'
import { ALL_LAYERS, CreditsButton, creditsClass, LayerPicker, MapButtons, StylePicker } from '../map/controls.jsx'
import LatestPhoto from './LatestPhoto.jsx'

const BANGLADESH = [
  [20.55, 88.0],
  [26.65, 92.7],
]
const NONE = []
const LINE = { color: '#0f3445', weight: 2, fillColor: '#4a862c', fillOpacity: 0.18 }
/** Shapes of a sampling plan, see `shapes`. Every kind differs in more than its colour. */
const SHAPES = {
  area: { color: '#0f3445', weight: 2, fillColor: '#4a862c', fillOpacity: 0.08 }, exclusion: { color: '#b3261e', weight: 2, dashArray: '6 4', fillColor: '#b3261e', fillOpacity: 0.22 },
  stratum: { weight: 1.5, fillOpacity: 0.22 }, overlap: { color: '#6a3fb0', weight: 2, fillColor: '#6a3fb0', fillOpacity: 0.55 }, uncovered: { color: '#5f6f76', weight: 2, dashArray: '2 5', fillColor: '#5f6f76', fillOpacity: 0.45 },
  line: { color: '#1a68c0', weight: 4 }, grid: { color: '#0f3445', weight: 1, opacity: 0.4 },
}
const TEXT = 'rounded! border-0! bg-white/85! px-1! py-0! text-[11px]! font-semibold! leading-4! text-ink! shadow-none! before:hidden!'
const PIN = L.divIcon({ className: '', iconSize: [30, 38], iconAnchor: [15, 37], html: '<svg width="30" height="38" viewBox="0 0 30 38" aria-hidden="true"><path d="M15 37C15 37 28 23.5 28 14.5A13 13 0 1 0 2 14.5C2 23.5 15 37 15 37Z" fill="#19a7d6" stroke="#0f3445" stroke-width="2"/><circle cx="15" cy="14.5" r="5" fill="#fff"/></svg>' })
/** Popup of a point. The size is fixed, so the popup does not move when the private picture arrives. */
const popupOf = (html, photo) => () => {
  const box = document.createElement('div')
  box.innerHTML = html
  if (photo === undefined) return box
  const picture = document.createElement(photo ? 'img' : 'span')
  picture.className = 'mt-2 grid h-24 w-40 place-items-center rounded-md bg-ink/6 object-cover text-[12px] text-ink/70'
  if (photo) {
    picture.alt = photo.alt
    loadPhoto(photo.url).then((src) => { if (src) picture.src = src })
  } else picture.textContent = 'No photo'
  box.append(picture)
  return box
}
/** South-west and north-east of a shape. */
const cornersOf = ({ coordinates }) => {
  const all = coordinates.flat(Infinity) // lng, lat, lng, lat, …
  const [lngs, lats] = [0, 1].map((axis) => all.filter((_, i) => i % 2 === axis))
  return [Math.min, Math.max].map((edge) => ({ lat: lats.reduce((a, b) => edge(a, b)), lng: lngs.reduce((a, b) => edge(a, b)) }))
}
const isPoint = (p) => Number.isFinite(p?.lat) && Number.isFinite(p?.lng) && Math.abs(p.lat) <= 90 && Math.abs(p.lng) <= 180

/**
 * Leaflet map around its points (Bangladesh while there are none).
 * points: [{ id, name, lat, lng, color, href, lines: [text…], photo: { url, alt } or null for "No photo" }]; onPick(latlng) enables click-to-pick; picked shows the chosen spot as a pin that can be dragged.
 * outline: GeoJSON polygon to show; corners: [{ lat, lng }] of one that is being drawn, or of a line with open.
 * shapes: [{ kind (see SHAPES), geometry, name, color }]; gaps: [{ lat, lng, metres, name }]. A point can be hollow, and from: { lat, lng } shows where it was before.
 * labels: the names of the points are always visible.
 */
export default function SiteMap({ points = NONE, onPick, picked, outline = null, corners = null, open = false, shapes = NONE, gaps = NONE, labels = false, className = 'h-80', label = 'Map of the sampling sites' }) {
  const el = useRef(null)
  const page = useRef(null)
  const [credits, setCredits] = useState(false)
  const [tools, setTools] = useState(false)
  const [layers, setLayers] = useState(ALL_LAYERS)
  const [draw, setDraw] = useState(null) // the borders are large, so the map does not wait for them
  const [me, setMe] = useState(null)
  const [message, setMessage] = useState('')
  const [base, setBase] = useState('street')
  const map = useRef(null)
  const layer = useRef(null)
  const fitMap = useRef(null)
  const area = useRef([])
  const pick = useRef(onPick)
  pick.current = onPick
  const spot = useRef(null)
  spot.current = isPoint(picked) ? picked : null
  const closest = useRef(12)
  closest.current = shapes.length ? 16 : 12 // a plan can be as small as one field

  useEffect(() => {
    const m = L.map(el.current, {
      zoomSnap: 0.25,
      zoomDelta: 0.5,
      minZoom: 2,
      maxZoom: 18,
      scrollWheelZoom: false,
      attributionControl: false,
      zoomControl: false,
    })
    L.control.zoom({ position: 'topright' }).addTo(m)
    L.control.scale({ position: 'bottomleft', imperial: false }).addTo(m)
    L.control.attribution({ position: 'bottomright', prefix: false }).addTo(m)
    layer.current = L.layerGroup().addTo(m)
    m.on('click', (e) => pick.current?.(e.latlng))
    m.on('locationfound', (e) => {
      setMessage('')
      setMe(e.latlng)
      m.setView(e.latlng, 15)
    })
    m.on('locationerror', (e) => setMessage(e.code === 1 ? 'Your browser does not allow this page to use your location.' : 'Your location could not be found.'))
    const fit = () => {
      m.invalidateSize()
      if (!area.current.length && spot.current) m.setView(spot.current, 15)
      else m.fitBounds(area.current.length ? area.current : BANGLADESH, { paddingTopLeft: [32, 60], paddingBottomRight: [60, 32], maxZoom: closest.current })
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
      m.stopLocate()
      m.remove()
    }
  }, [])

  useEffect(() => {
    const tiles = L.tileLayer(BASES[base].url, { maxZoom: 18, maxNativeZoom: BASES[base].native, attribution: BASES[base].credit }).addTo(map.current)
    return () => { tiles.remove() }
  }, [base])

  const light = base === 'satellite' || base === 'latest' // dark lines disappear on the photos
  useEffect(() => {
    let here = true
    // Without them the map still works, so a failed download is not worth a message.
    import('../map/borders.js').then(({ drawBorders }) => here && setDraw(() => drawBorders), () => {})
    return () => { here = false }
  }, [])
  useEffect(() => draw?.(map.current, layers, light), [draw, layers, light])

  useEffect(() => {
    if (!me) return undefined
    const dot = L.circleMarker(me, { radius: 7, color: '#ffffff', weight: 2, fillColor: '#f26b3a', fillOpacity: 1 }).bindTooltip('Your location').addTo(map.current)
    return () => { dot.remove() }
  }, [me])

  useEffect(() => {
    const g = layer.current
    const line = light ? { ...LINE, color: '#ffffff' } : LINE
    g.clearLayers()
    const turn = ([lng, lat]) => [lat, lng]
    if (outline) L.polygon(polygonsOf(outline).map((rings) => rings.map((ring) => ring.map(turn))), line).addTo(g)
    for (const { kind, geometry, name, color } of shapes) {
      const style = { ...SHAPES[kind], ...(color ? { color, fillColor: color } : {}), ...(light && ['area', 'grid'].includes(kind) ? { color: '#ffffff' } : {}) }
      const shape = ['line', 'grid'].includes(kind) ? L.polyline(linesOf(geometry).map((l) => l.map(turn)), { ...style, interactive: !!name }) : L.polygon(polygonsOf(geometry).map((rings) => rings.map((ring) => ring.map(turn))), { ...style, interactive: !!name })
      if (name) shape.bindTooltip(esc(name), { sticky: true })
      shape.addTo(g)
    }
    for (const gap of gaps) L.circle(gap, { radius: gap.metres, color: '#c2410c', weight: 2, dashArray: '4 6', fill: false }).bindTooltip(esc(gap.name), { sticky: true }).addTo(g)
    if (corners) {
      if (corners.length > 1) (open ? L.polyline : L.polygon)(corners, { ...line, dashArray: '6 5' }).addTo(g)
      corners.forEach((corner) => L.circleMarker(corner, { radius: 5, color: '#ffffff', weight: 2, fillColor: '#0f3445', fillOpacity: 1, interactive: false }).addTo(g))
    }
    const drawn = points.length > 500 ? { renderer: L.canvas({ padding: 0.3 }) } : {} // thousands of SVG circles make the map slow
    for (const p of points) {
      if (!isPoint(p)) continue
      if (p.from) L.polyline([p.from, p], { color: light ? '#ffffff' : '#0f3445', weight: 1.5, dashArray: '3 4', interactive: false }).addTo(g)
      const name = p.href ? `<a href="${esc(p.href)}">${esc(p.name)}</a>` : esc(p.name)
      const html = `<strong>${name}</strong>${(p.lines || []).map((l) => `<br/>${esc(l)}`).join('')}`
      L.circleMarker([p.lat, p.lng], { ...drawn, radius: points.length > 500 ? 4 : p.hollow ? 6 : 8, color: p.hollow ? p.color : '#ffffff', weight: points.length > 500 ? 1 : 2, fillColor: p.hollow ? '#ffffff' : p.color || '#4a862c', fillOpacity: 0.95 })
        .bindTooltip(esc(p.name), labels ? { permanent: true, direction: 'right', offset: [6, 0], className: TEXT } : {})
        .bindPopup(popupOf(html, p.photo))
        .addTo(g)
    }
    if (isPoint(picked)) {
      // Typing the coordinates does the same, so the pin is left out of the tab order.
      const pin = L.marker([picked.lat, picked.lng], { icon: PIN, draggable: !!pick.current, keyboard: false }).addTo(g)
      pin.on('dragend', () => pick.current?.(pin.getLatLng()))
    }
  }, [points, picked, outline, corners, open, shapes, gaps, labels, light])

  // Typed coordinates or a GPS position can lie outside the view.
  const [lat, lng] = isPoint(picked) ? [picked.lat, picked.lng] : [null, null]
  useEffect(() => {
    if (lat !== null && !map.current.getBounds().contains([lat, lng])) map.current.setView([lat, lng], Math.max(map.current.getZoom(), 15))
  }, [lat, lng])

  // Move the view only when there are other places, not on every new array with the same ones.
  const edge = outline ? polygonsOf(outline).flatMap(([ring]) => ring.map(([lng, lat]) => ({ lat, lng }))) : []
  const frame = shapes.flatMap(({ kind, geometry }) => (['overlap', 'uncovered', 'grid'].includes(kind) ? [] : cornersOf(geometry)))
  const places = JSON.stringify([...edge, ...frame, ...points].filter(isPoint).map((p) => [p.lat, p.lng]))
  useEffect(() => {
    area.current = JSON.parse(places)
    if (area.current.length) fitMap.current()
  }, [places])

  return (
    <div ref={page} className={`relative isolate overflow-hidden rounded-xl bg-[#e9f6f2] fullscreen:rounded-none ${creditsClass(credits)} ${onPick ? '[&_.leaflet-container]:cursor-crosshair! [&_path.leaflet-interactive]:cursor-crosshair!' : ''} ${className}`}>
      <div ref={el} className="absolute inset-0 [&_path]:outline-none" role="application" aria-label={label} />
      <MapButtons
        page={page}
        allLabel="Reset the view"
        onAll={() => fitMap.current()}
        onLocate={() => { setMessage('Finding your location…'); map.current.locate({ timeout: 10000 }) }}
      />
      {/* On a low map the tools and the photo share the height: the tools scroll. */}
      <div className="pointer-events-none absolute bottom-9 left-2.5 top-2.5 z-1000 flex w-68 sm:w-85 max-w-[calc(100%-4.5rem)] flex-col items-start justify-between gap-2 *:pointer-events-auto">
        <div className={`flex min-h-0 flex-col rounded-lg bg-white shadow-md ring-1 ring-ink/10 ${tools ? 'w-full' : ''}`}>
          <button type="button" aria-expanded={tools} onClick={() => setTools(!tools)} className="flex h-10 shrink-0 items-center gap-2 rounded-lg px-3 text-[13px] font-semibold text-ink hover:bg-mint">
            <SlidersHorizontal className="h-4 w-4" aria-hidden="true" /> Map tools <ChevronDown className={`ml-auto h-4 w-4 transition ${tools ? 'rotate-180' : ''}`} aria-hidden="true" />
          </button>
          {tools && (
            // Enter in a choice would send the form around the map.
            <div className="min-h-0 space-y-3 overflow-y-auto border-t border-ink/10 px-3 py-3" onKeyDown={(e) => { if (e.key === 'Enter') e.preventDefault() }}>
              <StylePicker base={base} onChange={setBase} />
              <LayerPicker layers={layers} onChange={setLayers} />
            </div>
          )}
        </div>
        <div className="flex max-w-full shrink-0 flex-col items-start gap-2">
          <p role="status" className={message ? 'rounded-lg bg-white px-3 py-2 text-[12.5px] text-ink shadow-md ring-1 ring-ink/10' : 'sr-only'}>{message}</p>
          {base === 'latest' && <LatestPhoto map={map.current} />}
        </div>
      </div>
      <CreditsButton open={credits} onChange={setCredits} />
    </div>
  )
}
