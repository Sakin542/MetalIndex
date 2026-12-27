// Latitudes and longitudes (WGS 84) as people write them. The API reads them by the same rules
// (backend: App\Support\Sites\Coordinate) and decides; here they are read for the map and the hints.
import { placeName } from './geo.js'

export const LIMIT = { latitude: 90, longitude: 180 }
const LETTERS = { latitude: 'NS', longitude: 'EW' }
const PARTS = /^([+-]?)(\d{1,3}(?:\.\d+)?)(?:\s*[°º]\s*|\s+|$)(?:(\d{1,2}(?:\.\d+)?)(?:\s*['′’]\s*|\s+|$))?(?:(\d{1,2}(?:\.\d+)?)\s*(?:"|″|”|'')?)?$/u

/** Decimal degrees with 7 places, or null when it cannot be read. "23.7104167", "23.7 S", 23°42'37.5"N */
export function parseCoordinate(text, axis) {
  const letters = LETTERS[axis]
  const whole = new RegExp(`^([${letters}])?\\s*([^A-Z]+?)\\s*([${letters}])?$`, 'u').exec(String(text ?? '').replace(/[−–]/g, '-').trim().toUpperCase())
  if (!whole || (whole[1] && whole[3])) return null
  const letter = whole[1] ?? whole[3] ?? ''
  const part = PARTS.exec(whole[2])
  if (!part) return null
  const [, sign, degrees, minutes, seconds] = part
  if (sign === '-' && letter) return null
  if (minutes !== undefined && (degrees.includes('.') || Number(minutes) >= 60)) return null
  if (seconds !== undefined && (minutes === undefined || minutes.includes('.') || Number(seconds) >= 60)) return null
  const value = Math.round((Number(degrees) + Number(minutes ?? 0) / 60 + Number(seconds ?? 0) / 3600) * 1e7) / 1e7
  return value && (sign === '-' || letter === 'S' || letter === 'W') ? -value : value
}

/** 23°42'37.50"N */
export function toDms(value, axis) {
  const hundredths = Math.round(Math.abs(value) * 360000)
  const two = (n) => String(n).padStart(2, '0')
  const seconds = (hundredths % 6000) / 100
  return `${Math.floor(hundredths / 360000)}°${two(Math.floor(hundredths / 6000) % 60)}'${seconds.toFixed(2).padStart(5, '0')}"${LETTERS[axis][value < 0 ? 1 : 0]}`
}

/** The point of two texts, or null while one of them is missing, unreadable or out of range. */
export function pointOf(latitude, longitude) {
  const [lat, lng] = [parseCoordinate(latitude, 'latitude'), parseCoordinate(longitude, 'longitude')]
  return lat === null || lng === null || Math.abs(lat) > LIMIT.latitude || Math.abs(lng) > LIMIT.longitude ? null : { lat, lng }
}

/** Division and district in Bangladesh from the borders in the project; the coordinates are not sent anywhere. */
export async function suggestArea(point) {
  if (point.lat < 20 || point.lat > 27 || point.lng < 88 || point.lng > 93) return null
  const { default: districts } = await import('../data/geo/districts.json')
  const district = placeName(districts.features, point)
  return district && { division: districts.features.find((f) => f.properties.name === district).properties.division, district }
}
