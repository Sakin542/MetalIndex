import { useEffect, useRef } from 'react'
import L from 'leaflet'
import { api } from '../../lib/api.js'
import { useApi } from '../../hooks/useApi.js'
import { colorOf, isHidden } from '../../lib/gis.js'
import { esc } from '../dashboard/ui.jsx'

const WIDTHS = { highway: 3.5, primary: 3, secondary: 2.5, tertiary: 2, river: 2.5, large: 3, medium: 2, small: 1, canal: 2, path: 1 }
const styleOf = (layer) => ({ geometry, properties }) => {
  const color = colorOf(layer, properties.class)
  if (geometry.type.endsWith('LineString')) return { color, weight: WIDTHS[properties.class] ?? 1.5, opacity: 0.95, ...(properties.class === 'path' ? { dashArray: '4 3' } : {}) }
  return layer.category === 'boundaries' ? { color, weight: 1.75, opacity: 0.9, fill: false } : { color, weight: 1, opacity: 0.9, fillColor: color, fillOpacity: 0.4 }
}

/** Every layer has its own pane: that gives it its place in the order and its opacity. The pointer goes through to the map. */
function usePane(map, layer, opacity, order) {
  const name = `gis-${layer.id}`
  const pane = map.getPane(name) ?? map.createPane(name)
  useEffect(() => {
    pane.style.pointerEvents = 'none'
    pane.style.zIndex = 390 - order
    pane.style.opacity = opacity
  }, [pane, opacity, order])
  useEffect(() => {
    if (!layer.attribution) return undefined
    const credit = esc(layer.attribution)
    map.attributionControl.addAttribution(credit)
    return () => { map.attributionControl.removeAttribution(credit) }
  }, [map, layer.attribution])
  return name
}

/** The shapes in the shown part of the map. drawn: Map in which the shapes on the map can be found, for a click. */
export function VectorLayer({ map, layer, opacity, order, view, drawn, onState }) {
  const pane = usePane(map, layer, opacity, order)
  const hidden = isHidden(layer, view.zoom)
  // The number of the version makes this answer final, so it is not asked again; a new version comes with the list of layers.
  const { data, meta, error, loading } = useApi(hidden ? null : `/map/layers/${layer.id}/features`, { bbox: view.wide, zoom: view.zoom, v: layer.version_id }, layer.id, { live: false })
  const { category, style, version_id: version } = layer
  useEffect(() => {
    if (hidden || !data) return undefined
    const renderer = L.canvas({ pane, padding: 0.3 })
    const shapes = L.geoJSON(data, {
      pane, renderer, interactive: false, style: styleOf({ category, style }),
      pointToLayer: (feature, at) => L.circleMarker(at, { pane, renderer, interactive: false, radius: 5, weight: 1.5, color: '#ffffff', fillColor: colorOf({ style }, feature.properties.class), fillOpacity: 0.95 }),
    }).addTo(map)
    drawn.set(layer.id, shapes)
    return () => {
      drawn.delete(layer.id)
      shapes.remove()
      renderer.remove()
    }
  }, [map, pane, data, hidden, layer.id, category, style, version, drawn])

  const state = useRef(onState)
  state.current = onState
  const cut = !hidden && !!meta?.truncated
  useEffect(() => { state.current(layer.id, { loading: !hidden && loading, error: hidden ? null : error?.message ?? null, cut }) }, [layer.id, hidden, loading, error, cut])
  return null
}

/** Pictures of a raster layer. They need the header with the organization, so they are loaded through the API client. */
const Pictures = L.GridLayer.extend({
  createTile({ x, y, z }, done) {
    const tile = document.createElement('img')
    tile.alt = ''
    const stop = new AbortController()
    tile.stop = stop
    api.get(`/map/layers/${this.options.layer}/tiles/${z}/${x}/${y}`, { params: { v: this.options.version }, responseType: 'blob', signal: stop.signal }).then(
      ({ data }) => { tile.src = URL.createObjectURL(data); done(null, tile) },
      (err) => done(err, tile),
    )
    return tile
  },
})

export function RasterLayer({ map, layer, opacity, order, view, onState }) {
  const pane = usePane(map, layer, opacity, order)
  const hidden = isHidden(layer, view.zoom)
  const state = useRef(onState)
  state.current = onState
  const { id, version_id: version, min_zoom: from } = layer
  useEffect(() => {
    let failed = false
    const report = (loading) => state.current(id, { loading, error: failed ? 'Some pictures could not be loaded.' : null, cut: false })
    report(false)
    if (hidden) return undefined
    const tiles = new Pictures({ pane, layer: id, version, minZoom: from, maxZoom: 22, maxNativeZoom: 18 })
    tiles.on('loading', () => { failed = false; report(true) })
    tiles.on('load', () => report(false))
    tiles.on('tileerror', ({ tile }) => { failed ||= !tile.stop.signal.aborted })
    tiles.on('tileunload', ({ tile }) => {
      tile.stop.abort()
      if (tile.src) URL.revokeObjectURL(tile.src)
    })
    tiles.addTo(map)
    return () => { tiles.remove() }
  }, [map, pane, id, version, from, hidden])
  return null
}
