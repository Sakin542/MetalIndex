import { useEffect, useId, useState } from 'react'
import { Info, LocateFixed, Maximize, Minimize, RotateCcw } from 'lucide-react'
import { BASES } from '../../lib/mapBases.js'

export const ALL_LAYERS = { divisions: true, districts: true, rivers: true }
const LAYERS = [['divisions', 'Division borders', '#0f3445'], ['districts', 'District borders', '#4c9a3f'], ['rivers', 'Main rivers', '#1a68c0']]
const ROUND = 'grid h-10 w-10 place-items-center rounded-lg bg-white text-ink shadow-md ring-1 ring-ink/10 transition hover:bg-mint'
export const TITLE = 'text-[11px] font-semibold uppercase tracking-[0.1em] text-ink/65'

/** Below the zoom buttons: the whole area, the place of the person, full screen (of the element in the ref `page`). */
export function MapButtons({ allLabel, onAll, onLocate, page, className = 'flex' }) {
  const [full, setFull] = useState(false)
  useEffect(() => {
    const onChange = () => setFull(!!document.fullscreenElement && document.fullscreenElement === page.current)
    document.addEventListener('fullscreenchange', onChange)
    return () => document.removeEventListener('fullscreenchange', onChange)
  }, [page])
  const Full = full ? Minimize : Maximize
  const fullLabel = full ? 'Leave full screen' : 'Full screen'
  return (
    <div className={`absolute right-2.5 top-21 z-1000 flex-col gap-2 ${className}`}>
      <button type="button" className={ROUND} aria-label={allLabel} title={allLabel} onClick={onAll}><RotateCcw className="h-4 w-4" aria-hidden="true" /></button>
      <button type="button" className={ROUND} aria-label="Go to my location" title="Go to my location" onClick={onLocate}><LocateFixed className="h-4 w-4" aria-hidden="true" /></button>
      {document.fullscreenEnabled && (
        <button type="button" className={ROUND} aria-label={fullLabel} title={fullLabel} onClick={() => (full ? document.exitFullscreen() : page.current.requestFullscreen()).catch(() => {})}><Full className="h-4 w-4" aria-hidden="true" /></button>
      )}
    </div>
  )
}

export function StylePicker({ base, onChange }) {
  const name = useId() // a page can have several maps
  return (
    <fieldset>
      <legend className={TITLE}>Map style</legend>
      <div className="mt-2 grid grid-cols-2 sm:grid-cols-4 gap-1.5">
        {Object.entries(BASES).map(([key, { label }]) => (
          <label key={key} className={`cursor-pointer rounded-lg border px-1 py-2 text-center text-[12.5px] font-medium transition has-focus-visible:ring-4 has-focus-visible:ring-leaf-500/30 ${base === key ? 'border-leaf-600 bg-leaf-600 text-white' : 'border-ink/12 bg-white text-ink hover:bg-mint'}`}>
            <input type="radio" name={name} value={key} checked={base === key} onChange={() => onChange(key)} className="sr-only" /> {label}
          </label>
        ))}
      </div>
    </fieldset>
  )
}

export function LayerPicker({ layers, onChange }) {
  return (
    <fieldset>
      <legend className={TITLE}>Layers</legend>
      {LAYERS.map(([key, label, color]) => (
        <label key={key} className="mt-1.5 flex cursor-pointer items-center gap-2.5 text-[13px] text-ink">
          <input type="checkbox" checked={layers[key]} onChange={(e) => onChange({ ...layers, [key]: e.target.checked })} className="h-4 w-4 accent-leaf-600" />
          <span className="flex-1">{label}</span>
          <span className="h-0.75 w-6 rounded-full" style={{ background: color }} aria-hidden="true" />
        </label>
      ))}
    </fieldset>
  )
}

/** Hides Leaflet's credit line until it is asked for. The data licences require the credits, so the button must stay. */
export function CreditsButton({ open, onChange }) {
  return (
    <button type="button" aria-label="Map credits" title="Map credits" aria-expanded={open} onClick={() => onChange(!open)} className="absolute bottom-1.5 right-2 z-1000 grid h-7 w-7 place-items-center rounded-full bg-white/90 text-ink/70 shadow-sm ring-1 ring-ink/10 transition hover:bg-white hover:text-ink">
      <Info className="h-4 w-4" aria-hidden="true" />
    </button>
  )
}
export const creditsClass = (open) => `[&_.leaflet-control-attribution]:mr-10! ${open ? '' : '[&_.leaflet-control-attribution]:hidden'}`

/** items: [[label, colour, hollow]] */
export function MapLegend({ items }) {
  return (
    <ul className="flex flex-wrap gap-x-4 gap-y-1">
      {items.map(([label, color, hollow]) => (
        <li key={label} className="flex items-center gap-1.5 text-[11.5px] text-ink/70">
          <span className="h-2.5 w-2.5 rounded-full ring-2 ring-white" style={hollow ? { border: `2px solid ${color}` } : { background: color }} />
          {label}
        </li>
      ))}
    </ul>
  )
}
