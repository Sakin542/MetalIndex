// The newest satellite photos of a place: Sentinel-2 and Landsat at 30 m, a few days old, free and without
// a key from NASA GIBS. A satellite passes every few days, so the days with a photo have to be looked up.
const LAYERS = ['HLS_S30_Nadir_BRDF_Adjusted_Reflectance', 'HLS_L30_Nadir_BRDF_Adjusted_Reflectance']
const EMPTY = 1000 // bytes; the transparent tile of a place without a photo has about 330
const AT_ONCE = 5 // days
export const ZOOM = 12 // the sharpest there is
export const MAX_DAYS = 30
export const CREDIT = 'Imagery: NASA EOSDIS GIBS, HLS (Landsat, Copernicus Sentinel-2)'

/** Days are UTC, as in the archive. */
export const dayBefore = (days) => new Date(Date.now() - days * 86400000).toISOString().slice(0, 10)

export const pictureUrls = (day) => LAYERS.map((layer) => `https://gibs.earthdata.nasa.gov/wmts/epsg3857/best/${layer}/default/${day}/GoogleMapsCompatible_Level${ZOOM}/{z}/{y}/{x}.png`)

async function hasPicture(day, { x, y }) {
  const sizes = await Promise.all(pictureUrls(day).map(async (url) => {
    const response = await fetch(url.replace('{z}', ZOOM).replace('{y}', y).replace('{x}', x))
    return response.ok ? (await response.blob()).size : 0
  }))
  return sizes.some((size) => size > EMPTY)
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
