// Labels and choices of sampling sites. The API has the same lists (backend: App\Enums\SiteType and others).
import { humanize } from './access.js'

const list = (values, labels = {}) => values.split(' ').map((v) => [v, labels[v] ?? humanize(v)])

const SOIL = { agricultural_field: 'Agricultural soil', industrial_area: 'Industrial soil', urban_area: 'Urban soil', roadside: 'Roadside soil', landfill: 'Landfill soil' }
/** Group -> [value, label] */
export const TYPE_GROUPS = [
  ['Surface water', list('river canal lake pond wetland coastal')],
  ['Groundwater', list('tube_well dug_well')],
  ['Soil', Object.entries(SOIL)],
  ['Sediment', [['riverbed', 'Riverbed sediment'], ['lakebed', 'Lakebed sediment']]],
  ['Other', [['other', 'Other']]],
]
export const SITE_TYPES = TYPE_GROUPS.flatMap(([, types]) => types)
const groupOf = (type) => TYPE_GROUPS.find(([, types]) => types.some(([value]) => value === type))?.[0]

export const SITE_STATUS = list('planned active inactive proposed archived')
export const PURPOSES = [['impact', 'Impact'], ['upstream', 'Upstream'], ['downstream', 'Downstream'], ['background', 'Background or control'], ['reference', 'Reference']]
export const ENVIRONMENTS = list('water soil sediment other')
export const SOURCES = [['gps', 'GPS device'], ['phone', 'This phone or computer'], ['map', 'Chosen on the map'], ['imported', 'Imported'], ['manual', 'Typed in']]
export const SURFACES = [['ground', 'Ground surface'], ['water', 'Water surface'], ['bed', 'Bed surface']]
export const PHOTO_DIRECTIONS = [['north', 'North'], ['south', 'South'], ['east', 'East'], ['west', 'West'], ['close_up', 'Close-up']]
export const NOTE_CATEGORIES = list('general access safety pollution_source weather observation')
export const LAND_USE = ['Agriculture', 'Industry', 'Residential', 'Commercial', 'Mining', 'Forest', 'Wetland', 'River and floodplain', 'Coast', 'Waste disposal', 'Mixed']

const DIRECTIONS = list('north north_east east south_east south south_west west north_west', { north_east: 'North-east', south_east: 'South-east', south_west: 'South-west', north_west: 'North-west' })
const FLOW = [
  { key: 'water_name', label: 'Name of the water', hint: 'For example: Buriganga.' }, { key: 'flow_direction', label: 'Flow direction', options: DIRECTIONS },
  { key: 'distance_from_source_km', label: 'Distance from the source', unit: 'km' },
]
const WELL = [
  { key: 'total_depth_m', label: 'Total depth of the well', unit: 'm' }, { key: 'well_use', label: 'Use of the well', options: list('drinking domestic irrigation industrial monitoring not_used other') },
  { key: 'owner_type', label: 'Owner', options: list('private government community institution company other') }, { key: 'installation_year', label: 'Installation year', whole: true },
]
const GROUND = [
  { key: 'crop', label: 'Crop' },
  { key: 'soil_texture', label: 'Soil texture', options: list('sand loamy_sand sandy_loam loam silt_loam silt sandy_clay_loam clay_loam silty_clay_loam sandy_clay silty_clay clay') },
]
export const DETAIL_FIELDS = [...FLOW, ...WELL, ...GROUND]

/** The uploaded cover of a site for a list or a map: { url, alt }, or null. */
export const coverOf = (site) => (site.cover ? { url: `/sites/${site.id}/photos/${site.cover.id}/image?size=thumb`, alt: site.cover.caption || `Photo of ${site.site_name}` } : null)

/** The extra fields of a type. */
export const detailsOf = (type) => (['river', 'canal'].includes(type) ? FLOW : groupOf(type) === 'Groundwater' ? WELL : groupOf(type) === 'Soil' ? GROUND : [])

/** Filled fields that a site would lose with another type. */
export function lostFields({ type_description: description, details }, type) {
  const keep = detailsOf(type).map((f) => f.key)
  const filled = Object.keys(details).filter((key) => details[key] !== '' && details[key] != null)
  return [...filled.filter((key) => !keep.includes(key)), ...(type !== 'other' && description ? ['type_description'] : [])]
}

/** The surface people measure from at this kind of site. */
export const surfaceOf = (type) => ({ 'Surface water': 'water', Groundwater: 'water', Sediment: 'bed' })[groupOf(type)] ?? 'ground'

export const TYPE_COLORS = [['Surface water', '#1d6fa8'], ['Groundwater', '#6a3fb0'], ['Soil', '#a05a1c'], ['Sediment', '#4a862c'], ['Other', '#5f6f76']]
export const colorOfType = (type) => TYPE_COLORS.find(([group]) => group === groupOf(type))?.[1]

/** Warn about a position worse than this. */
export const POOR_M = 20
