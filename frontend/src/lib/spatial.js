// Spatial analyses: what each kind is for, and how a result of the API becomes colours, shapes and a legend.
// The numbers all come from the API; nothing is calculated here but the class of a value and the place of a pixel.
import { fmtDay, fmtNumber, preferredUnit } from './research.js'

export const SPATIAL_HOME = '/dashboard/spatial'

/** kind -> [label, what it does, when to use it, when not] */
export const KINDS = {
  distribution: ['Spatial distribution', 'Shows the measured value at every site in classes, with statistics and a test for clustering.', 'Use it first, for every environment.', 'It says nothing about places without a sample.'],
  heatmap: ['Heatmap', 'Shows where sites, or high values, lie close together.', 'Use it to explore a map with many sites.', 'Not for conclusions: many samples in one place look like high pollution.'],
  hotspots: ['Hotspots', 'Tests whether high or low values lie next to each other more often than by chance.', 'Use it with 30 or more sites that cover the area evenly.', 'Not to see where a limit is exceeded: a hotspot can lie below it.'],
  buffers: ['Buffers', 'Compares the sites in rings around factories, rivers, roads, sites or a drawn area.', 'Use it to compare near and far from something.', 'Not as proof of a source: other things differ with distance too.'],
  distance: ['Distance to features', 'Measures how far each site is from industry, water, roads and farmland, and whether values change with distance.', 'Use it to look for a relation with something on the map.', 'A relation does not prove the source.'],
  interpolation: ['Interpolated surface', 'Estimates values between the sites with IDW or kriging, and shows the error.', 'Use it for groundwater or soil with sites all over the area.', 'Not for rivers and canals: the estimate would spread over land.'],
  contours: ['Contour lines', 'Draws lines of equal estimated value from an interpolated surface.', 'Use it to print a surface or to show where a limit is crossed.', 'Lines are only as good as the surface under them.'],
  zones: ['Pollution zones', 'Divides the area by limits from a standard, an index, or your own.', 'Use it when a suitable limit exists.', 'It is a research result, not an official declaration.'],
}
export const KIND_OPTIONS = Object.entries(KINDS).map(([value, [label]]) => [value, label])

/** state of the API -> [label, badge tone, meaning] */
export const STATES = {
  live: ['Live', 'green', 'Follows the approved results in the database.'], updating: ['Updating', 'blue', 'The data changed. The last good result stays until the new one is ready.'],
  outdated: ['Outdated', 'yellow', 'The data changed after this result.'], failed: ['Failed', 'red', 'The last calculation failed. The last good result is shown.'],
  snapshot: ['Snapshot', 'purple', 'Never changes.'], offline: ['Offline', 'gray', 'No connection. The last loaded result is shown.'],
}

export const SITE_VALUES = [['latest', 'Latest sample'], ['mean', 'Mean of all samples'], ['median', 'Median of all samples'], ['maximum', 'Highest sample']]
export const BELOW_LIMIT = [['half', 'Half of the detection limit'], ['sqrt2', 'Detection limit divided by √2'], ['limit', 'The detection limit']]
export const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']

// One hue from light to dark, so the order is also right in grey and for colour-blind readers.
const RAMPS = {
  value: ['#fde3c0', '#f6bd80', '#e58a3c', '#b9530f', '#6b2404'],
  other: ['#dcebf7', '#a6cbe8', '#5d9fd0', '#246fa8', '#0b3c66'],
}
const channels = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16))
/** n colours from light to dark. */
export function ramp(n, name = 'value') {
  const stops = RAMPS[name].map(channels)
  return Array.from({ length: n }, (_, i) => {
    const at = n === 1 ? 2 : (i / (n - 1)) * (stops.length - 1)
    const low = Math.min(stops.length - 2, Math.floor(at))
    return `#${stops[low].map((c, k) => Math.round(c + (stops[low + 1][k] - c) * (at - low)).toString(16).padStart(2, '0')).join('')}`
  })
}

/** Class of a value. A value at the end of a class belongs to the lower one, as in the API. */
export const classIn = (value, breaks) => breaks.reduce((n, end) => n + (value > end), 0)

/** Ends of up to n classes with about the same number of values in each. */
export function quantiles(values, n = 5) {
  const sorted = [...values].sort((a, b) => a - b)
  const at = (q) => { const i = q * (sorted.length - 1); const low = Math.floor(i); return sorted[low] + (i - low) * ((sorted[low + 1] ?? sorted[low]) - sorted[low]) }
  return sorted.length < 2 ? [] : [...new Set(Array.from({ length: n - 1 }, (_, i) => Number(at((i + 1) / n).toPrecision(6))))].filter((end) => end < sorted.at(-1))
}

/** Ends of about n equal steps with round numbers. */
export function roundSteps(values, n = 6) {
  let [low, high] = [Infinity, -Infinity]
  for (const v of values) if (v !== null) { low = Math.min(low, v); high = Math.max(high, v) }
  if (!(high > low)) return []
  const raw = (high - low) / n
  const power = 10 ** Math.floor(Math.log10(raw))
  const step = [1, 2, 2.5, 5, 10].map((m) => m * power).find((s) => s >= raw * 0.999)
  const ends = []
  for (let k = Math.floor(low / step) + 1; k * step < high; k++) ends.push(Number((k * step).toPrecision(12)))
  return ends
}

export const HOT = {
  hot: ['Hot spot: high next to high', '#b9410c'], cold: ['Cold spot: low next to low', '#1d6fa8'],
  high_high: ['High next to high', '#b9410c'], low_low: ['Low next to low', '#1d6fa8'], high_low: ['High among low', '#f3a56f'], low_high: ['Low among high', '#9cc6e6'],
  none: ['Not significant', '#e4e7e8'],
}

/** How the numbers of a result are shown: in the unit that the organization prefers. */
export function scaleOf(data, p) {
  const [factor, unit] = data.unit ? preferredUnit(data.unit, p) : [1, '']
  const number = (v) => (v === null || v === undefined ? '–' : fmtNumber(v * factor, p, 4))
  return { factor, unit, number, text: (v) => (v === null || v === undefined ? '–' : `${number(v)}${unit ? ` ${unit}` : ''}`) }
}

/** Names of the classes between the ends. */
export function classNames(breaks, scale, given) {
  if (given?.length === breaks.length + 1) return given
  if (!breaks.length) return ['All values']
  return [`Up to ${scale.text(breaks[0])}`, ...breaks.slice(1).map((end, i) => `${scale.number(breaks[i])} to ${scale.text(end)}`), `Above ${scale.text(breaks.at(-1))}`]
}

/** What the surface of a result can show besides the values. */
export const SURFACES = { values: 'Estimated value', error: 'Standard error', distance: 'Distance to the nearest sample', chance: 'Chance to be above the limit' }

const percent = { number: (v) => `${Math.round(v * 100)}`, text: (v) => `${Math.round(v * 100)} %` }
const metres = (p) => ({ number: (v) => fmtNumber(v, p, 3), text: (v) => `${fmtNumber(v, p, 3)} m` })
const LABEL_AT = [0.5, 0.1, 0.7, 0.3, 0.9]
// Opaque: the slider of the map makes the whole pane see-through, and the colours stay those of the legend.
const area = (geometry, style) => ({ geometry, style: { weight: 1, fillOpacity: 1, ...style } })
const RING = ['#1d6fa8', '#5d9fd0', '#a6cbe8', '#c9dff0', '#dcebf7', '#ecf4fb']

/**
 * Everything that the map, its legend and the exported picture show for one result.
 * options: { surface, sites, over (sites above the limit), breaks (a scale shared with another map), day (YYYY-MM-DD: only its samples) }
 */
export function drawingOf(kind, version, p, { surface = 'values', sites = true, over = true, breaks: shared = null, day = null } = {}) {
  const { data, inputs, result } = version
  const scale = scaleOf(data, p)
  const values = inputs.map((s) => s.value)
  const limit = data.limit?.values?.[0] ?? null
  const legend = []
  const shapes = []
  const labels = []
  let grid = null
  const swatches = (breaks, colors, names) => names.map((label, i) => ({ color: colors[i], label }))

  let ends = shared
  const given = data.limit?.from && (kind === 'zones' || (kind === 'distribution' && version.settings.classes === 'limits')) ? data.limit.values : null
  if (ends === null) ends = given ?? (kind === 'distribution' ? result.breaks : ['interpolation', 'contours'].includes(kind) && result.grid ? roundSteps(result.grid.values) : quantiles(values))
  const colors = ramp(ends.length + 1)
  const names = classNames(ends, scale, given && !shared ? limitNames(data.limit, scale) : null)
  let paint = (site) => ({ color: colors[classIn(site.value, ends)] })
  let siteLegend = swatches(ends, colors, names)

  if (kind === 'hotspots') {
    paint = (_, i) => ({ color: HOT[result.kinds[i]][1], small: result.kinds[i] === 'none' })
    siteLegend = Object.entries(HOT).filter(([key]) => result.kinds.includes(key)).map(([, [label, color]]) => ({ color, label, dot: true }))
  }
  if (kind === 'heatmap') {
    const steps = roundSteps(result.grid.values, 5)
    const weighted = version.settings.weight === 'value'
    const by = { number: (v) => fmtNumber(v * (weighted ? scale.factor : 1), p, 3), text: (v) => `${fmtNumber(v * (weighted ? scale.factor : 1), p, 3)}${weighted ? '' : ' sites'} per km²` }
    grid = { ...result.grid, shown: result.grid.values, ends: steps, colors: ramp(steps.length + 1, weighted ? 'value' : 'other') }
    legend.push({ title: weighted ? `Sum of the values per km²${scale.unit ? `, ${scale.unit}` : ''}` : 'Sample density, not pollution' }, ...swatches(steps, grid.colors, classNames(steps, by)))
    paint = () => ({ color: '#0f3445', small: true })
    siteLegend = [{ color: '#0f3445', label: 'Site', dot: true }]
  }
  if (kind === 'buffers') {
    result.rings.forEach((ring, i) => {
      if (!ring.geometry) return
      shapes.push(area(ring.geometry, { color: RING[i], fillColor: RING[i] }))
      legend.push({ color: RING[i], label: `${metres(p).number(ring.from)} to ${metres(p).text(ring.to)}` })
    })
    legend.unshift({ title: 'Distance to the nearest shape' })
  }
  if (result.grid && kind !== 'heatmap') {
    const shown = result.grid[surface] ? surface : 'values'
    if (shown !== 'values') {
      const by = shown === 'chance' ? percent : shown === 'distance' ? metres(p) : version.settings.log ? { number: (v) => fmtNumber(v, p, 3), text: (v) => `${fmtNumber(v, p, 3)} (of the logarithm)` } : scale
      const steps = shown === 'chance' ? [0.1, 0.25, 0.5, 0.75, 0.9] : roundSteps(result.grid[shown], 5)
      grid = { ...result.grid, shown: result.grid[shown], ends: steps, colors: ramp(steps.length + 1, 'other') }
      legend.push({ title: shown === 'chance' ? `Chance to be above ${scale.text(limit)}` : SURFACES[shown] }, ...swatches(steps, grid.colors, classNames(steps, by)))
    } else if (!(kind === 'contours' && result.contours.bands.length) && kind !== 'zones') {
      grid = { ...result.grid, shown: result.grid.values, ends, colors }
    }
    if (kind === 'contours') {
      for (const { from, to, geometry } of result.contours.bands) {
        const color = colors[classIn(from === null ? to - 1e-9 * Math.abs(to || 1) : from + 1e-9 * Math.abs(from || 1), ends)]
        if (shown === 'values') shapes.push(area(geometry, { color, fillColor: color, weight: 0 }))
      }
      for (const { level, geometry } of result.contours.lines) {
        shapes.push({ geometry, line: true, style: { color: '#0f3445', weight: 1.5, fill: false } })
        const longest = [...geometry.coordinates].sort((a, b) => b.length - a.length)[0]
        const [lng, lat] = longest[Math.floor(longest.length * LABEL_AT[labels.length % LABEL_AT.length])] // spread, so that nested lines do not cover each other's numbers
        labels.push({ lat, lng, text: scale.number(level) })
      }
      legend.push({ color: '#0f3445', line: true, label: `Contour line${scale.unit ? `, ${scale.unit}` : ''}` })
    }
    if (kind === 'zones' && shown === 'values') {
      result.zones.forEach((zone) => zone.geometry && shapes.push(area(zone.geometry, { color: colors[zone.class], fillColor: colors[zone.class], weight: 0.5 })))
      if (result.uncertain.geometry) {
        shapes.push({ geometry: result.uncertain.geometry, hatch: true, style: { color: '#0f3445', weight: 0.5, fillOpacity: 0.55 } })
        legend.push({ hatch: true, label: result.uncertain.rule === 'standard_error' ? 'Uncertain: one standard error leads into another zone' : 'Uncertain: far from the next sample' })
      }
    }
  }

  const what = `${data.subject.name}${scale.unit ? `, ${scale.unit}` : ''}`
  const marks = !sites && kind !== 'hotspots' && kind !== 'distribution' ? [] : inputs.map((site, i) => {
    const sample = day === null ? null : site.series.findLast(([date]) => date === day)
    if (day !== null && !sample) return null
    const shown = sample ? { ...site, value: sample[1], below: sample[2], date: day } : site
    return { ...shown, index: i, ...paint(shown, i), over: over && limit !== null && shown.value > limit }
  }).filter(Boolean)
  const zonesEstimated = kind === 'zones' && result.zones
  if (marks.length || grid || shapes.length) {
    if (kind !== 'heatmap' && kind !== 'hotspots') legend.unshift({ title: zonesEstimated ? `${what}. Areas: estimated. Points: measured` : result.grid ? `${what}. Area: estimated. Points: measured` : what }, ...siteLegend)
    else legend.push({ title: kind === 'hotspots' ? `${data.subject.name}: ${version.settings.statistic === 'gi' ? 'Getis-Ord Gi*' : "local Moran's I"}` : 'Sites' }, ...siteLegend)
  }
  if (marks.some((m) => m.below)) legend.push({ hollow: true, label: 'Below the detection limit' })
  if (marks.some((m) => m.over)) legend.push({ ring: true, label: `Above ${scale.text(limit)}` })
  return { marks, shapes, labels, grid, legend, ends, colors, centre: data.projection.centre }
}

/** Labels of the API name the numbers in its own unit; these name them in the shown one. */
export const limitNames = (limit, scale) => (limit.from === 'index' ? limit.labels : classNames(limit.values, scale))

/** Lambert azimuthal equal-area on WGS 84, as in spatial/engine/base.py. */
export function projection([lng0, lat0]) {
  const E2 = 0.0066943799901413165
  const e = Math.sqrt(E2)
  const rad = Math.PI / 180
  const q = (sin) => (1 - E2) * (sin / (1 - E2 * sin * sin) - Math.log((1 - e * sin) / (1 + e * sin)) / (2 * e))
  const qp = q(1)
  const radius = 6378137 * Math.sqrt(qp / 2)
  const s = Math.sin(lat0 * rad)
  const sin0 = q(s) / qp
  const cos0 = Math.sqrt(1 - sin0 * sin0)
  const d = (6378137 * Math.cos(lat0 * rad)) / Math.sqrt(1 - E2 * s * s) / (radius * cos0)
  /** The parts of a longitude or latitude that a whole column or row of pixels shares. */
  const column = (lng) => [Math.cos((lng - lng0) * rad), Math.sin((lng - lng0) * rad)]
  const row = (lat) => { const sin = q(Math.sin(lat * rad)) / qp; return [sin, Math.sqrt(Math.max(0, 1 - sin * sin))] }
  const metresOf = ([cosT, sinT], [sin, cos]) => {
    const b = radius * Math.sqrt(2 / (1 + sin0 * sin + cos0 * cos * cosT))
    return [b * d * cos * sinT, (b / d) * (cos0 * sin - sin0 * cos * cosT)]
  }
  return { column, row, metresOf, forward: (lng, lat) => metresOf(column(lng), row(lat)) }
}

/** Value of the cell at a place in metres; null outside and in empty cells. */
export function cellAt({ x0, y0, cell, nx, ny, shown }, x, y) {
  const [i, j] = [Math.floor((x - x0) / cell), Math.floor((y - y0) / cell)]
  return i < 0 || j < 0 || i >= nx || j >= ny ? null : shown[j * nx + i]
}

/** West, south, east, north around all sites, with room for one site alone. */
export function boxOfSites(inputs) {
  const [lngs, lats] = [inputs.map((s) => s.lng), inputs.map((s) => s.lat)]
  const room = 0.002
  return [Math.min(...lngs) - room, Math.min(...lats) - room, Math.max(...lngs) + room, Math.max(...lats) + room]
}

/** All days with a sample, the oldest first. */
export const daysOf = (inputs) => [...new Set(inputs.flatMap((s) => s.series.map(([date]) => date)))].sort()

export const periodOf = (data, p) => (data.found.dates ? [...new Set(data.found.dates)].map((d) => fmtDay(d, p)).join(' to ') : '–')

export function methodName(kind, { settings, result }) {
  if (kind === 'hotspots') return settings.statistic === 'gi' ? 'Getis-Ord Gi*' : "Local Moran's I"
  if (result?.method) return result.method === 'kriging' ? `Ordinary kriging, ${settings.kriging.model} variogram${result.log ? ', logarithm' : ''}` : `IDW, power ${settings.idw.power}${result.log ? ', logarithm' : ''}`
  if (kind === 'heatmap') return `Quartic kernel, radius ${settings.radius} m`
  if (kind === 'buffers') return `Rings to ${settings.rings.at(-1)} m, ${settings.merged ? 'merged' : 'separate'}`
  if (kind === 'distance') return 'Straight lines to the nearest shape'
  return 'Measured values in classes'
}

/** p-value as papers write it. */
export const fmtP = (value, p) => (value === null || value === undefined ? '–' : value < 0.001 ? '< 0.001' : fmtNumber(Number(value.toFixed(3)), p))

/** Moran's I in one plain sentence. */
export function moranText(moran) {
  if (moran.p >= 0.05) return 'No clear pattern: the values could be spread like this by chance.'
  return moran.i > moran.expected ? 'Similar values lie close to each other more often than by chance.' : 'Neighbouring sites differ from each other more often than by chance.'
}
