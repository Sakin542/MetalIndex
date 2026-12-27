import L from 'leaflet'
import districts from '../../data/geo/districts.json'
import divisions from '../../data/geo/divisions.json'
import rivers from '../../data/geo/rivers.json'
import { OSM } from '../../lib/mapBases.js'

// Borders: BBS / OCHA through geoBoundaries. Rivers come from OpenStreetMap.
const BORDER_CREDIT = 'Borders: <a href="https://www.geoboundaries.org" target="_blank" rel="noreferrer">geoBoundaries</a>, BBS, OCHA (CC BY 3.0 IGO)'

/**
 * Draws the chosen layers ({ districts, divisions, rivers }) above the pictures and below everything else; returns the way to remove them.
 * light: colours for satellite photos. highlight(): whether a district reacts to the pointer now.
 */
export function drawBorders(map, layers, light, highlight = () => true) {
  if (!map.getPane('borders')) map.createPane('borders').style.zIndex = 390
  const options = { pane: 'borders' }
  const drawn = [
    layers.districts && L.geoJSON(districts, {
      ...options,
      attribution: BORDER_CREDIT,
      style: { color: light ? '#d9f2c4' : '#3b7023', weight: 1, opacity: 0.75, dashArray: '4 3', fillColor: '#4c9a3f', fillOpacity: 0.02 },
      onEachFeature: (f, shape) => {
        shape.bindTooltip(f.properties.name, { sticky: true })
        shape.on('mouseover', () => { if (highlight()) shape.setStyle({ fillOpacity: 0.14 }) })
        shape.on('mouseout', () => shape.setStyle({ fillOpacity: 0.02 }))
      },
    }),
    layers.divisions && L.geoJSON(divisions, { ...options, attribution: BORDER_CREDIT, interactive: false, style: { color: light ? '#ffffff' : '#0f3445', weight: 2, opacity: 0.8, fill: false } }),
    layers.rivers && L.geoJSON(rivers, {
      ...options,
      attribution: OSM,
      style: { color: light ? '#5cc8f5' : '#1a68c0', weight: 3, opacity: 0.85 },
      onEachFeature: (f, line) => line.bindTooltip(`${f.properties.name} River`, { sticky: true }),
    }),
  ].filter(Boolean)
  drawn.forEach((layer) => layer.addTo(map))
  return () => drawn.forEach((layer) => layer.remove())
}
