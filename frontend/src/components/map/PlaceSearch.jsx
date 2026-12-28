import { useEffect, useRef, useState } from 'react'
import { MapPin, Search } from 'lucide-react'
import { api, apiError } from '../../lib/api.js'

/** Asks the API, which asks OpenStreetMap: no search while typing, and one request per second for everybody together. */
export default function PlaceSearch({ onPlace }) {
  const [text, setText] = useState('')
  const [state, setState] = useState({ places: null, busy: false, error: '' })
  const request = useRef(null)
  useEffect(() => () => request.current?.abort(), [])

  const search = async (e) => {
    e.preventDefault()
    if (!text.trim() || state.busy) return
    const controller = new AbortController()
    request.current = controller
    setState({ places: null, busy: true, error: '' })
    try {
      const { data } = await api.get('/map/places', { params: { q: text.trim() }, signal: controller.signal })
      setState({ places: data.data, busy: false, error: '' })
    } catch (err) {
      if (!controller.signal.aborted) setState({ places: null, busy: false, error: apiError(err).message })
    }
  }

  return (
    <div>
      <form onSubmit={search} role="search" className="flex gap-2">
        <input
          type="search"
          aria-label="Search a place in Bangladesh"
          placeholder="Search a place, e.g. Savar"
          value={text}
          onChange={(e) => setText(e.target.value)}
          maxLength={100}
          className="min-w-0 flex-1 rounded-lg border border-ink/15 bg-white px-3 py-2 text-[13px] text-ink outline-none placeholder:text-ink/50 focus:border-leaf-500 focus:ring-4 focus:ring-leaf-500/15"
        />
        <button type="submit" disabled={state.busy} aria-label="Search" className="grid w-10 shrink-0 place-items-center rounded-lg bg-leaf-600 text-white transition hover:bg-leaf-700 disabled:opacity-50">
          <Search className="h-4 w-4" aria-hidden="true" />
        </button>
      </form>
      <p className="mt-1.5 text-[11.5px] text-ink/70">Your text is sent to the search of OpenStreetMap.</p>
      <div aria-live="polite" className="text-[12px] text-ink/75">
        {state.busy && <p className="mt-2">Searching…</p>}
        {state.error && <p className="mt-2 text-red-700">{state.error}</p>}
        {state.places?.length === 0 && <p className="mt-2">No place found in Bangladesh. Check the spelling or try a larger place nearby.</p>}
      </div>
      {state.places?.length > 0 && (
        <ul className="mt-2 divide-y divide-ink/8 rounded-lg border border-ink/10 bg-white">
          {state.places.map((p) => (
            <li key={`${p.detail} ${p.latitude}`}>
              <button
                type="button"
                className="flex w-full items-start gap-2 px-3 py-2 text-left text-[12px] text-ink transition hover:bg-mint"
                onClick={() => {
                  const [west, south, east, north] = p.bounds ?? [p.longitude, p.latitude, p.longitude, p.latitude]
                  setState({ places: null, busy: false, error: '' })
                  setText('')
                  onPlace({ point: { lat: p.latitude, lng: p.longitude }, bounds: [[south, west], [north, east]], name: p.name })
                }}
              >
                <MapPin className="mt-0.5 h-3.5 w-3.5 shrink-0 text-leaf-700" aria-hidden="true" /> {p.detail}
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}
