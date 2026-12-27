// Photos that show an example of a site TYPE. They are never photos of a registered site,
// so they stay in the frontend: the API, covers, counts, exports and reports do not know them.
import credits from '../assets/site-types/credits.json'

const files = import.meta.glob('../assets/site-types/*.jpg', { eager: true, query: '?url', import: 'default' })
export const CREDITS = credits.map((credit) => ({ ...credit, src: files[`../assets/site-types/${credit.file}`] }))

/** Type in MetalIndex -> [group, label] in credits.json, and the name in "Example of …". Other has no photo. */
const PHOTO_OF = {
  river: ['Surface Water', 'River', 'a river'],
  canal: ['Surface Water', 'Canal', 'a canal'],
  lake: ['Surface Water', 'Lake', 'a lake'],
  pond: ['Surface Water', 'Pond', 'a pond'],
  wetland: ['Surface Water', 'Wetland', 'a wetland'],
  coastal: ['Surface Water', 'Coastal', 'a coastal area'],
  tube_well: ['Groundwater', 'Tube Well', 'a tube well'],
  dug_well: ['Groundwater', 'Dug Well', 'a dug well'],
  agricultural_field: ['Soil', 'Agricultural', 'agricultural soil'],
  industrial_area: ['Soil', 'Industrial', 'industrial soil'],
  urban_area: ['Soil', 'Urban', 'urban soil'],
  roadside: ['Soil', 'Roadside', 'roadside soil'],
  landfill: ['Soil', 'Landfill', 'landfill soil'],
  riverbed: ['Sediment', 'Riverbed', 'riverbed sediment'],
  lakebed: ['Sediment', 'Lakebed', 'lakebed sediment'],
}

/** The credit entry with src and name, or null for a type without a photo. */
export function examplePhotoOf(type) {
  const [group, label, name] = PHOTO_OF[type] ?? []
  const photo = CREDITS.find((c) => c.group === group && c.label === label)
  return photo ? { ...photo, name } : null
}
