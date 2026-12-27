// The background pictures every map can choose from.
export const OSM = '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noreferrer">OpenStreetMap</a> contributors'
const STREET = { label: 'Street', url: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', native: 19, credit: OSM }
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
