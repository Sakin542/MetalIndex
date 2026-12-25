import { useEffect, useRef, useState } from 'react'
import { Info } from 'lucide-react'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import districts from '../../data/geo/districts.json'
import divisions from '../../data/geo/divisions.json'
import rivers from '../../data/geo/rivers.json'
import { placeName } from '../../lib/geo.js'

const BANGLADESH = [[20.55, 88.0], [26.65, 92.7]]
export const LIMITS = L.latLngBounds([19.0, 85.0], [28.5, 95.5])

const OSM = '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noreferrer">OpenStreetMap</a> contributors'
export const BASES = {
  street: { label: 'Street', url: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', native: 19, credit: OSM },
  satellite: {
    label: 'Satellite',
    url: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
    native: 18,
    credit: 'Imagery: Esri, Maxar, Earthstar Geographics, GIS User Community',
  },
  terrain: {
    label: 'Terrain',
    url: 'https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',
    native: 17,
    credit: `${OSM}, SRTM | <a href="https://opentopomap.org" target="_blank" rel="noreferrer">OpenTopoMap</a> (CC-BY-SA)`,
  },
}

// Borders: BBS / OCHA through geoBoundaries. Rivers come from OpenStreetMap.
const BORDER_CREDIT = 'Borders: <a href="https://www.geoboundaries.org" target="_blank" rel="noreferrer">geoBoundaries</a>, BBS, OCHA (CC BY 3.0 IGO)'

const still = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches
const dot = (color) => ({ radius: 7, color: '#ffffff', weight: 2, fillColor: color, fillOpacity: 1, interactive: false })

/**
 * The Leaflet map. React owns the state; every effect draws one part of it.
 * onPoint(point, districtName | null) is called for each click.
 * mapRef gets { centre(), showAll(), fit(bounds), locate() }.
 */
export default function MapCanvas({ base, layers, district, pin, tool, points, radiusKm, panelOpen, mapRef, onPoint, onTiles, onLocated }) {
  const el = useRef(null)
  const map = useRef(null)
  const latest = useRef({})
  // The data licences require these credits. OpenStreetMap's rules allow folding them away after
  // five seconds or once the map is used, as long as they can be opened again.
  const [credits, setCredits] = useState(true)
  useEffect(() => {
    setCredits(true)
    const timer = setTimeout(() => setCredits(false), 5000)
    return () => clearTimeout(timer)
  }, [base])
  latest.current = { tool, pin, panelOpen, onPoint, onTiles, onLocated }

  useEffect(() => {
    const m = L.map(el.current, { zoomControl: false, attributionControl: false, zoomSnap: 0.25, zoomDelta: 0.5, minZoom: 5.5, maxZoom: 19, maxBounds: LIMITS, maxBoundsViscosity: 0.8 })
    L.control.zoom({ position: 'topright' }).addTo(m)
    L.control.scale({ position: 'bottomleft', imperial: false }).addTo(m)
    L.control.attribution({ position: 'bottomright', prefix: false }).addTo(m)
    map.current = m

    // The open panel covers the left side of a wide map: keep the target beside it.
    const fit = (bounds, options) => {
      const wide = latest.current.panelOpen && m.getSize().x >= 800
      m.fitBounds(bounds, { paddingTopLeft: [wide ? 380 : 24, 24], paddingBottomRight: [56, 48], animate: !still(), ...options })
    }
    const showAll = (options) => fit(BANGLADESH, options)
    m.fitBounds(BANGLADESH, { animate: false })
    showAll({ animate: false })

    m.on('click', (e) => {
      const point = { lat: e.latlng.lat, lng: e.latlng.lng }
      latest.current.onPoint(point, districtAt(point))
    })
    m.on('locationfound', (e) => latest.current.onLocated({ point: { lat: e.latlng.lat, lng: e.latlng.lng }, inside: LIMITS.contains(e.latlng) }))
    m.on('locationerror', (e) => latest.current.onLocated({ denied: e.code === 1 }))
    mapRef.current = {
      fit,
      showAll,
      centre: () => ({ lat: m.getCenter().lat, lng: m.getCenter().lng }),
      goTo: (p, zoom) => m.setView(p, zoom, { animate: !still() }),
      locate: () => m.locate({ timeout: 10000 }),
    }

    const resize = new ResizeObserver(() => m.invalidateSize({ animate: false }))
    resize.observe(el.current)
    return () => {
      resize.disconnect()
      mapRef.current = null
      m.stopLocate()
      m.remove()
    }
  }, [mapRef])

  useEffect(() => {
    const { url, native, credit } = BASES[base]
    const tiles = L.tileLayer(url, { maxZoom: 19, maxNativeZoom: native, attribution: credit })
    tiles.on('tileerror', () => latest.current.onTiles(false))
    tiles.on('tileload', () => latest.current.onTiles(true))
    tiles.addTo(map.current)
    return () => { tiles.remove() }
  }, [base])

  const light = base === 'satellite' // borders must stay visible on dark imagery

  useEffect(() => {
    if (!layers.districts) return undefined
    const layer = L.geoJSON(districts, {
      attribution: BORDER_CREDIT,
      style: { color: light ? '#d9f2c4' : '#3b7023', weight: 1, opacity: 0.75, dashArray: '4 3', fillColor: '#4c9a3f', fillOpacity: 0.02 },
      onEachFeature: (f, shape) => {
        shape.bindTooltip(f.properties.name, { sticky: true })
        shape.on('mouseover', () => { if (!latest.current.tool) shape.setStyle({ fillOpacity: 0.14 }) })
        shape.on('mouseout', () => shape.setStyle({ fillOpacity: 0.02 }))
      },
    }).addTo(map.current)
    layer.bringToBack()
    return () => { layer.remove() }
  }, [layers.districts, light])

  useEffect(() => {
    if (!layers.divisions) return undefined
    const layer = L.geoJSON(divisions, { attribution: BORDER_CREDIT, interactive: false, style: { color: light ? '#ffffff' : '#0f3445', weight: 2, opacity: 0.8, fill: false } }).addTo(map.current)
    return () => { layer.remove() }
  }, [layers.divisions, light])

  useEffect(() => {
    if (!layers.rivers) return undefined
    const layer = L.geoJSON(rivers, {
      attribution: OSM,
      style: { color: light ? '#5cc8f5' : '#1a68c0', weight: 3, opacity: 0.85 },
      onEachFeature: (f, line) => line.bindTooltip(`${f.properties.name} River`, { sticky: true }),
    }).addTo(map.current)
    return () => { layer.remove() }
  }, [layers.rivers, light])

  useEffect(() => {
    const feature = district && districts.features.find((f) => f.properties.name === district)
    if (!feature) return undefined
    const layer = L.geoJSON(feature, { interactive: false, style: { color: '#f26b3a', weight: 3, fillColor: '#f26b3a', fillOpacity: 0.1 } }).addTo(map.current)
    // A click never zooms out: someone reading coordinates close up stays there.
    const bounds = layer.getBounds()
    if (!latest.current.pin || map.current.getZoom() < map.current.getBoundsZoom(bounds)) mapRef.current.fit(bounds)
    return () => { layer.remove() }
  }, [district, mapRef])

  useEffect(() => {
    if (!pin) return undefined
    const marker = L.circleMarker(pin, dot('#f26b3a')).addTo(map.current)
    return () => { marker.remove() }
  }, [pin])

  useEffect(() => {
    if (!tool || !points.length) return undefined
    const line = { color: '#0b7a86', weight: 3, fillColor: '#19a7d6', fillOpacity: 0.18, interactive: false }
    const group = L.layerGroup().addTo(map.current)
    if (tool === 'circle') L.circle(points[0], { ...line, radius: radiusKm * 1000 }).addTo(group)
    else if (tool === 'area' && points.length > 2) L.polygon(points, line).addTo(group)
    else L.polyline(points, line).addTo(group)
    points.forEach((p) => L.circleMarker(p, { ...dot('#0b7a86'), radius: 5 }).addTo(group))
    return () => { group.remove() }
  }, [tool, points, radiusKm])

  // The inner element's classes belong to Leaflet: React must never change them.
  return (
    <div className={`[&_.leaflet-control-attribution]:mr-10! ${credits ? '' : '[&_.leaflet-control-attribution]:hidden'} ${tool ? '[&_.leaflet-container]:cursor-crosshair [&_.leaflet-interactive]:cursor-crosshair' : ''}`}>
      <button
        type="button"
        aria-label="Map credits"
        title="Map credits"
        aria-expanded={credits}
        onClick={() => setCredits(!credits)}
        className="absolute bottom-1.5 right-2 z-1000 grid h-7 w-7 place-items-center rounded-full bg-white/90 text-ink/70 shadow-sm ring-1 ring-ink/10 transition hover:bg-white hover:text-ink"
      >
        <Info className="h-4 w-4" aria-hidden="true" />
      </button>
      <div onPointerDown={(e) => { if (!e.target.closest('.leaflet-control')) setCredits(false) }} ref={el} className="absolute inset-0 [&_path]:outline-none" role="application" aria-label="Interactive map of Bangladesh" />
    </div>
  )
}

export const COUNTS = { divisions: divisions.features.length, districts: districts.features.length, rivers: rivers.features.length }
export const districtAt = (point) => placeName(districts.features, point)

/** [division, [district, ...]] in alphabetical order, for the district picker. */
export const DISTRICTS_BY_DIVISION = Object.entries(
  districts.features.reduce((all, { properties: p }) => ({ ...all, [p.division]: [...(all[p.division] ?? []), p.name].sort() }), {}),
).sort(([a], [b]) => a.localeCompare(b))
