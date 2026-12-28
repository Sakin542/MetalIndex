import { useEffect, useRef, useState } from 'react'
import { ArrowLeftRight, Search } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { api, apiError } from '../../lib/api.js'
import { formatCoords } from '../../lib/geo.js'
import { INPUT } from '../dashboard/ui.jsx'

const ROW = 'w-full px-3 py-1.5 text-left text-[12.5px] text-ink transition hover:bg-mint focus-visible:-outline-offset-2'

function Group({ title, rows, onPick, extra }) {
  if (!rows?.length) return null
  return (
    <section aria-label={title}>
      <h3 className="px-3 pt-2 text-[11px] font-semibold uppercase tracking-wide text-ink/60">{title}</h3>
      <ul>
        {rows.map((row) => (
          <li key={row.id ?? `${row.detail}${row.latitude}`} className="flex items-center">
            <button type="button" className={ROW} onClick={() => onPick(row)}><span className="font-semibold">{row.name}{row.name_bn ? ` (${row.name_bn})` : ''}</span>{row.detail && <span className="block text-ink/70">{row.detail}</span>}</button>
            {extra?.(row)}
          </li>
        ))}
      </ul>
    </section>
  )
}

/**
 * One box for sites, projects, areas, places and coordinates. Own records are found while somebody types; an outside
 * service is asked only with Enter or the button, and gets nothing but the text.
 */
export default function MapSearch({ project, onSite, onPlace, onBounds, onProject, onArea }) {
  const [text, setText] = useState('')
  const [term, setTerm] = useState('')
  const [open, setOpen] = useState(false)
  const [outside, setOutside] = useState(null) // { term, places, credit, error, busy }
  const box = useRef(null)
  const asked = useRef(null)
  const { data, meta, error } = useApi(term ? '/map/search' : null, { q: term, project_id: project }, term, { live: false })

  useEffect(() => {
    const timer = setTimeout(() => setTerm(text.trim().length > 1 ? text.trim() : ''), 300)
    return () => clearTimeout(timer)
  }, [text])
  useEffect(() => () => asked.current?.abort(), [])
  useEffect(() => {
    const close = (e) => { if (!box.current?.contains(e.target)) setOpen(false) }
    document.addEventListener('pointerdown', close)
    return () => document.removeEventListener('pointerdown', close)
  }, [])

  const found = term && data ? data : null
  const mayAskOutside = meta?.outside_search ?? false
  const askOutside = async () => {
    const q = text.trim()
    if (q.length < 2 || !mayAskOutside || found?.coordinates || outside?.busy) return
    asked.current?.abort()
    const controller = new AbortController()
    asked.current = controller
    setOutside({ term: q, busy: true })
    try {
      const { data: body } = await api.get('/map/places', { params: { q }, signal: controller.signal })
      setOutside({ term: q, places: body.data, credit: body.meta?.attribution })
    } catch (err) {
      if (!controller.signal.aborted) setOutside({ term: q, error: apiError(err).message })
    }
  }
  const pick = (action) => (row) => { setOpen(false); action(row) }
  const toPlace = pick((row) => (row.bounds ? onBounds(row.bounds, row) : onPlace({ lat: row.latitude, lng: row.longitude }, row)))
  const answer = outside?.term === text.trim() ? outside : null
  const nothing = found && !found.coordinates && ['sites', 'projects', 'areas', 'places'].every((key) => !found[key].length)
  const point = found?.coordinates
  const other = point?.other
  return (
    <div ref={box} className="relative" onKeyDown={(e) => { if (e.key === 'Escape') setOpen(false) }}>
      <form role="search" className="relative" onSubmit={(e) => { e.preventDefault(); setOpen(true); if (point) { setOpen(false); onPlace({ lat: point.latitude, lng: point.longitude }, { name: 'Coordinates' }) } else askOutside() }}>
        <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink/50" aria-hidden="true" />
        <input type="search" value={text} maxLength={100} onFocus={() => setOpen(true)} onChange={(e) => { setText(e.target.value); setOpen(true) }} placeholder="Site, area, place or coordinates" aria-label="Search the map" className={`${INPUT} pl-9`} />
      </form>
      {open && text.trim().length > 1 && (
        <div className="absolute inset-x-0 top-full z-1200 mt-1 max-h-[min(24rem,55dvh)] overflow-y-auto rounded-lg border border-ink/12 bg-white pb-2 shadow-lg" aria-live="polite">
          {error && <p className="px-3 pt-2 text-[12.5px] text-red-700">{error.message}</p>}
          {point && (
            <section aria-label="Coordinates">
              <h3 className="px-3 pt-2 text-[11px] font-semibold uppercase tracking-wide text-ink/60">Coordinates</h3>
              <button type="button" className={ROW} onClick={() => toPlace({ latitude: point.latitude, longitude: point.longitude, name: 'Coordinates' })}><span className="font-semibold tabular-nums">{formatCoords({ lat: point.latitude, lng: point.longitude })}</span></button>
              {point.warning && <p className="mx-3 mt-1 rounded-md bg-amber-50 px-2.5 py-1.5 text-[12px] text-amber-900">{point.warning}</p>}
              {other && <button type="button" className={`${ROW} mt-1 flex items-center gap-1.5 font-semibold`} onClick={() => toPlace({ latitude: other.latitude, longitude: other.longitude, name: 'Coordinates' })}><ArrowLeftRight className="h-3.5 w-3.5" aria-hidden="true" /> Exchange them: {formatCoords({ lat: other.latitude, lng: other.longitude })}</button>}
            </section>
          )}
          <Group title="Sites" rows={found?.sites} onPick={pick(onSite)} />
          <Group title="Projects" rows={found?.projects} onPick={pick(onProject)} />
          <Group title="Administrative areas" rows={found?.areas} onPick={toPlace} extra={(row) => <button type="button" onClick={() => { setOpen(false); onArea(row.id) }} className="mr-2 shrink-0 rounded-md px-2 py-1 text-[12px] font-semibold text-leaf-700 hover:bg-mint">Only sites here</button>} />
          <Group title="Places" rows={found?.places} onPick={toPlace} />
          <Group title="Other places" rows={answer?.places} onPick={toPlace} />
          {answer?.places && <p className="px-3 pt-1 text-[11.5px] text-ink/70">{answer.places.length === 0 ? 'The outside search found nothing. ' : ''}{answer.credit}</p>}
          {answer?.error && <p className="px-3 pt-2 text-[12.5px] text-red-700">{answer.error}</p>}
          {nothing && !answer?.places?.length && <p className="px-3 pt-2 text-[12.5px] text-ink/75">Nothing found in MetalIndex.</p>}
          {mayAskOutside && !point && !answer?.places && (
            <div className="px-3 pt-2">
              <button type="button" disabled={answer?.busy} onClick={askOutside} className="rounded-md border border-ink/15 px-2.5 py-1.5 text-[12.5px] font-semibold text-ink hover:bg-mint disabled:opacity-60">{answer?.busy ? 'Searching…' : 'Search OpenStreetMap'}</button>
              <p className="mt-1 text-[11.5px] text-ink/70">Only this search text is sent to its service.</p>
            </div>
          )}
        </div>
      )}
    </div>
  )
}
