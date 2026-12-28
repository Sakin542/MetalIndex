import { useEffect, useRef } from 'react'
import L from 'leaflet'
import { formatCoords } from '../../lib/geo.js'
import { cellAt, projection } from '../../lib/spatial.js'
import { esc } from '../dashboard/ui.jsx'
import GisMap from '../gis/GisMap.jsx'

const PANES = { 'spatial-surface': 340, 'spatial-shapes': 380, 'spatial-sites': 450 }
const SIZE = 256
const NONE = []

function paneOf(map, name) {
  if (map.getPane(name)) return map.getPane(name)
  const pane = map.createPane(name)
  pane.style.zIndex = PANES[name]
  if (name !== 'spatial-sites') pane.style.pointerEvents = 'none'
  return pane
}

/** The cells as squares: each pixel gets the colour of the cell it lies in, nothing is smoothed. */
const Surface = L.GridLayer.extend({
  createTile({ x, y, z }) {
    const tile = L.DomUtil.create('canvas', 'leaflet-tile')
    tile.width = tile.height = SIZE
    const ctx = tile.getContext('2d')
    const image = ctx?.createImageData(SIZE, SIZE)
    if (!image) return tile
    const { grid, centre } = this.options
    const colors = grid.colors.map((c) => [1, 3, 5].map((i) => parseInt(c.slice(i, i + 2), 16)))
    const { column, row, metresOf } = projection(centre)
    const at = (px, py) => this._map.unproject([x * SIZE + px + 0.5, y * SIZE + py + 0.5], z)
    const columns = Array.from({ length: SIZE }, (_, px) => column(at(px, 0).lng))
    for (let py = 0; py < SIZE; py++) {
      const line = row(at(0, py).lat)
      for (let px = 0; px < SIZE; px++) {
        const [east, north] = metresOf(columns[px], line)
        const value = cellAt(grid, east, north)
        if (value === null) continue
        let k = 0
        while (k < grid.ends.length && value > grid.ends[k]) k++
        image.data.set([...colors[k], 255], (py * SIZE + px) * 4)
      }
    }
    ctx.putImageData(image, 0, 0)
    return tile
  },
})

function hatching() {
  const canvas = document.createElement('canvas')
  canvas.width = canvas.height = 8
  const ctx = canvas.getContext('2d')
  ctx.strokeStyle = '#0f3445'
  ctx.lineWidth = 1.2
  ctx.beginPath()
  ctx.moveTo(-2, 6); ctx.lineTo(6, -2); ctx.moveTo(2, 10); ctx.lineTo(10, 2)
  ctx.stroke()
  return ctx.createPattern(canvas, 'repeat')
}

/**
 * The map of one result. drawing: see drawingOf(); chosen: Set of site IDs to point out, the others fade; popup(site): lines of text.
 * A new drawing changes only the layers: place, zoom and open panels stay.
 */
export default function SpatialMap({ mapRef, drawing, start, base, area = null, opacity = 0.75, chosen = null, popup, onSelect, onView, label, className = 'relative isolate h-120 overflow-hidden' }) {
  const own = useRef(null)
  const ref = mapRef ?? own
  const latest = useRef({})
  latest.current = { popup, onSelect }
  const { grid, shapes, marks, labels, centre } = drawing

  useEffect(() => {
    const map = ref.current?.leaflet
    if (!map || !grid) return undefined
    paneOf(map, 'spatial-surface')
    const layer = new Surface({ pane: 'spatial-surface', grid, centre, tileSize: SIZE, maxZoom: 22, updateWhenZooming: false }).addTo(map)
    return () => { layer.remove() }
    // The place of the grid belongs to the grid.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [ref, grid])

  useEffect(() => {
    const map = ref.current?.leaflet
    if (map) for (const name of ['spatial-surface', 'spatial-shapes']) paneOf(map, name).style.opacity = opacity
  }, [ref, opacity])

  useEffect(() => {
    const map = ref.current?.leaflet
    if (!map) return undefined
    paneOf(map, 'spatial-shapes')
    const group = L.layerGroup().addTo(map)
    const renderer = L.canvas({ pane: 'spatial-shapes' })
    for (const { geometry, style, hatch } of shapes) {
      // Leaflet hands fillColor to the canvas as it is, so a pattern works like a colour.
      L.geoJSON({ type: 'Feature', properties: {}, geometry }, { interactive: false, style: { pane: 'spatial-shapes', renderer, ...style, ...(hatch ? { fillColor: hatching() } : {}) } }).addTo(group)
    }
    for (const { lat, lng, text } of labels) L.tooltip({ permanent: true, direction: 'center', className: 'contour-label', interactive: false }).setLatLng([lat, lng]).setContent(esc(text)).addTo(group)
    return () => { group.remove() }
  }, [ref, shapes, labels])

  useEffect(() => {
    const map = ref.current?.leaflet
    if (!map) return undefined
    paneOf(map, 'spatial-sites')
    const group = L.layerGroup().addTo(map)
    const renderer = L.canvas({ pane: 'spatial-sites', tolerance: 4 })
    const size = marks.length > 2000 ? 4 : 6
    const faded = (id) => chosen !== null && !chosen.has(id)
    // The chosen ones last, on top of the others.
    for (const site of chosen === null ? marks : [...marks].sort((a, b) => faded(b.id) - faded(a.id))) {
      const dim = faded(site.id) ? 0.18 : 1
      const at = [site.lat, site.lng]
      const radius = site.small ? size - 2 : size
      const base2 = { pane: 'spatial-sites', renderer, opacity: dim }
      if (site.over) L.circleMarker(at, { ...base2, radius: radius + 4, color: '#0f3445', weight: 2, fill: false, interactive: false }).addTo(group)
      const look = site.below ? { color: '#b9530f', weight: 3, fillColor: '#ffffff' } : { color: '#0f3445', weight: 1, fillColor: site.color }
      L.circleMarker(at, { ...base2, radius, ...look, fillOpacity: dim, bubblingMouseEvents: false })
        .on('click', () => {
          const [title, ...lines] = latest.current.popup(site)
          L.popup({ offset: [0, -4], autoPanPadding: [30, 50] }).setLatLng(at).setContent(`<strong>${esc(title)}</strong>${lines.map((line) => `<br/>${esc(line)}`).join('')}`).openOn(map)
          latest.current.onSelect?.(site)
        })
        .addTo(group)
    }
    return () => { group.remove() }
  }, [ref, marks, chosen])

  return (
    <div className={className}>
      <GisMap mapRef={ref} start={start} base={base} layers={NONE} outline={null} overlays={area} label={label} onView={onView} scroll={false} />
    </div>
  )
}

/** Lines for the popup of a site. */
export const siteLines = (site, scale, p, fmtDay) => [
  site.name, ...(site.code ? [site.code] : []), `${scale.text(site.value)}${site.below ? ', below the detection limit' : ''}`, `${site.n} ${site.n === 1 ? 'sample' : 'samples'}, last ${fmtDay(site.date, p)}`, formatCoords(site),
]
