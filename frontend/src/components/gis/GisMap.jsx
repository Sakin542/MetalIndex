import { useCallback, useEffect, useRef, useState } from 'react'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { boxOf, classOf, cornersOf, markSvg, nameOfStatus, nameOfType, OVERLAY_STYLE, wideBoxOf, writePlace } from '../../lib/gis.js'
import { contains, formatCoords } from '../../lib/geo.js'
import { GIS_BASES } from '../../lib/mapBases.js'
import { addCredits } from '../../lib/mapCredits.js'
import { coverOf } from '../../lib/sites.js'
import { esc } from '../dashboard/ui.jsx'
import { popupOf } from '../map/popup.js'
import { RasterLayer, VectorLayer } from './MapLayers.jsx'

export const BANGLADESH = [88.0, 20.55, 92.7, 26.65]
const NONE = []
const still = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches
const MAX_ZOOM = 19
const shapeOf = (geometry) => ({ type: 'Feature', properties: {}, geometry })
const iconOf = (site) => L.divIcon({ className: 'gis-mark', iconSize: [28, 28], iconAnchor: [14, 14], html: markSvg(site.site_type, site.site_status) })
const titleOf = (site) => `${site.site_name}, ${nameOfType(site.site_type)}, ${nameOfStatus(site.site_status)}`

/**
 * The Leaflet map of the project and organization maps. React owns the state, every effect draws one part.
 * layers: [{ layer, opacity }], the top one first. marks: { sites, clusters } of the API. overlays: { study_areas, strata, exclusions, points }.
 * outline: GeoJSON; line: { points, closed } while somebody measures or draws; circle: { lat, lng, metres }.
 * start: { lat, lng, zoom } or [west, south, east, north].
 * onView({ box, wide, zoom, at }) after every move; onPoint(latlng) for a click while tool is set.
 * mapRef gets { leaflet, go(point, zoom), fit([w, s, e, n]), centre(), locate(), open(site) }.
 */
export default function GisMap({
  mapRef, start = null, base = 'street', layers = NONE, marks = null, overlays = null, outline = null, line = null, circle = null, selected = null, tool = false,
  scroll = true, label = 'Map', className = 'absolute inset-0', siteLink, onOpen, onSelect, onView, onPoint, onLayerState, onTiles, onLocated,
}) {
  const el = useRef(null)
  const readout = useRef(null)
  const [map, setMap] = useState(null)
  const [view, setView] = useState(null)
  const drawn = useRef(new Map()).current // shapes of the layers on the map
  const latest = useRef({})
  latest.current = { tool, layers, overlays, siteLink, onOpen, onSelect, onView, onPoint, onTiles, onLocated }
  const first = useRef({ start, scroll })

  /** Not bound to the mark: marks are drawn again after every move, and the popup stays. */
  const openSite = useCallback((m, site) => {
    const { siteLink: link } = latest.current
    const name = esc(site.site_name)
    const address = link?.(site)
    const lines = [site.site_code, `${nameOfType(site.site_type)}, ${nameOfStatus(site.site_status).toLowerCase()}`, site.project?.name, site.samples_count != null && `${site.samples_count} ${site.samples_count === 1 ? 'sample' : 'samples'}`, formatCoords({ lat: site.latitude, lng: site.longitude })].filter(Boolean)
    const box = popupOf(`<strong>${address ? `<a href="${esc(address)}">${name}</a>` : name}</strong>${lines.map((l) => `<br/>${esc(l)}`).join('')}`, coverOf(site))()
    box.querySelector('a')?.addEventListener('click', (e) => {
      if (e.ctrlKey || e.metaKey || e.shiftKey || !latest.current.onOpen) return
      e.preventDefault()
      latest.current.onOpen(address)
    })
    L.popup({ offset: [0, -8], autoPanPadding: [30, 50] }).setLatLng([site.latitude, site.longitude]).setContent(box).openOn(m)
  }, [])

  useEffect(() => {
    const { start: from, scroll: wheel } = first.current
    const m = L.map(el.current, { zoomControl: false, attributionControl: false, preferCanvas: true, minZoom: 3, maxZoom: MAX_ZOOM, scrollWheelZoom: wheel, worldCopyJump: true })
    L.control.zoom({ position: 'topright' }).addTo(m)
    L.control.scale({ position: 'bottomleft', imperial: false }).addTo(m)
    m.attributionControl = addCredits(m)
    m.getPane('overlayPane').style.pointerEvents = 'none' // clicks are looked up below, through all layers at once
    if (from && !Array.isArray(from)) m.setView(from, from.zoom, { animate: false })
    else m.fitBounds(cornersOf(from ?? BANGLADESH), { animate: false, padding: from ? [30, 30] : [0, 0], maxZoom: 15 })

    const report = () => {
      const b = m.getBounds()
      const edges = { west: b.getWest(), south: b.getSouth(), east: b.getEast(), north: b.getNorth() }
      const zoom = Math.round(m.getZoom())
      const next = { box: boxOf(edges), wide: wideBoxOf(edges, zoom), zoom, at: writePlace(m.getCenter().wrap(), zoom) }
      setView(next)
      latest.current.onView?.(next)
    }
    m.on('moveend', report)
    m.on('mousemove', (e) => { if (readout.current) readout.current.textContent = formatCoords(e.latlng.wrap()) })
    m.on('mouseout', () => { if (readout.current) readout.current.textContent = '' })
    m.on('locationfound', (e) => latest.current.onLocated?.({ point: { lat: e.latlng.lat, lng: e.latlng.lng } }))
    m.on('locationerror', (e) => latest.current.onLocated?.({ denied: e.code === 1 }))
    m.on('click', (e) => {
      if (latest.current.tool) return latest.current.onPoint?.({ lat: e.latlng.lat, lng: e.latlng.lng })
      const html = shapesAt(m, e.latlng, latest.current, drawn)
      if (html) L.popup({ maxHeight: 220 }).setLatLng(e.latlng).setContent(html).openOn(m)
      return undefined
    })
    const handle = {
      leaflet: m, centre: () => ({ lat: m.getCenter().lat, lng: m.getCenter().lng }), locate: () => m.locate({ timeout: 10000 }),
      go: (point, zoom) => m.setView(point, zoom ?? m.getZoom(), { animate: !still() }),
      fit: (bounds, options) => m.fitBounds(cornersOf(bounds), { padding: [30, 30], maxZoom: 16, animate: !still(), ...options }),
      open: (site) => openSite(m, site),
    }
    if (mapRef) mapRef.current = handle
    const resize = new ResizeObserver(() => m.invalidateSize({ animate: false }))
    resize.observe(el.current)
    setMap(m)
    report()
    return () => {
      resize.disconnect()
      if (mapRef) mapRef.current = null
      m.stopLocate()
      m.remove()
      setMap(null)
    }
  }, [mapRef, drawn, openSite])

  useEffect(() => {
    const { url, credit, native, picture } = GIS_BASES[base] ?? GIS_BASES.street
    latest.current.onTiles?.(true)
    if (!map || !url) return undefined
    const tiles = L.tileLayer(url, { maxZoom: MAX_ZOOM, maxNativeZoom: native, attribution: credit, ...(picture ? { crossOrigin: 'anonymous' } : {}) })
    tiles.on('tileerror', () => latest.current.onTiles?.(false))
    tiles.on('tileload', () => latest.current.onTiles?.(true))
    tiles.addTo(map)
    return () => { tiles.remove() }
  }, [map, base])

  useEffect(() => {
    if (!map || !overlays) return undefined
    const group = L.layerGroup().addTo(map)
    for (const kind of ['study_areas', 'strata', 'exclusions']) for (const { geometry } of overlays[kind] ?? []) if (geometry) L.geoJSON(shapeOf(geometry), { style: OVERLAY_STYLE[kind], interactive: false }).addTo(group)
    // Suggested points are crosses, never the mark of a site.
    for (const { latitude: lat, longitude: lng } of overlays.points ?? []) L.marker([lat, lng], { icon: CROSS, interactive: false, keyboard: false, alt: '' }).addTo(group)
    return () => { group.remove() }
  }, [map, overlays])

  useEffect(() => {
    if (!map || !outline) return undefined
    const shape = L.geoJSON(shapeOf(outline), { interactive: false, style: { color: '#f26b3a', weight: 3, fillColor: '#f26b3a', fillOpacity: 0.06 } }).addTo(map)
    return () => { shape.remove() }
  }, [map, outline])

  useEffect(() => {
    if (!map || !(line?.points.length || circle)) return undefined
    const group = L.layerGroup().addTo(map)
    const style = { color: '#0b7a86', weight: 3, fillColor: '#19a7d6', fillOpacity: 0.12, interactive: false }
    if (circle) L.circle(circle, { ...style, weight: 2, radius: circle.metres }).addTo(group)
    if (line?.points.length > 1) (line.closed && line.points.length > 2 ? L.polygon : L.polyline)(line.points, style).addTo(group)
    line?.points.forEach((p) => L.circleMarker(p, { radius: 5, color: '#ffffff', weight: 2, fillColor: '#0b7a86', fillOpacity: 1, interactive: false }).addTo(group))
    return () => { group.remove() }
  }, [map, line, circle])

  useEffect(() => {
    if (!map || !marks) return undefined
    const focused = document.activeElement?.dataset?.mark
    const group = L.layerGroup().addTo(map)
    const spread = L.layerGroup().addTo(map)
    const add = (key, at, icon, title, onClick, to = group) => {
      const mark = L.marker(at, { icon, title, alt: title, riseOnHover: true }).addTo(to)
      const node = mark.getElement()
      node.dataset.mark = key
      node.setAttribute('aria-label', title)
      mark.on('click', () => { if (!latest.current.tool) onClick() })
      // With the keyboard Leaflet sends keypress; the browser would scroll the page for Space.
      mark.on('keypress', ({ originalEvent: e }) => { if (e.key === ' ') { e.preventDefault(); onClick() } })
      if (key === focused) node.focus({ preventScroll: true })
      return mark
    }
    const show = (site) => {
      latest.current.onSelect?.(site)
      openSite(map, site)
    }
    const addSite = (site, at = [site.latitude, site.longitude], to = group) => add(`s${site.id}`, at, iconOf(site), titleOf(site), () => show(site), to)
    marks.sites.forEach((site) => addSite(site))
    for (const { count, latitude, longitude, bounds, sites } of marks.clusters) {
      const size = count < 10 ? 34 : count < 100 ? 40 : count < 1000 ? 46 : 54
      const icon = L.divIcon({ className: 'gis-cluster', iconSize: [size, size], html: `<span>${count >= 10000 ? `${Math.round(count / 1000)}k` : count}</span>` })
      add(`c${latitude},${longitude}`, [latitude, longitude], icon, `${count} sites. ${sites ? 'Spread them out' : 'Zoom in'}`, () => {
        if (!sites) return map.setView([latitude, longitude], Math.min(MAX_ZOOM, Math.max(map.getZoom() + 1, map.getBoundsZoom(cornersOf(bounds), false, L.point(60, 60)))), { animate: !still() })
        // At one place: around it, in rings.
        spread.clearLayers()
        const centre = map.latLngToLayerPoint([latitude, longitude])
        sites.forEach((site, i) => {
          const ring = Math.floor(i / 12)
          const angle = ((i % 12) / Math.min(12, sites.length - ring * 12)) * 2 * Math.PI
          const at = map.layerPointToLatLng(centre.add([Math.cos(angle) * (48 + ring * 32), Math.sin(angle) * (48 + ring * 32)]))
          L.polyline([[latitude, longitude], at], { color: '#0f3445', weight: 1.5, interactive: false }).addTo(spread)
          addSite(site, at, spread)
        })
        return undefined
      })
    }
    const close = () => spread.clearLayers()
    map.on('zoomstart', close)
    return () => {
      map.off('zoomstart', close)
      group.remove()
      spread.remove()
    }
  }, [map, marks, openSite])

  const [lat, lng] = selected ? [selected.latitude, selected.longitude] : [null, null]
  useEffect(() => {
    if (!map || lat === null) return undefined
    const ring = L.circleMarker([lat, lng], { radius: 21, color: '#f26b3a', weight: 4, fill: false, interactive: false }).addTo(map)
    return () => { ring.remove() }
  }, [map, lat, lng])

  // The classes of the inner element belong to Leaflet: React must never change them.
  return (
    <div className={`${className} ${tool ? '[&_.leaflet-container]:cursor-crosshair! [&_.leaflet-interactive]:cursor-crosshair!' : ''}`}>
      <div ref={el} className="absolute inset-0" role="application" aria-label={label} />
      <p ref={readout} aria-hidden="true" className="pointer-events-none absolute bottom-8 left-2.5 z-500 rounded bg-white/85 px-1.5 text-[11.5px] tabular-nums text-ink empty:hidden max-lg:hidden" />
      {map && view && layers.map(({ layer, opacity }, order) => {
        const Layer = layer.kind === 'raster' ? RasterLayer : VectorLayer
        return <Layer key={layer.id} map={map} layer={layer} opacity={opacity} order={order} view={view} drawn={drawn} onState={onLayerState ?? noState} />
      })}
    </div>
  )
}
const noState = () => {}
const CROSS = L.divIcon({ className: '', iconSize: [16, 16], html: '<svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 3L13 13M13 3L3 13" stroke="#ffffff" stroke-width="5" stroke-linecap="round"/><path d="M3 3L13 13M13 3L3 13" stroke="#6a3fb0" stroke-width="2.5" stroke-linecap="round"/></svg>' })

const EXTRA = 6
/** What lies under a click, from the top layer to the lowest, as escaped HTML. "" for nothing. */
function shapesAt(map, at, { layers, overlays }, drawn) {
  const point = map.latLngToLayerPoint(at)
  const rows = []
  const areas = [...(overlays?.study_areas ?? []).map((a) => ['Study area', a]), ...(overlays?.strata ?? []).map((a) => ['Stratum', a]), ...(overlays?.exclusions ?? []).map((a) => ['Exclusion zone', a])]
  for (const [kind, { name, project, geometry }] of areas) if (geometry && contains(geometry, at)) rows.push(`<strong>${esc(name ?? kind)}</strong><br/>${esc([kind, project?.name].filter(Boolean).join(', '))}`)
  for (const { layer } of layers) {
    drawn.get(layer.id)?.eachLayer((shape) => {
      // Leaflet's own test for its canvas; the shapes themselves do not listen to the pointer.
      if (rows.length >= 8 || !shape._pxBounds || !shape._containsPoint(point)) return
      const { name, name_bn: bangla, class: key, source_class: source, code, ...more } = shape.feature.properties
      const kind = classOf(layer, key)?.label ?? (key || layer.name)
      const facts = layer.is_system ? [kind, source && source !== key && kind !== layer.name ? `source: ${source}` : null, code ? `code ${code}` : null, ...Object.entries(more).map(([field, value]) => `${field}: ${value}`)].filter(Boolean).map(esc)
        : [esc(layer.name), ...Object.entries(more).filter(([field]) => field !== layer.name_field).slice(0, EXTRA).map(([field, value]) => `${esc(field)}: ${esc(value)}`)]
      rows.push(`<strong>${esc(name ?? kind)}${bangla ? ` (${esc(bangla)})` : ''}</strong><br/>${facts.join('<br/>')}`)
    })
  }
  return rows.map((row) => `<div style="margin-bottom:6px">${row}</div>`).join('')
}
