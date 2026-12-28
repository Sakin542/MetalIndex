// The newest satellite photos of a place: Sentinel-2 and Landsat at 30 m, a few days old, free and without
// a key from NASA GIBS. A satellite passes every few days, so the days with a photo have to be looked up.
// Asked by WMS, which answers with an empty picture where there is no photo; the ready tiles answer 404.
export const WMS = 'https://gibs.earthdata.nasa.gov/wms/epsg3857/best/wms.cgi'
const EDGE = 20037508.342789244 // metres from the middle of the world map to its edge
const EMPTY = 200 // bytes; an empty picture of 16 pixels has 75, one with a photo about 800
const AT_ONCE = 5 // days
export const ZOOM = 12 // the sharpest there is
export const MAX_DAYS = 30
export const CREDIT = 'Imagery: NASA EOSDIS GIBS, HLS (Landsat, Copernicus Sentinel-2)'

/** Days are UTC, as in the archive. */
export const dayBefore = (days) => new Date(Date.now() - days * 86400000).toISOString().slice(0, 10)

/** Both satellites in one picture. */
export const pictureOf = (day) => ({ layers: 'HLS_L30_Nadir_BRDF_Adjusted_Reflectance,HLS_S30_Nadir_BRDF_Adjusted_Reflectance', format: 'image/png', transparent: true, time: day })

async function hasPicture(day, { x, y }) {
  const side = (2 * EDGE) / 2 ** ZOOM
  const [west, north] = [x * side - EDGE, EDGE - y * side]
  const query = new URLSearchParams({
    service: 'WMS', request: 'GetMap', version: '1.1.1', styles: '', srs: 'EPSG:3857', width: 16, height: 16,
    bbox: [west, north - side, west + side, north].join(), ...pictureOf(day),
  })
  const response = await fetch(`${WMS}?${query}`)
  return response.ok && (await response.blob()).size > EMPTY
}

/** The first day with a photo of this tile, going back from `from` days ago. NULL: none in the last 30 days. */
export async function findPicture(tile, from = 0) {
  for (let start = from; start <= MAX_DAYS; start += AT_ONCE) {
    const days = Array.from({ length: Math.min(AT_ONCE, MAX_DAYS - start + 1) }, (_, i) => start + i)
    const found = await Promise.all(days.map((d) => hasPicture(dayBefore(d), tile)))
    if (found.includes(true)) return dayBefore(days[found.indexOf(true)])
  }
  return null
}

export const daysAgo = (day) => Math.round((Date.parse(dayBefore(0)) - Date.parse(day)) / 86400000)
