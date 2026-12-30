// Pictures of the phone, made ready to be stored and sent. Nothing leaves the phone here.
import { sha256 } from './record.js'

const LONGEST = 2400 // enough to read a label
const THUMB = 320
const HEIC = /^image\/hei[cf]/

const isApple = () => /iPhone|iPad|Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 0
/** Safari turns HEIC into JPEG by itself when only JPEG is accepted. */
export const accepted = () => (isApple() ? 'image/jpeg' : 'image/jpeg,image/png,image/webp,image/heic,image/heif')

/** Taken from the picture before it is drawn again, because drawing removes it. "2026:06:15 14:05:00" and the offset, if the camera wrote one */
export function takenAt(bytes) {
  const view = new DataView(bytes)
  if (view.byteLength < 4 || view.getUint16(0) !== 0xffd8) return null
  for (let at = 2; at + 10 < view.byteLength;) {
    const [marker, size] = [view.getUint16(at), view.getUint16(at + 2)]
    if ((marker & 0xff00) !== 0xff00) return null
    if (marker === 0xffe1 && view.getUint32(at + 4) === 0x45786966) return exifTime(new DataView(bytes, at + 10, Math.min(size - 8, view.byteLength - at - 10)))
    at += 2 + size
  }
  return null
}
function exifTime(tiff) {
  try {
    const small = tiff.getUint16(0) === 0x4949
    const [short, long] = [(o) => tiff.getUint16(o, small), (o) => tiff.getUint32(o, small)]
    const find = (start, tag) => {
      for (let i = 0; i < short(start); i++) if (short(start + 2 + i * 12) === tag) return start + 2 + i * 12
      return null
    }
    const pointer = find(long(4), 0x8769)
    if (pointer === null) return null
    const exif = long(pointer + 8)
    const read = (tag, length) => {
      const entry = find(exif, tag)
      return entry === null ? null : String.fromCharCode(...new Uint8Array(tiff.buffer, tiff.byteOffset + long(entry + 8), length))
    }
    const time = /^(\d{4}):(\d\d):(\d\d) (\d\d:\d\d:\d\d)$/.exec(read(0x9003, 19) ?? '')
    if (!time) return null
    const zone = /^[+-]\d\d:\d\d$/.exec(read(0x9011, 6) ?? '')?.[0] ?? ''
    // Without an offset it is the time of this phone.
    const at = new Date(`${time[1]}-${time[2]}-${time[3]}T${time[4]}${zone}`)
    return Number.isNaN(at.getTime()) || at.getTime() > Date.now() ? null : at.toISOString().replace(/\.\d+Z$/, 'Z')
  } catch {
    return null
  }
}

async function draw(bitmap, longest, quality) {
  const scale = Math.min(1, longest / Math.max(bitmap.width, bitmap.height))
  const canvas = document.createElement('canvas')
  canvas.width = Math.round(bitmap.width * scale)
  canvas.height = Math.round(bitmap.height * scale)
  canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height)
  const blob = await new Promise((resolve) => { canvas.toBlob(resolve, 'image/jpeg', quality) })
  canvas.width = 0 // Safari keeps the memory of canvases for long
  return blob.arrayBuffer()
}

/** A file of the camera or the gallery → { bytes, thumb, type, size, sha256, name, taken }. Upright, smaller, and without what the camera wrote into it. */
export async function preparePhoto(file) {
  let source = file
  const taken = takenAt(await file.arrayBuffer())
  if (HEIC.test(file.type) || /\.hei[cf]$/i.test(file.name)) {
    try {
      const { heicTo } = await import('heic-to/csp')
      source = await heicTo({ blob: file, type: 'image/jpeg', quality: 0.92 })
    } catch {
      throw new Error(navigator.onLine ? 'This HEIC picture could not be read. Take the photo here instead.' : 'HEIC pictures from the gallery need a connection the first time. Take the photo here instead.')
    }
  }
  let bitmap
  try {
    bitmap = await createImageBitmap(source, { imageOrientation: 'from-image' })
  } catch {
    throw new Error('This file is not a picture that can be read. Choose a JPEG, PNG, WebP or HEIC file.')
  }
  const bytes = await draw(bitmap, LONGEST, 0.86)
  const thumb = await draw(bitmap, THUMB, 0.75)
  bitmap.close()
  return { bytes, thumb, type: 'image/jpeg', size: bytes.byteLength, sha256: await sha256(bytes), name: file.name.replace(/\.[^.]*$/, '').slice(0, 180) + '.jpg', taken }
}
