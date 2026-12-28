// The background pictures every map can choose from.
export const OSM = '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noreferrer">OpenStreetMap</a> contributors'

/** An address from .env counts only when it is a public https one with its credit. */
export function configured(url, credit, more) {
  try {
    const { protocol, hostname } = new URL(url.replace(/[{}]/g, ''))
    const inside = !hostname.includes('.') || /^[\d.]+$/.test(hostname) || /\.(localhost|local|internal|lan|home|test)$/i.test(hostname)
    return protocol === 'https:' && !inside && ['{z}', '{x}', '{y}'].every((part) => url.includes(part)) && credit ? { url, credit, ...more } : null
  } catch {
    return null
  }
}
const env = import.meta.env
// The servers of OpenStreetMap want exactly this address, a visible credit, and no downloads in bulk.
const STREET = {
  label: 'Street', native: 19,
  ...(configured(env.VITE_MAP_STREET_URL ?? '', env.VITE_MAP_STREET_CREDIT, { native: Number(env.VITE_MAP_STREET_MAX_ZOOM) || 19, picture: env.VITE_MAP_STREET_EXPORT === 'true' })
    ?? { url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', credit: OSM, picture: true }),
}
const satellite = configured(env.VITE_MAP_SATELLITE_URL ?? '', env.VITE_MAP_SATELLITE_CREDIT, { label: 'Satellite', native: Number(env.VITE_MAP_SATELLITE_MAX_ZOOM) || 18, picture: env.VITE_MAP_SATELLITE_EXPORT === 'true' })
/** Backgrounds of the project and organization maps. picture: whether the provider allows it in an exported picture. */
export const GIS_BASES = { street: STREET, ...(satellite ? { satellite } : {}), none: { label: 'No background' } }

export const BASES = {
  street: STREET,
  satellite: {
    label: 'Satellite',
    url: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
    native: 18,
    credit: 'Imagery: Esri, Maxar, Earthstar Geographics, GIS User Community',
  },
  latest: { ...STREET, label: 'Latest' }, // under LatestPhoto, whose photos have gaps
  terrain: {
    label: 'Terrain',
    url: 'https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',
    native: 17,
    credit: `${OSM}, SRTM | <a href="https://opentopomap.org" target="_blank" rel="noreferrer">OpenTopoMap</a> (CC-BY-SA)`,
  },
}
