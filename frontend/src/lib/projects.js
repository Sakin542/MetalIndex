// Project management: labels, choices and small calculations. Dates are days (YYYY-MM-DD) without a time zone.
import { areaKm2 } from './geo.js'

export const RESEARCH_TYPES = [['baseline_study', 'Baseline study'], ['monitoring', 'Monitoring'], ['impact_assessment', 'Impact assessment'], ['academic_thesis', 'Academic thesis'], ['other', 'Other']]
export const SAMPLE_ENVIRONMENTS = [['surface_water', 'Surface water'], ['groundwater', 'Groundwater'], ['soil', 'Soil'], ['sediment', 'Sediment']]
export const CATEGORIES = [['planning', 'Planning'], ['sampling', 'Sampling'], ['laboratory', 'Laboratory'], ['analysis', 'Analysis'], ['reporting', 'Reporting']]
export const OBJECTIVE_STATUS = [['not_started', 'Not started'], ['in_progress', 'In progress'], ['achieved', 'Achieved'], ['dropped', 'Dropped']]
export const MILESTONE_STATUS = [['planned', 'Planned'], ['in_progress', 'In progress'], ['done', 'Done'], ['cancelled', 'Cancelled']]
export const PROJECT_ROLES = [['manager', 'Project Manager'], ['researcher', 'Researcher'], ['analyst', 'Laboratory Analyst'], ['reviewer', 'Reviewer'], ['viewer', 'Viewer']]
export const ROLE_HINT = {
  manager: 'Changes everything in the project, its people and its status.', researcher: 'Adds sites, samples, analyses and reports, and reports on own objectives and milestones.',
  analyst: 'Enters laboratory results and reports on own milestones.', reviewer: 'Reads and reviews.', viewer: 'Only reads.',
}
/** Who can own one; the API checks it too. */
export const OBJECTIVE_OWNERS = ['manager', 'researcher']
export const MILESTONE_OWNERS = ['manager', 'researcher', 'analyst']

/** The button for a change of status. */
export const statusAction = (from, to) =>
  to === 'active' ? { draft: 'Activate', on_hold: 'Continue', completed: 'Reopen' }[from] : { on_hold: 'Put on hold', completed: 'Complete' }[to]

export const progressText = ({ achieved, counted, percent }) => (percent === null ? 'No objectives to count yet' : `${achieved} of ${counted} achieved`)

const DAY = 86400000
const day = (value) => Date.parse(`${value}T00:00:00Z`) / DAY

/**
 * Where each milestone lies between the first and the last day, in percent, and the months along the top.
 * A bar includes its last day.
 */
export function gantt(milestones, project) {
  const starts = [...milestones.map((m) => m.start_date), project.start_date].filter(Boolean).map(day)
  const ends = [...milestones.map((m) => m.due_date), project.end_date].filter(Boolean).map(day)
  const first = Math.min(...starts)
  const length = Math.max(...ends) + 1 - first
  const at = (value) => ((value - first) / length) * 100
  const months = []
  const date = new Date(first * DAY)
  date.setUTCDate(1)
  for (; date.getTime() / DAY < first + length; date.setUTCMonth(date.getUTCMonth() + 1)) months.push(date.toISOString().slice(0, 7))
  const step = Math.ceil(months.length / 12)
  return {
    bars: milestones.map((m) => ({ ...m, left: at(day(m.start_date)), width: ((day(m.due_date) + 1 - day(m.start_date)) / length) * 100 })),
    months: months.filter((_, i) => i % step === 0).map((month) => ({ month, left: Math.max(0, at(day(`${month}-01`))) })),
    position: (value) => { const x = at(day(value)); return x < 0 || x > 100 ? null : x },
  }
}

/** Polygons of a GeoJSON geometry, feature or collection: [[ring, hole, …], …]. Throws when it is something else. */
export function polygonsOf(geojson) {
  if (geojson.type === 'FeatureCollection') return geojson.features.flatMap(polygonsOf)
  if (geojson.type === 'Feature') return polygonsOf(geojson.geometry)
  const polygons = { Polygon: [geojson.coordinates], MultiPolygon: geojson.coordinates }[geojson.type]
  if (!polygons?.every((rings) => rings.every((ring) => ring.every((point) => Number.isFinite(point[0]) && Number.isFinite(point[1]))))) throw new TypeError('Not a polygon')
  return polygons
}

/** Lines of a GeoJSON geometry, feature or collection: [[[lng, lat], …], …]. Throws when it is something else. */
export function linesOf(geojson) {
  if (geojson.type === 'FeatureCollection') return geojson.features.flatMap(linesOf)
  if (geojson.type === 'Feature') return linesOf(geojson.geometry)
  const lines = { LineString: [geojson.coordinates], MultiLineString: geojson.coordinates }[geojson.type]
  if (!lines?.every((line) => line.length > 1 && line.every((point) => Number.isFinite(point[0]) && Number.isFinite(point[1])))) throw new TypeError('Not a line')
  return lines
}

/** km² on the surface of the Earth, holes left out. */
export const boundaryArea = (geojson) =>
  polygonsOf(geojson).reduce((sum, rings) => sum + rings.reduce((total, ring, i) => total + (i ? -1 : 1) * areaKm2(ring.map(([lng, lat]) => ({ lat, lng }))), 0), 0)

export const toPolygon = (corners) => ({ type: 'Polygon', coordinates: [[...corners, corners[0]].map(({ lat, lng }) => [lng, lat])] })
