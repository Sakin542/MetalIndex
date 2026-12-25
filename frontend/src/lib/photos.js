import { api } from './api.js'

// Profile photos are private, so the browser may not cache them. They are kept
// in memory until the user signs out. The URL changes with every new photo.
const photos = new Map()

/** Object URL of a photo, or null if it cannot be loaded. */
export function loadPhoto(url) {
  if (!photos.has(url)) {
    photos.set(
      url,
      api
        .get(url, { responseType: 'blob' })
        .then(({ data }) => URL.createObjectURL(data))
        .catch(() => {
          photos.delete(url) // try again next time
          return null
        }),
    )
  }
  return photos.get(url)
}

export function clearPhotos() {
  for (const photo of photos.values()) photo.then((src) => src && URL.revokeObjectURL(src))
  photos.clear()
}
