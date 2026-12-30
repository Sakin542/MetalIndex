// What the project and organization maps have in common: marks of the sites, groups of layers, and the state in the address.
import { SITE_STATUS, SITE_TYPES, TYPE_GROUPS } from './sites.js'

export const CATEGORIES = [
  ['boundaries', 'Boundaries'], ['water', 'Rivers and lakes'], ['transport', 'Roads and railways'], ['industry', 'Industry'], ['agriculture', 'Farmland'],
  ['land_use', 'Land use and land cover'], ['nature', 'Nature'], ['places', 'Places'], ['other', 'Other'],
]
export const OVERLAYS = [['study_areas', 'Study areas'], ['points', 'Suggested points of plans'], ['strata', 'Strata of plans'], ['exclusions', 'Exclusion zones of plans']]
export const OVERLAY_STYLE = {
  study_areas: { color: '#0f3445', weight: 2, fillColor: '#4a862c', fillOpacity: 0.06 }, strata: { color: '#6a3fb0', weight: 1.5, dashArray: '2 5', fillColor: '#6a3fb0', fillOpacity: 0.12 },
  exclusions: { color: '#b3261e', weight: 2, dashArray: '6 4', fillColor: '#b3261e', fillOpacity: 0.2 },
}
/** Shown until somebody chooses layers. */
const FIRST = ['waterways', 'admin_district']

/** Outline of a mark by kind of site, in a box of 30. The letters inside say which type it is. */
const OUTLINES = {
  'Surface water': 'M15 3a12 12 0 1 0 0 24a12 12 0 1 0 0-24z', Groundwater: 'M5 4h20a1 1 0 0 1 1 1v20a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1z',
  Soil: 'M15 2L29 27H1z', Sediment: 'M15 1L29 15L15 29L1 15z', Other: 'M15 2L28 12L23 27H7L2 12z',
}
const LETTERS = {
  river: 'R', canal: 'C', lake: 'L', pond: 'P', wetland: 'W', coastal: 'S', tube_well: 'T', dug_well: 'D', agricultural_field: 'A', industrial_area: 'I', urban_area: 'U', roadside: 'R', landfill: 'L', riverbed: 'R', lakebed: 'L', other: 'O',
}
/** Colour, and for each status another way to draw it, so nobody needs the colour. */
const STATUS_MARK = {
  active: { fill: '#2f7d1f', stroke: '#ffffff', ink: '#ffffff', width: 2 }, planned: { fill: '#ffffff', stroke: '#1f5fb4', ink: '#1f5fb4', width: 2, dash: [3, 2] },
  inactive: { fill: '#b5480a', stroke: '#2b1203', ink: '#ffffff', width: 3 }, archived: { fill: '#e6e9eb', stroke: '#59636b', ink: '#3f484f', width: 1.5 },
  proposed: { fill: '#fff3c4', stroke: '#7a4b00', ink: '#5c3900', width: 2, dash: [1, 2] },
}
const groupOf = (type) => TYPE_GROUPS.find(([, types]) => types.some(([value]) => value === type))?.[0] ?? 'Other'

/** How a site is drawn: on the map, in the legend and in an exported picture. */
export const markOf = (type, status) => ({ path: OUTLINES[groupOf(type)], letter: LETTERS[type] ?? 'O', low: groupOf(type) === 'Soil', ...(STATUS_MARK[status] ?? STATUS_MARK.archived) })

/** Only fixed values go into this HTML. */
export const markSvg = (type, status, size = 28) => {
  const m = markOf(type, status)
  return `<svg width="${size}" height="${size}" viewBox="-1 -1 32 32" aria-hidden="true"><path d="${m.path}" fill="${m.fill}" stroke="${m.stroke}" stroke-width="${m.width}" stroke-linejoin="round"${m.dash ? ` stroke-dasharray="${m.dash.join(' ')}"` : ''}/><text x="15" y="${m.low ? 23 : 19.5}" text-anchor="middle" font-size="13" font-weight="700" font-family="Lexend,sans-serif" fill="${m.ink}">${m.letter}</text></svg>`
}
export const nameOfType = (type) => SITE_TYPES.find(([value]) => value === type)?.[1] ?? type
export const nameOfStatus = (status) => SITE_STATUS.find(([value]) => value === status)?.[1] ?? status

/** Colour and label of the class of a shape. */
export const classOf = (layer, key) => layer.style?.classes?.find((c) => c.key === key) ?? null
export const colorOf = (layer, key) => classOf(layer, key)?.color ?? layer.style?.color ?? '#5f6f76'
export const isHidden = (layer, zoom) => zoom < (layer.min_zoom ?? 0) || zoom > (layer.max_zoom ?? 22)

/** "3:60,7:100" -> [{ id, opacity }], the top layer first. "-" means none, "" nothing chosen yet. */
export function readLayers(text, layers) {
  if (text === '-') return []
  if (!text) return layers.filter((l) => l.is_system && FIRST.includes(l.code)).map((l) => ({ id: l.id, opacity: 1 }))
  return text.split(',').slice(0, 60).flatMap((part) => {
    const [, id, percent] = /^(\d+):(\d{1,3})$/.exec(part) ?? []
    return id ? [{ id: Number(id), opacity: Math.min(100, Number(percent)) / 100 }] : []
  })
}
export const writeLayers = (rows) => rows.map(({ id, opacity }) => `${id}:${Math.round(opacity * 100)}`).join(',') || '-'

export const readList = (text) => (text === '-' ? [] : text.split(',').filter((key) => OVERLAYS.some(([known]) => known === key)))
export const writeList = (keys) => keys.join(',') || '-'
export const ALL_OVERLAYS = OVERLAYS.map(([key]) => key).join(',')

/** "23.71,90.4,11" -> { lat, lng, zoom } or null */
export function readPlace(text) {
  const [lat, lng, zoom] = String(text ?? '').split(',').map((part) => (part.trim() === '' ? NaN : Number(part)))
  return Math.abs(lat) <= 85 && Math.abs(lng) <= 180 && zoom >= 0 && zoom <= 22 ? { lat, lng, zoom } : null
}
export const writePlace = ({ lat, lng }, zoom) => `${lat.toFixed(5)},${lng.toFixed(5)},${zoom}`

/** The outline as the API reads it, and back. */
export const writeOutline = (corners) => corners.map(({ lat, lng }) => `${lng.toFixed(6)},${lat.toFixed(6)}`).join(';')
export const readOutline = (text) => (text ? text.split(';').map((pair) => { const [lng, lat] = pair.split(',').map(Number); return { lat, lng } }).filter((c) => Number.isFinite(c.lat) && Number.isFinite(c.lng)) : [])

const latOf = (row, tiles) => (Math.atan(Math.sinh(Math.PI * (1 - (2 * row) / tiles))) * 180) / Math.PI
const rowOf = (lat, tiles) => ((1 - Math.asinh(Math.tan((Math.max(-85, Math.min(85, lat)) * Math.PI) / 180)) / Math.PI) / 2) * tiles
const text = (numbers) => numbers.map((n) => String(Math.round(n * 1e5) / 1e5)).join(',')
/** west,south,east,north of what the map shows. */
export const boxOf = ({ west, south, east, north }) => text([Math.max(-180, west), Math.max(-85, south), Math.min(180, east), Math.min(85, north)])
/** The same, widened to whole map tiles: after a small move the shapes are here already. */
export function wideBoxOf({ west, south, east, north }, zoom) {
  const tiles = 2 ** zoom
  const [left, right] = [Math.max(0, Math.floor(((west + 180) / 360) * tiles)), Math.min(tiles, Math.ceil(((east + 180) / 360) * tiles))]
  const [top, bottom] = [Math.max(0, Math.floor(rowOf(north, tiles))), Math.min(tiles, Math.ceil(rowOf(south, tiles)))]
  return text([(left / tiles) * 360 - 180, latOf(bottom, tiles), (right / tiles) * 360 - 180, latOf(top, tiles)])
}
/** [[south, west], [north, east]] of [west, south, east, north] */
export const cornersOf = ([west, south, east, north]) => [[south, west], [north, east]]

/** [west, south, east, north] around GeoJSON geometries, or null. */
export function boundsOf(geometries) {
  const box = [Infinity, Infinity, -Infinity, -Infinity]
  const walk = (part) => {
    if (typeof part[0] === 'number') {
      box[0] = Math.min(box[0], part[0]); box[1] = Math.min(box[1], part[1]); box[2] = Math.max(box[2], part[0]); box[3] = Math.max(box[3], part[1])
    } else part.forEach(walk)
  }
  geometries.forEach((g) => g?.coordinates && walk(g.coordinates))
  return box[0] === Infinity ? null : box
}

/** A project starts at its study areas, the map of all projects at everything there is. */
export const startBox = (areas, sites, all) => (all && areas && sites ? areas.map((v, i) => (i < 2 ? Math.min : Math.max)(v, sites[i])) : areas ?? sites)

/** Credits of what is shown, as text. */
export const creditsOf = (base, layers) => [...new Set([base.credit ? new DOMParser().parseFromString(base.credit, 'text/html').body.textContent : null, ...layers.map((l) => l.attribution)].filter(Boolean))]
