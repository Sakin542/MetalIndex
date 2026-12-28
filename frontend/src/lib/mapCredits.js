import L from 'leaflet'

/**
 * The credits of a map, closed until its ⓘ button is pressed. The licenses of the map data require them: keep the button.
 * The OpenStreetMap guideline asks for five readable seconds first (osmfoundation.org/wiki/Licence/Attribution_Guidelines);
 * the owner of the project decided against that.
 */
export function addCredits(map) {
  const credits = L.control.attribution({ position: 'bottomright', prefix: false }).addTo(map)
  const text = credits.getContainer()
  const button = L.DomUtil.create('button', 'map-credits')
  Object.assign(button, { type: 'button', title: 'Map credits', textContent: 'i' })
  button.setAttribute('aria-label', 'Map credits')
  const show = (open) => {
    text.hidden = !open
    button.setAttribute('aria-expanded', String(open))
  }
  const control = L.control({ position: 'bottomright' })
  control.onAdd = () => button
  control.addTo(map)
  L.DomEvent.disableClickPropagation(button)
  show(false)
  button.addEventListener('click', () => show(text.hidden))
  return credits
}
