import { loadPhoto } from '../../lib/photos.js'

/** Popup of a point. The size is fixed, so the popup does not move when the private picture arrives. html: escaped. */
export const popupOf = (html, photo) => () => {
  const box = document.createElement('div')
  box.innerHTML = html
  if (photo === undefined) return box
  const picture = document.createElement(photo ? 'img' : 'span')
  picture.className = 'mt-2 grid h-24 w-40 place-items-center rounded-md bg-ink/6 object-cover text-[12px] text-ink/70'
  if (photo) {
    picture.alt = photo.alt
    loadPhoto(photo.url).then((src) => { if (src) picture.src = src })
  } else picture.textContent = 'No photo'
  box.append(picture)
  return box
}
