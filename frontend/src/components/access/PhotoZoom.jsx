import { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { Loader2, RotateCcw, ZoomIn, ZoomOut } from 'lucide-react'
import { apiError } from '../../lib/api.js'
import { loadPhoto } from '../../lib/photos.js'
import { BTN, BTN_GHOST, ICON_BTN, Modal } from '../dashboard/ui.jsx'
import { Avatar, Notice } from './ui.jsx'

const MAX = 5
const START = { zoom: 1, x: 0, y: 0 }

/** x and y: how far the middle of the photo is from the middle of the box, 1 = one box. The photo never leaves the box. */
export function place(size, { zoom, x, y }) {
  const z = Math.min(MAX, Math.max(1, zoom))
  const long = Math.max(size.width, size.height)
  const keep = (side, at) => {
    const room = Math.max(0, ((side / long) * z - 1) / 2)
    return Math.min(room, Math.max(-room, at)) || 0
  }
  return { zoom: z, x: keep(size.width, x), y: keep(size.height, y) }
}

/** What the box shows, as a picture of its own. */
function cut(image, view) {
  const { naturalWidth: width, naturalHeight: height } = image
  const long = Math.max(width, height)
  const side = Math.round(Math.min(1024, Math.max(256, long / view.zoom)))
  const canvas = Object.assign(document.createElement('canvas'), { width: side, height: side })
  const pen = canvas.getContext('2d')
  const [w, h] = [width, height].map((n) => (n / long) * view.zoom * side)
  pen.fillStyle = '#fff'
  pen.fillRect(0, 0, side, side)
  pen.imageSmoothingQuality = 'high'
  pen.drawImage(image, side / 2 + view.x * side - w / 2, side / 2 + view.y * side - h / 2, w, h)
  return new Promise((resolve, reject) => canvas.toBlob((blob) => (blob ? resolve(new File([blob], 'photo.jpg', { type: 'image/jpeg' })) : reject(new Error('empty'))), 'image/jpeg', 0.92))
}

export function PhotoDialog({ name, photoUrl, onUse, onClose }) {
  const box = useRef(null)
  const image = useRef(null)
  const [src, setSrc] = useState(undefined)
  const [size, setSize] = useState({ width: 1, height: 1 })
  const [view, setView] = useState(START)
  const [busy, setBusy] = useState(false)
  const [failure, setFailure] = useState('')
  const change = (next) => setView((v) => place(size, next(v)))
  // Zooming keeps the middle of the box where it is.
  const zoomTo = (to) => change((v) => {
    const zoom = Math.min(MAX, Math.max(1, to(v.zoom)))
    return { zoom, x: (v.x * zoom) / v.zoom, y: (v.y * zoom) / v.zoom }
  })
  const latest = useRef(zoomTo)
  latest.current = zoomTo

  useEffect(() => {
    let current = true
    loadPhoto(photoUrl).then((loaded) => current && setSrc(loaded))
    return () => { current = false }
  }, [photoUrl])

  useEffect(() => {
    const el = box.current
    // React listens passively, and the page would scroll.
    const onWheel = (e) => { e.preventDefault(); latest.current((z) => z * (e.deltaY < 0 ? 1.15 : 1 / 1.15)) }
    el.addEventListener('wheel', onWheel, { passive: false })
    return () => el.removeEventListener('wheel', onWheel)
  }, [])

  const drag = (e) => {
    if (e.buttons !== 1) return
    const side = box.current.clientWidth
    change((v) => ({ ...v, x: v.x + e.movementX / side, y: v.y + e.movementY / side }))
  }
  const onKey = (e) => {
    const step = { ArrowLeft: [0.05, 0], ArrowRight: [-0.05, 0], ArrowUp: [0, 0.05], ArrowDown: [0, -0.05] }[e.key]
    if (step) { e.preventDefault(); change((v) => ({ ...v, x: v.x + step[0], y: v.y + step[1] })) }
    if (e.key === '+' || e.key === '=') zoomTo((z) => z + 0.25)
    if (e.key === '-') zoomTo((z) => z - 0.25)
  }
  const use = async () => {
    setBusy(true)
    setFailure('')
    try {
      await onUse(await cut(image.current, view))
      onClose()
    } catch (err) {
      setFailure(err.response || err.request ? apiError(err).message : 'The photo could not be saved. Try again.')
      setBusy(false)
    }
  }

  const long = Math.max(size.width, size.height)
  const percent = Math.round(view.zoom * 100)
  return (
    <Modal
      title={`Photo of ${name}`}
      onClose={busy ? () => {} : onClose}
      footer={
        <>
          <button type="button" className={BTN_GHOST} onClick={onClose} disabled={busy}>Close</button>
          {onUse && (
            <button type="button" className={`${BTN} disabled:opacity-50`} onClick={use} disabled={busy || !src || view.zoom === 1}>
              {busy && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} Save this view
            </button>
          )}
        </>
      }
    >
      <div
        ref={box}
        tabIndex={0}
        role="group"
        aria-label="Photo. Zoom with plus and minus, move with the arrow keys."
        onKeyDown={onKey}
        onPointerDown={(e) => e.currentTarget.setPointerCapture?.(e.pointerId)}
        onPointerMove={drag}
        className={`relative mx-auto grid aspect-square w-[min(100%,58vh)] touch-none select-none place-items-center overflow-hidden rounded-xl bg-ink/6 focus-visible:outline-2 focus-visible:outline-leaf-600 ${view.zoom > 1 ? 'cursor-grab active:cursor-grabbing' : ''}`}
      >
        {src === undefined && <Loader2 className="h-6 w-6 animate-spin text-ink/50" aria-hidden="true" />}
        {src === null && <p role="alert" className="text-[13px] text-red-700">The photo could not be loaded.</p>}
        {src && (
          <img
            ref={image}
            src={src}
            alt={`Photo of ${name}`}
            draggable={false}
            onLoad={(e) => setSize({ width: e.target.naturalWidth || 1, height: e.target.naturalHeight || 1 })}
            className="absolute max-w-none -translate-x-1/2 -translate-y-1/2"
            style={{ width: `${(size.width / long) * view.zoom * 100}%`, height: `${(size.height / long) * view.zoom * 100}%`, left: `${50 + view.x * 100}%`, top: `${50 + view.y * 100}%` }}
          />
        )}
      </div>
      <div className="mt-3 flex items-center gap-2">
        <button type="button" className={`${ICON_BTN} shrink-0 disabled:opacity-40`} aria-label="Zoom out" disabled={!src || view.zoom <= 1} onClick={() => zoomTo((z) => z - 0.25)}><ZoomOut className="h-4 w-4" aria-hidden="true" /></button>
        <input type="range" aria-label="Zoom" aria-valuetext={`${percent}%`} min={1} max={MAX} step={0.05} value={view.zoom} disabled={!src} onChange={(e) => { const z = Number(e.target.value); zoomTo(() => z) }} className="min-w-0 flex-1 accent-leaf-600" />
        <button type="button" className={`${ICON_BTN} shrink-0 disabled:opacity-40`} aria-label="Zoom in" disabled={!src || view.zoom >= MAX} onClick={() => zoomTo((z) => z + 0.25)}><ZoomIn className="h-4 w-4" aria-hidden="true" /></button>
        <span role="status" className="w-11 text-right text-[12.5px] tabular-nums text-ink/70">{percent}%</span>
        <button type="button" className={`${ICON_BTN} shrink-0 disabled:opacity-40`} aria-label="Show the whole photo" disabled={!src || view.zoom === 1} onClick={() => setView(START)}><RotateCcw className="h-4 w-4" aria-hidden="true" /></button>
      </div>
      {onUse && <p className="mt-2 text-[12px] text-ink/60">To make your face larger, zoom in, drag the photo and save the view. It replaces the current photo.</p>}
      <Notice className="mt-3">{failure}</Notice>
    </Modal>
  )
}

/** An avatar that opens large, with zoom. With onUse(file) the person can save the part they see. */
export default function PhotoZoom({ name, photoUrl, className, onUse, small = false }) {
  const [open, setOpen] = useState(false)
  if (!photoUrl) return <Avatar name={name} className={className} />
  return (
    <>
      <button type="button" onClick={() => setOpen(true)} aria-label={`Open the photo of ${name}`} title="Open and zoom" className="group relative shrink-0 cursor-zoom-in rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-leaf-600">
        <Avatar name={name} photoUrl={photoUrl} className={className} />
        <span aria-hidden="true" className={`absolute bottom-0 right-0 grid place-items-center rounded-full border border-ink/15 bg-white text-ink shadow-sm group-hover:bg-mint ${small ? 'h-4.5 w-4.5' : 'h-7 w-7'}`}><ZoomIn className={small ? 'h-3 w-3' : 'h-4 w-4'} /></span>
      </button>
      {/* On the body: the blurred top bar would keep a fixed window inside itself. */}
      {open && createPortal(<PhotoDialog name={name} photoUrl={photoUrl} onUse={onUse} onClose={() => setOpen(false)} />, document.body)}
    </>
  )
}
