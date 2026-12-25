import { useCallback, useEffect, useRef, useState } from 'react'
import { Check, Copy, LocateFixed, Maximize, Minimize, PanelLeftClose, PanelLeftOpen, RotateCcw, X } from 'lucide-react'
import MapCanvas, { BASES, DISTRICTS_BY_DIVISION, districtAt } from '../components/map/MapCanvas.jsx'
import PlaceSearch from '../components/map/PlaceSearch.jsx'
import MeasurePanel from '../components/map/MeasurePanel.jsx'
import LimitsPanel from '../components/map/LimitsPanel.jsx'
import { KnownPlaces, MapFacts } from '../components/map/MapInfo.jsx'
import { formatCoords } from '../lib/geo.js'

const TABS = [['layers', 'Layers'], ['measure', 'Measure'], ['limits', 'Limits']]
const LAYERS = [['divisions', 'Division borders', '#0f3445'], ['districts', 'District borders', '#4c9a3f'], ['rivers', 'Main rivers', '#1a68c0']]
const ROUND = 'grid h-10 w-10 place-items-center rounded-lg bg-white text-ink shadow-md ring-1 ring-ink/10 transition hover:bg-mint'
const TITLE = 'text-[11px] font-semibold uppercase tracking-[0.1em] text-ink/65'
const divisionOf = (district) => DISTRICTS_BY_DIVISION.find(([, names]) => names.includes(district))?.[0]

function CopyButton({ text }) {
  const [state, setState] = useState('')
  useEffect(() => setState(''), [text])
  return (
    <button
      type="button"
      className="inline-flex items-center gap-1 rounded-md px-1.5 py-1 text-[12px] font-semibold text-leaf-700 hover:bg-mint"
      onClick={() => {
        // Clipboard access needs https or localhost and can be refused.
        Promise.resolve(navigator.clipboard?.writeText(text) ?? Promise.reject()).then(() => setState('Copied'), () => setState('Select the numbers to copy'))
      }}
    >
      {state === 'Copied' ? <Check className="h-3.5 w-3.5" aria-hidden="true" /> : <Copy className="h-3.5 w-3.5" aria-hidden="true" />} {state || 'Copy'}
    </button>
  )
}

export default function MapPage() {
  const page = useRef(null)
  const map = useRef(null)
  const [panelOpen, setPanelOpen] = useState(() => window.matchMedia('(min-width: 1024px)').matches)
  const [tab, setTab] = useState('layers')
  const [base, setBase] = useState('street')
  const [layers, setLayers] = useState({ divisions: true, districts: true, rivers: true })
  const [district, setDistrict] = useState('')
  const [place, setPlace] = useState(null) // { point, name? }
  const [tool, setTool] = useState(null)
  const [points, setPoints] = useState([])
  const [radius, setRadius] = useState('5')
  const [message, setMessage] = useState('')
  const [tilesOk, setTilesOk] = useState(true)
  const [full, setFull] = useState(false)

  useEffect(() => {
    const onChange = () => setFull(document.fullscreenElement === page.current)
    document.addEventListener('fullscreenchange', onChange)
    return () => document.removeEventListener('fullscreenchange', onChange)
  }, [])

  const addPoint = (point) => setPoints((all) => (tool === 'circle' ? [point] : [...all, point]))
  const onPoint = (point, name) => {
    if (tool) return addPoint(point)
    setPlace({ point })
    setDistrict(name ?? '')
  }
  const chooseTool = (next) => {
    setTool(next)
    setPoints([])
  }
  const openTab = (next) => {
    setTab(next)
    if (next !== 'measure') chooseTool(null) // clicks on the map choose places again
  }
  const onLocated = useCallback(({ point, inside, denied }) => {
    if (!point) return setMessage(denied ? 'Your browser does not allow this page to use your location.' : 'Your location could not be found.')
    if (!inside) return setMessage('You are outside the area of this map.')
    setMessage('')
    setDistrict('')
    setPlace({ point, name: 'Your location' })
    map.current.goTo(point, 13)
  }, [])

  const showPlace = ({ name, point, zoom = 13 }) => {
    chooseTool(null)
    setMessage('')
    setDistrict('')
    setPlace({ name: `${name} · ${districtAt(point)} district`, point })
    map.current.goTo(point, zoom)
    page.current.scrollIntoView({ block: 'nearest', behavior: 'smooth' }) // the list is below the map on small screens
  }

  const km = Number(radius)
  const where = [place?.name, district && `${district} district, ${divisionOf(district)} Division`].filter(Boolean).join(' · ')

  return (
    <section aria-labelledby="map-title" className="mx-auto max-w-6xl px-4 2xl:max-w-440 pb-20 pt-8 sm:px-6 sm:pb-28 sm:pt-10">
      <h1 id="map-title" className="font-display text-[26px] font-bold leading-tight text-ink sm:text-[34px]">Map of Bangladesh</h1>
      <p className="mb-5 mt-1.5 text-[13.5px] leading-relaxed text-ink/75">Explore districts and rivers, measure distances and look up the limits of each metal.</p>
      {/* Wide screens: facts | map | places. Smaller ones: the map first, the rest below it. */}
      <div className="grid gap-5 sm:grid-cols-2 2xl:grid-cols-[15rem_minmax(0,1fr)_15rem] min-[1700px]:grid-cols-[17rem_minmax(0,1fr)_17rem]">
        <div ref={page} className="relative isolate scroll-mt-24 sm:col-span-2 2xl:order-2 2xl:col-span-1 h-[70dvh] max-h-150 min-h-110 2xl:h-auto 2xl:max-h-none overflow-hidden rounded-2xl bg-[#e9f6f2] shadow-[0_18px_40px_-22px_rgba(15,52,69,0.5)] ring-1 ring-ink/10 fullscreen:max-h-none fullscreen:rounded-none">
          <MapCanvas
            base={base}
            layers={layers}
            district={district}
            pin={place?.point}
            tool={tool}
            points={points}
            radiusKm={km > 0 ? Math.min(km, 300) : 0}
            panelOpen={panelOpen}
            mapRef={map}
            onPoint={onPoint}
            onTiles={setTilesOk}
            onLocated={onLocated}
          />
          {tool && <span className="pointer-events-none absolute left-1/2 top-1/2 z-500 h-5 w-5 -translate-x-1/2 -translate-y-1/2 bg-[linear-gradient(#0f3445,#0f3445),linear-gradient(#0f3445,#0f3445)] bg-size-[2px_100%,100%_2px] bg-center bg-no-repeat opacity-60" aria-hidden="true" />}

          <div className={`absolute right-2.5 top-21 z-1000 flex-col gap-2 sm:flex ${panelOpen ? 'hidden' : 'flex'}`}>
            <button type="button" className={ROUND} aria-label="Show all of Bangladesh" title="Show all of Bangladesh" onClick={() => { setDistrict(''); map.current.showAll() }}><RotateCcw className="h-4 w-4" aria-hidden="true" /></button>
            <button type="button" className={ROUND} aria-label="Go to my location" title="Go to my location" onClick={() => { setMessage('Finding your location…'); map.current.locate() }}><LocateFixed className="h-4 w-4" aria-hidden="true" /></button>
            {document.fullscreenEnabled && (
              <button type="button" className={ROUND} aria-label={full ? 'Leave full screen' : 'Full screen'} title={full ? 'Leave full screen' : 'Full screen'} onClick={() => (full ? document.exitFullscreen() : page.current.requestFullscreen()).catch(() => {})}>
                {full ? <Minimize className="h-4 w-4" aria-hidden="true" /> : <Maximize className="h-4 w-4" aria-hidden="true" />}
              </button>
            )}
          </div>

          {!panelOpen && (
            <button type="button" onClick={() => setPanelOpen(true)} aria-expanded="false" className="absolute left-3 top-3 z-1000 inline-flex items-center gap-2 rounded-lg bg-white px-3 py-2.5 text-[13px] font-semibold text-ink shadow-md ring-1 ring-ink/10 hover:bg-mint">
              <PanelLeftOpen className="h-4 w-4" aria-hidden="true" /> Map tools
            </button>
          )}
          {panelOpen && (
            <div className="absolute inset-x-3 bottom-3 z-1001 flex max-h-[62%] flex-col rounded-xl border border-ink/10 bg-[#fdfef5] shadow-xl sm:inset-x-auto sm:bottom-auto sm:left-3 sm:top-3 sm:max-h-[calc(100%-1.5rem)] sm:w-85">
              <div className="flex items-center justify-between gap-2 px-4 pt-3">
                <p className="font-display text-[19px] font-semibold text-ink" aria-hidden="true">Map tools</p>
                <button type="button" onClick={() => setPanelOpen(false)} aria-label="Close map tools" className="grid h-9 w-9 place-items-center rounded-lg text-ink/70 hover:bg-mint hover:text-ink"><PanelLeftClose className="h-4.5 w-4.5" aria-hidden="true" /></button>
              </div>
              <div className="px-4 pb-3 pt-2">
                <PlaceSearch
                  onPlace={({ point, bounds, name }) => {
                    setDistrict('')
                    setPlace({ point, name })
                    map.current.fit(bounds, { maxZoom: 15 })
                  }}
                />
              </div>
              <div role="tablist" aria-label="Map tools" className="flex gap-1 border-b border-ink/10 px-4">
                {TABS.map(([key, label], i) => (
                  <button
                    key={key}
                    id={`tab-${key}`}
                    type="button"
                    role="tab"
                    aria-selected={tab === key}
                    aria-controls="map-tab"
                    tabIndex={tab === key ? 0 : -1}
                    onClick={() => openTab(key)}
                    onKeyDown={(e) => {
                      const step = { ArrowRight: 1, ArrowLeft: -1 }[e.key]
                      if (!step) return
                      const next = TABS[(i + step + TABS.length) % TABS.length][0]
                      openTab(next)
                      document.getElementById(`tab-${next}`).focus()
                    }}
                    className={`-mb-px border-b-2 px-3 py-2 text-[13px] font-semibold transition ${tab === key ? 'border-leaf-600 text-leaf-700' : 'border-transparent text-ink/70 hover:text-ink'}`}
                  >
                    {label}
                  </button>
                ))}
              </div>
              <div id="map-tab" role="tabpanel" aria-labelledby={`tab-${tab}`} className="min-h-0 overflow-y-auto px-4 py-4">
                {tab === 'layers' && (
                  <div className="space-y-4">
                    <fieldset>
                      <legend className={TITLE}>Map style</legend>
                      <div className="mt-2 flex gap-1.5">
                        {Object.entries(BASES).map(([key, { label }]) => (
                          <label key={key} className={`flex-1 cursor-pointer rounded-lg border px-2 py-2 text-center text-[12.5px] font-medium transition has-focus-visible:ring-4 has-focus-visible:ring-leaf-500/30 ${base === key ? 'border-leaf-600 bg-leaf-600 text-white' : 'border-ink/12 bg-white text-ink hover:bg-mint'}`}>
                            <input type="radio" name="base" value={key} checked={base === key} onChange={() => { setTilesOk(true); setBase(key) }} className="sr-only" /> {label}
                          </label>
                        ))}
                      </div>
                    </fieldset>
                    <fieldset>
                      <legend className={TITLE}>Layers</legend>
                      {LAYERS.map(([key, label, color]) => (
                        <label key={key} className="mt-1.5 flex cursor-pointer items-center gap-2.5 text-[13px] text-ink">
                          <input type="checkbox" checked={layers[key]} onChange={(e) => setLayers({ ...layers, [key]: e.target.checked })} className="h-4 w-4 accent-leaf-600" />
                          <span className="flex-1">{label}</span>
                          <span className="h-0.75 w-6 rounded-full" style={{ background: color }} aria-hidden="true" />
                        </label>
                      ))}
                    </fieldset>
                    <label className="block">
                      <span className={TITLE}>District</span>
                      <select value={district} onChange={(e) => { setPlace(null); setDistrict(e.target.value) }} className="mt-2 w-full rounded-lg border border-ink/15 bg-white px-3 py-2 text-[13px] text-ink outline-none focus:border-leaf-500 focus:ring-4 focus:ring-leaf-500/15">
                        <option value="">Choose a district</option>
                        {DISTRICTS_BY_DIVISION.map(([division, names]) => (
                          <optgroup key={division} label={`${division} Division`}>{names.map((n) => <option key={n}>{n}</option>)}</optgroup>
                        ))}
                      </select>
                    </label>
                    <p className="text-[12px] leading-snug text-ink/70">Click anywhere on the map to read its district and coordinates.</p>
                  </div>
                )}
                {tab === 'measure' && <MeasurePanel tool={tool} setTool={chooseTool} points={points} setPoints={setPoints} addCentre={() => addPoint(map.current.centre())} radius={radius} setRadius={setRadius} />}
                {tab === 'limits' && <LimitsPanel />}
              </div>
            </div>
          )}

          <div className={`absolute left-3 z-1000 flex max-w-[calc(100%-5rem)] flex-col items-start gap-2 ${panelOpen ? 'top-3 sm:bottom-8 sm:left-91 sm:top-auto sm:max-w-[calc(100%-29rem)]' : 'bottom-8'}`}>
            {!tilesOk && <p className="rounded-lg bg-white px-3 py-2 text-[12.5px] text-ink shadow-md ring-1 ring-ink/10" role="alert">Some of the map could not be loaded. Check your internet connection or choose another map style.</p>}
            <div role="status">
              {(message || place || district) && (
                <div className="flex items-start gap-2 rounded-lg bg-white py-2 pl-3 pr-1.5 text-[12.5px] text-ink shadow-md ring-1 ring-ink/10">
                  <div className="min-w-0">
                    {message ? <p className="py-1">{message}</p> : (
                      <>
                        {where && <p className="font-semibold">{where}</p>}
                        {place && <p className="flex flex-wrap items-center gap-x-1.5"><span className="select-all tabular-nums">{formatCoords(place.point)}</span> <CopyButton text={formatCoords(place.point)} /></p>}
                      </>
                    )}
                  </div>
                  <button type="button" aria-label="Close" className="grid h-7 w-7 shrink-0 place-items-center rounded-md text-ink/60 hover:bg-mint hover:text-ink" onClick={() => { if (message) setMessage(''); else { setPlace(null); setDistrict('') } }}><X className="h-4 w-4" aria-hidden="true" /></button>
                </div>
              )}
            </div>
          </div>
        </div>
        <div className="2xl:order-1"><MapFacts /></div>
        <div className="2xl:order-3"><KnownPlaces onShow={showPlace} /></div>
      </div>
    </section>
  )
}
