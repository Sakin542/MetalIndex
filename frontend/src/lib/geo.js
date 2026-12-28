// Calculations and formatting for the map page. Points are { lat, lng } in WGS 84 degrees.

const EARTH_KM = 6371.0088 // mean radius
const rad = (deg) => (deg * Math.PI) / 180

function legKm(a, b) {
  const h = Math.sin(rad(b.lat - a.lat) / 2) ** 2 + Math.cos(rad(a.lat)) * Math.cos(rad(b.lat)) * Math.sin(rad(b.lng - a.lng) / 2) ** 2
  return 2 * EARTH_KM * Math.asin(Math.sqrt(h))
}

/** Length of the line through the points. */
export const distanceKm = (points) => points.slice(1).reduce((sum, p, i) => sum + legKm(points[i], p), 0)

/** Area inside the points on a sphere (Chamberlain & Duquette 2007). */
export function areaKm2(points) {
  if (points.length < 3) return 0
  const sum = points.reduce((total, a, i) => {
    const b = points[(i + 1) % points.length]
    return total + rad(b.lng - a.lng) * (2 + Math.sin(rad(a.lat)) + Math.sin(rad(b.lat)))
  }, 0)
  return Math.abs((sum * EARTH_KM ** 2) / 2)
}

// Even-odd rule over every ring, so holes and separate parts (islands) work.
export function contains({ type, coordinates }, { lat, lng }) {
  const rings = type === 'MultiPolygon' ? coordinates.flat() : coordinates
  let inside = false
  for (const ring of rings) {
    for (let i = 0, j = ring.length - 1; i < ring.length; j = i, i += 1) {
      const [xi, yi] = ring[i]
      const [xj, yj] = ring[j]
      if (yi > lat !== yj > lat && lng < ((xj - xi) * (lat - yi)) / (yj - yi) + xi) inside = !inside
    }
  }
  return inside
}

/** Name of the GeoJSON feature the point lies in, or null. */
export const placeName = (features, point) => features.find((f) => contains(f.geometry, point))?.properties.name ?? null

const number = (value, digits) => value.toLocaleString('en-US', { maximumFractionDigits: digits })

export const formatDistance = (km) => (km < 1 ? `${number(km * 1000, 0)} m` : `${number(km, 2)} km`)
export const formatArea = (km2) => (km2 < 1 ? `${number(km2 * 100, 2)} ha` : `${number(km2, 2)} km²`)
export const formatCoords = ({ lat, lng }) => `${lat.toFixed(5)}, ${lng.toFixed(5)}`

/** API decimals ("0.0100000000") without the padding. */
export const formatValue = (value) => number(Number(value), 10)

/**
 * The value a metal is compared with, or null. Water: a drinking-water limit only (never one for
 * irrigation or fish), WHO first, then Bangladesh, then any other. Solid: average shale
 * (Turekian & Wedepohl), then any other natural background.
 */
export function findLimit(limits, medium) {
  const usable = limits.filter((l) => l.environmental_medium === medium && Number(l.limit_value) > 0)
  if (medium !== 'water') return usable.find((l) => l.standard.issuing_authority?.startsWith('Turekian')) ?? usable[0] ?? null
  const drinking = usable.filter((l) => l.standard.standard_type === 'drinking_water')
  return drinking.find((l) => l.standard.issuing_authority === 'WHO') ?? drinking.find((l) => l.standard.country === 'BD') ?? drinking[0] ?? null
}

/**
 * Colour classes of a metal. Water: compared with the limit. Soil and sediment: contamination
 * factor C / background with the classes of Håkanson (1980). null when there is no value to compare with.
 */
export function legendFor(limits) {
  const water = findLimit(limits, 'water')
  const solid = findLimit(limits, 'solid')
  const times = (n) => formatValue((Number(solid.limit_value) * n).toPrecision(12))
  return {
    water: water
      ? [
          { label: 'Within the limit', range: `up to ${formatValue(water.limit_value)}`, color: '#4c9a3f' },
          { label: 'Above the limit', range: `over ${formatValue(water.limit_value)}`, color: '#b3261e' },
        ]
      : null,
    solid: solid
      ? [
          { label: 'Low', range: `under ${times(1)}`, color: '#4c9a3f' },
          { label: 'Moderate', range: `${times(1)} – ${times(3)}`, color: '#e8c22e' },
          { label: 'Considerable', range: `${times(3)} – ${times(6)}`, color: '#f2702f' },
          { label: 'Very high', range: `${times(6)} or more`, color: '#b3261e' },
        ]
      : null,
  }
}
