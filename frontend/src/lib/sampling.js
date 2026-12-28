// Labels, choices and small helpers of sampling plans. The API makes and checks the points (backend: App\Support\Sampling).
import { humanize } from './access.js'
import { pointOf } from './coordinates.js'
import { linesOf, polygonsOf } from './projects.js'
import { fmtNumber } from './research.js'

export const PLANS_HOME = '/dashboard/sampling-plans'

/** value, label, what it does, when to use it */
export const METHODS = [
  ['grid', 'Grid', 'Points at equal distances over the whole area.', 'Use it to map a metal across an area, or to find spots with high values.'],
  ['random', 'Random', 'Every part of the area has the same chance to get a point.', 'Use it to estimate the average of an area without choosing places yourself.'],
  ['stratified', 'Stratified', 'The area is divided into zones, and each zone gets its own points.', 'Use it when you expect different values, for example between farmland and industry.'],
  ['line', 'Along a line', 'Points along a river, canal or road, by distance or by number.', 'Use it to follow a metal downstream or away from a source.'],
  ['manual', 'By hand', 'You place every point yourself and say why.', 'Use it for places you already know, such as outlets or wells. The points do not represent the whole area.'],
]
export const ENVIRONMENTS = ['water', 'soil', 'sediment', 'solid', 'other'].map((v) => [v, v === 'solid' ? 'Other solid material' : humanize(v)])
export const PLAN_STATUS = ['draft', 'approved', 'superseded', 'archived'].map((v) => [v, humanize(v)])
export const POINT_STATUS = ['suggested', 'accepted', 'rejected', 'replaced'].map((v) => [v, humanize(v)])
export const VISIT_STATUS = ['planned', 'in_progress', 'completed', 'missed', 'cancelled'].map((v) => [v, humanize(v)])
export const REASONS = [['building', 'Building'], ['restricted', 'Restricted area'], ['unsafe', 'Unsafe'], ['no_permission', 'No permission'], ['other', 'Other']]
export const ORIGINS = [['generated', 'Generated'], ['manual', 'Added by hand'], ['gap', 'In a gap'], ['replacement', 'Replacement']]
export const PATTERNS = [['square', 'Square'], ['triangular', 'Triangular']]
export const SHARES = [['area', 'In proportion to area'], ['equal', 'Equal'], ['custom', 'Custom weights']]
export const EVERY = [['once', 'Once'], ['weekly', 'Every week'], ['monthly', 'Every month'], ['quarterly', 'Every 3 months'], ['seasonal', 'Every season']]
/** An example for Bangladesh, to be changed. */
export const SEASONS = [{ name: 'Pre-monsoon', from: '03-01', to: '05-31' }, { name: 'Monsoon', from: '06-01', to: '09-30' }, { name: 'Post-monsoon', from: '10-01', to: '11-30' }]

/** status -> how a point looks on the map; used points are filled. */
export const POINT_LOOK = {
  suggested: { color: '#1d6fa8', hollow: true }, accepted: { color: '#4a862c' }, rejected: { color: '#b3261e', hollow: true }, replaced: { color: '#5f6f76', hollow: true },
}
/** The strata are named on the map and in the table, so more than these can share the last colour. */
const STRATUM_COLORS = ['#2a78d6', '#eda100', '#1baf7a', '#4a3aa7', '#e87ba4', '#eb6834']
export const stratumColor = (i) => STRATUM_COLORS[i] ?? '#5f6f76'

export const fmtLength = (metres, p) => (metres == null ? '–' : metres < 1000 ? `${fmtNumber(metres, p, 3)} m` : `${fmtNumber(metres / 1000, p, 3)} km`)
export const fmtKm2 = (km2, p) => (km2 == null ? '–' : `${fmtNumber(km2, p, 4)} km²`)
export const versionName = (plan) => `${plan.name}, version ${plan.version_number}`

/** One geometry of all its parts, without heights; null when there are none. */
const join = (parts, one, many) => (parts.length === 0 ? null : parts.length === 1 ? { type: one, coordinates: parts[0] } : { type: many, coordinates: parts })
const flat = (points) => points.map(([lng, lat]) => [lng, lat])
export const areaOf = (polygons) => join(polygons.map((rings) => rings.map(flat)), 'Polygon', 'MultiPolygon')
export const lineOf = (lines) => join(lines.map(flat), 'LineString', 'MultiLineString')
export const partsOf = (geometry, line) => (geometry ? (line ? linesOf : polygonsOf)(geometry) : [])

/** Text with one "latitude, longitude" in each line -> the corners, and the number of the first line that cannot be read. */
export function readCorners(text) {
  const rows = text.split('\n').map((row) => row.trim())
  const corners = rows.map((row) => (row === '' ? null : pointOf(...(row.includes(',') ? row.split(',') : row.split(/\s+/)).slice(0, 2))))
  const wrong = rows.findIndex((row, i) => row !== '' && !corners[i])
  return { corners: corners.filter(Boolean), wrong: wrong < 0 ? null : wrong + 1 }
}

/** Names of the properties in a GeoJSON file that every shape has. */
export function fieldsOf(geojson) {
  const features = geojson.type === 'FeatureCollection' ? geojson.features : [geojson]
  const [first, ...others] = features.map((f) => f.properties ?? {})
  return Object.keys(first ?? {}).filter((key) => others.every((o) => o[key] != null) && ['string', 'number', 'boolean'].includes(typeof first[key]))
}

const iso = (date) => date.toISOString().slice(0, 10)
/** The weeks of a month (YYYY-MM), Monday first, with the days of the months around it. */
export function monthDays(month) {
  const date = new Date(`${month}-01T00:00:00Z`)
  const last = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + 1, 0))
  date.setUTCDate(1 - ((date.getUTCDay() + 6) % 7))
  const days = []
  while (date <= last || days.length % 7) {
    days.push(iso(date))
    date.setUTCDate(date.getUTCDate() + 1)
  }
  return days
}
export const shiftMonth = (month, by) => {
  const [year, index] = month.split('-').map(Number)
  return iso(new Date(Date.UTC(year, index - 1 + by, 1))).slice(0, 7)
}
