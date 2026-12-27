import { useEffect, useRef, useState } from 'react'
import L from 'leaflet'
import { ChevronLeft, ChevronRight, Loader2 } from 'lucide-react'
import { CREDIT, daysAgo, findPicture, MAX_DAYS, pictureUrls, ZOOM } from '../../lib/recentPictures.js'
import { fmtDay } from '../../lib/research.js'

const tileAt = (map, zoom) => map.project(map.getCenter(), zoom).divideBy(256).floor()
const STEP = 'grid h-9 w-9 place-items-center rounded-md transition hover:bg-ink/8 disabled:opacity-35'

/** The newest satellite photo of the middle of the map, on the map, with its day and the way to other days. */
export default function LatestPhoto({ map, className = '' }) {
  const [tile, setTile] = useState(() => tileAt(map, ZOOM))
  const place = useRef(tile)
  place.current = tile
  const [wide, setWide] = useState(() => map.getZoom() < 9) // more than one pass
  const [days, setDays] = useState([]) // with a photo, newest first
  const [at, setAt] = useState(0)
  const [state, setState] = useState('loading') // loading, ready, end (nothing older), failed

  // One pass photographs a wide strip, so another day is only needed after a long way (tile of zoom 8: 150 km).
  useEffect(() => {
    let area = tileAt(map, 8)
    const moved = () => {
      setWide(map.getZoom() < 9)
      const now = tileAt(map, 8)
      if (now.equals(area)) return
      area = now
      setTile(tileAt(map, ZOOM))
    }
    map.on('moveend', moved)
    return () => { map.off('moveend', moved) }
  }, [map])

  useEffect(() => {
    let current = true
    setDays([])
    setAt(0)
    setState('loading')
    findPicture(tile).then((day) => {
      if (!current) return
      setDays(day ? [day] : [])
      setState(day ? 'ready' : 'end')
    }, () => current && setState('failed'))
    return () => { current = false }
  }, [tile])

  const day = days[at]
  useEffect(() => {
    if (!day) return undefined
    const layers = pictureUrls(day).map((url) => L.tileLayer(url, { maxZoom: 19, maxNativeZoom: ZOOM, zIndex: 2, attribution: CREDIT }).addTo(map))
    return () => layers.forEach((layer) => layer.remove())
  }, [map, day])

  const older = async () => {
    if (at < days.length - 1) return setAt(at + 1)
    setState('loading')
    try {
      const next = await findPicture(tile, daysAgo(day) + 1)
      if (place.current !== tile) return undefined // the map has moved to another area
      if (next) {
        setDays([...days, next])
        setAt(at + 1)
      }
      setState(next ? 'ready' : 'end')
    } catch {
      if (place.current === tile) setState('failed')
    }
    return undefined
  }
  const text = state === 'loading' ? 'Looking for photos…'
    : state === 'failed' ? 'The photos cannot be loaded now.'
      : !day ? `No photo of this place in the last ${MAX_DAYS} days.`
        : `Photo of ${fmtDay(day)}`

  return (
    <div className={`rounded-lg bg-white text-[12.5px] text-ink shadow-sm ring-1 ring-ink/15 ${className}`}>
      <div className="flex min-h-9 items-center gap-1 px-1">
        {day && <button type="button" aria-label="Older photo" title="Older photo" disabled={state === 'loading' || (state === 'end' && at === days.length - 1)} onClick={older} className={STEP}><ChevronLeft className="h-4 w-4" aria-hidden="true" /></button>}
        <span role="status" className="flex items-center gap-1.5 px-1.5 font-semibold">
          {state === 'loading' && <Loader2 className="h-3.5 w-3.5 animate-spin" aria-hidden="true" />}
          {text}
        </span>
        {day && <button type="button" aria-label="Newer photo" title="Newer photo" disabled={state === 'loading' || at === 0} onClick={() => setAt(at - 1)} className={STEP}><ChevronRight className="h-4 w-4" aria-hidden="true" /></button>}
      </div>
      {day && wide && <p className="px-2.5 pb-1.5">One day covers only a part of the country. Zoom in to a place.</p>}
      {day && state === 'end' && at === days.length - 1 && <p className="px-2.5 pb-1.5">No older photo in the last {MAX_DAYS} days.</p>}
    </div>
  )
}
