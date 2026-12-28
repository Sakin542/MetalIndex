import { useState } from 'react'
import { ArrowDown, ArrowUp, Info, Loader2, Maximize2, X } from 'lucide-react'
import { useDebouncedInput } from '../../hooks/useListParams.js'
import { CATEGORIES, isHidden, OVERLAY_STYLE, OVERLAYS } from '../../lib/gis.js'
import { Modal } from '../dashboard/ui.jsx'
import { StylePicker, TITLE } from '../map/controls.jsx'
import { Details } from '../research/fields.jsx'
import { GIS_BASES } from '../../lib/mapBases.js'

const TOOL = 'grid h-7 w-7 shrink-0 place-items-center rounded-md text-ink/70 transition hover:bg-mint hover:text-ink disabled:opacity-35'
const CHECK = 'h-4 w-4 shrink-0 accent-leaf-600'

export function Swatch({ color, line }) {
  return <span aria-hidden="true" className={`w-4 shrink-0 rounded-sm ${line ? 'h-0.75' : 'h-3 ring-1 ring-ink/20'}`} style={{ background: color }} />
}
const isLine = (layer) => layer.geometry_type === 'line' || layer.category === 'boundaries'

export function LayerLegend({ layer }) {
  const classes = layer.style?.classes ?? []
  if (!classes.length) return null
  return <ul className="grid grid-cols-2 gap-x-3 gap-y-0.5 text-[11.5px] text-ink/80">{classes.map((c) => <li key={c.key} className="flex items-center gap-1.5"><Swatch color={c.color} line={isLine(layer)} /> {c.label}</li>)}</ul>
}

const link = (url, text) => (url ? <a href={url} target="_blank" rel="noreferrer" className="text-[#0b7a86] underline wrap-anywhere">{text}</a> : text)

/** Everything that is known about where a layer comes from. */
export function LayerFacts({ layer }) {
  return (
    <Details
      rows={[
        ['Source', layer.source && link(layer.source_url, layer.source), true], ['License', layer.license && link(layer.license_url, layer.license)], ['Credit', layer.attribution], ['Date of the data', layer.data_date], ['Read in', layer.imported_at?.slice(0, 10)],
        ['Resolution or scale', layer.resolution, true], ['Limits', layer.limitations, true], ['Shapes', layer.features_count?.toLocaleString('en-US')], ['Version', layer.version_number && String(layer.version_number)],
        ['Shown from zoom', String(layer.min_zoom)], ['Project', layer.project?.name], ['Uploaded by', layer.owner],
      ]}
    />
  )
}

function Opacity({ layer, value, onChange }) {
  const [percent, setPercent] = useDebouncedInput(String(Math.round(value * 100)), (text) => onChange(Number(text) / 100), 150)
  return (
    <label className="flex items-center gap-2 text-[11.5px] text-ink/75">
      Opacity <input type="range" min="10" max="100" step="5" aria-label={`Opacity of ${layer.name}`} value={percent} onChange={(e) => setPercent(e.target.value)} className="min-w-0 flex-1 accent-leaf-600" /> <span className="w-9 text-right tabular-nums">{percent}%</span>
    </label>
  )
}

/** shown: [{ layer, opacity }], the top one first. */
export default function LayersPanel({ base, onBase, layers, shown, onShown, overlays, onOverlays, hasPlans, zoom, states, onZoomTo }) {
  const [facts, setFacts] = useState(null)
  const has = (id) => shown.some((s) => s.layer.id === id)
  const toggle = (layer) => onShown(has(layer.id) ? shown.filter((s) => s.layer.id !== layer.id) : [{ layer, opacity: layer.kind === 'raster' ? 0.6 : 1 }, ...shown])
  const move = (i, by) => {
    const next = [...shown]
    next.splice(i + by, 0, ...next.splice(i, 1))
    onShown(next)
  }
  const groups = CATEGORIES.map(([key, label]) => [key, label, layers.filter((l) => l.category === key)]).filter(([, , rows]) => rows.length)
  return (
    <div className="space-y-5">
      <StylePicker base={base} onChange={onBase} bases={GIS_BASES} />
      <section aria-label="Layers on the map">
        <h3 className={TITLE}>On the map, the top one first</h3>
        {shown.length === 0 && <p className="mt-1.5 text-[12.5px] text-ink/75">No layer is shown. Choose one below.</p>}
        <ol className="mt-2 space-y-2">
          {shown.map(({ layer, opacity }, i) => {
            const state = states[layer.id] ?? {}
            return (
              <li key={layer.id} className="rounded-lg border border-ink/12 bg-white p-2.5">
                <div className="flex items-center gap-1">
                  <span className="min-w-0 flex-1 text-[13px] font-semibold text-ink wrap-anywhere">{layer.name}{layer.status === 'draft' && ' (draft)'}</span>
                  {state.loading && <Loader2 className="h-3.5 w-3.5 animate-spin text-ink/60" aria-label="Loading" />}
                  <button type="button" className={TOOL} aria-label={`Move ${layer.name} up`} disabled={i === 0} onClick={() => move(i, -1)}><ArrowUp className="h-4 w-4" aria-hidden="true" /></button>
                  <button type="button" className={TOOL} aria-label={`Move ${layer.name} down`} disabled={i === shown.length - 1} onClick={() => move(i, 1)}><ArrowDown className="h-4 w-4" aria-hidden="true" /></button>
                  <button type="button" className={TOOL} aria-label={`Zoom to ${layer.name}`} title="Zoom to the layer" disabled={!layer.bounds} onClick={() => onZoomTo(layer.bounds)}><Maximize2 className="h-3.5 w-3.5" aria-hidden="true" /></button>
                  <button type="button" className={TOOL} aria-label={`Hide ${layer.name}`} onClick={() => toggle(layer)}><X className="h-4 w-4" aria-hidden="true" /></button>
                </div>
                <Opacity layer={layer} value={opacity} onChange={(next) => onShown(shown.map((s) => (s.layer.id === layer.id ? { ...s, opacity: next } : s)))} />
                <div className="mt-1.5 space-y-1.5">
                  {isHidden(layer, zoom) ? <p className="text-[12px] font-medium text-[#8a4b08]">{zoom < layer.min_zoom ? 'Zoom in to see this layer.' : 'Zoom out to see this layer.'}</p> : <LayerLegend layer={layer} />}
                  {state.cut && <p className="text-[12px] text-[#8a4b08]">Too many shapes for this view: only the largest are drawn. Zoom in to see all.</p>}
                  {state.error && <p role="alert" className="text-[12px] text-red-700">{state.error}</p>}
                </div>
              </li>
            )
          })}
        </ol>
      </section>
      <fieldset>
        <legend className={TITLE}>From the projects</legend>
        {OVERLAYS.filter(([key]) => key === 'study_areas' || hasPlans).map(([key, label]) => (
          <label key={key} className="mt-1.5 flex cursor-pointer items-center gap-2.5 text-[13px] text-ink">
            <input type="checkbox" className={CHECK} checked={overlays.includes(key)} onChange={() => onOverlays(overlays.includes(key) ? overlays.filter((k) => k !== key) : [...overlays, key])} />
            <span className="flex-1">{label}</span>
            {key === 'points' ? <span aria-hidden="true" className="text-[15px] font-bold leading-none text-[#6a3fb0]">×</span> : <Swatch color={OVERLAY_STYLE[key].color} line />}
          </label>
        ))}
      </fieldset>
      {groups.map(([key, label, rows]) => (
        <fieldset key={key}>
          <legend className={TITLE}>{label}</legend>
          {rows.map((layer) => (
            <div key={layer.id} className="mt-1 flex items-center gap-1">
              <label className="flex min-w-0 flex-1 cursor-pointer items-center gap-2.5 py-0.5 text-[13px] text-ink">
                <input type="checkbox" className={CHECK} checked={has(layer.id)} onChange={() => toggle(layer)} />
                <span className="min-w-0 wrap-anywhere">{layer.name}{layer.status === 'draft' && ' (draft)'}{layer.project && <span className="text-ink/65"> · {layer.project.name}</span>}</span>
              </label>
              <button type="button" className={TOOL} aria-label={`About ${layer.name}`} title="Source, date and license" onClick={() => setFacts(layer)}><Info className="h-4 w-4" aria-hidden="true" /></button>
            </div>
          ))}
        </fieldset>
      ))}
      {layers.length === 0 && <p className="text-[12.5px] text-ink/75">There are no layers yet. A platform administrator imports the shared ones; your team can upload its own.</p>}
      <p className="text-[12px] leading-snug text-ink/70">An industrial area or a road is context. It does not show where a pollution comes from. Click the map to see what lies there.</p>
      {facts && <Modal title={facts.name} onClose={() => setFacts(null)} wide><LayerFacts layer={facts} /><div className="mt-3"><LayerLegend layer={facts} /></div></Modal>}
    </div>
  )
}
