import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Download, Loader2, PanelRightClose, PanelRightOpen, X } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useListParams } from '../../hooks/useListParams.js'
import { ALL_OVERLAYS, boundsOf, startBox, readLayers, readList, readOutline, readPlace, writeLayers, writeList, writeOutline, writePlace } from '../../lib/gis.js'
import { formatCoords } from '../../lib/geo.js'
import { can } from '../../lib/access.js'
import { GIS_BASES } from '../../lib/mapBases.js'
import { BTN_GHOST } from '../dashboard/ui.jsx'
import { Loadable } from '../access/ui.jsx'
import { useWorkspace } from '../research/context.js'
import { useSamplesLive } from '../samples/parts.jsx'
import { MapButtons } from '../map/controls.jsx'
import MeasurePanel from '../map/MeasurePanel.jsx'
import ExportDialog from './ExportDialog.jsx'
import FiltersPanel from './FiltersPanel.jsx'
import GisMap, { BANGLADESH } from './GisMap.jsx'
import LayersPanel from './LayersPanel.jsx'
import MapSearch from './MapSearch.jsx'
import SitesPanel from './SitesPanel.jsx'
import ViewsPanel from './ViewsPanel.jsx'

const TABS = [['sites', 'Sites'], ['filters', 'Filters'], ['layers', 'Layers'], ['measure', 'Measure'], ['views', 'Views']]
const FILTERS = ['project_id', 'site_type', 'site_status', 'sample_type', 'sample_status', 'from', 'to', 'admin_area', 'drawn', 'search']
const DEFAULTS = { at: '', base: 'street', l: '', o: ALL_OVERLAYS, group: '1', ...Object.fromEntries(FILTERS.map((key) => [key, ''])) }
const NOTE = 'rounded-lg bg-white px-3 py-2 text-[12.5px] text-ink shadow-md ring-1 ring-ink/10'
const NO_ROWS = []
const isWide = () => window.matchMedia('(min-width: 1024px)').matches
const siteLink = (site) => `/dashboard/sampling-sites/${site.id}`

/** '' at first, then "Loading…", and after some seconds an explanation: a fast answer does not make the page flicker. */
function useWaiting(loading) {
  const [text, setText] = useState('')
  useEffect(() => {
    if (!loading) return setText('')
    const timers = [setTimeout(() => setText('Loading sites…'), 500), setTimeout(() => setText('This takes longer than usual. The connection may be slow.'), 7000)]
    return () => timers.forEach(clearTimeout)
  }, [loading])
  return text
}

/** Tabs by the ARIA pattern: the arrow keys change the tab. */
function Tabs({ tab, onTab, filtered }) {
  const keys = TABS.map(([key]) => key)
  return (
    <div role="tablist" aria-label="Map panel" className="flex shrink-0 overflow-x-auto border-b border-ink/12 px-2 [scrollbar-width:none]">
      {TABS.map(([key, label], i) => (
        <button
          key={key} id={`gis-tab-${key}`} type="button" role="tab" aria-selected={tab === key} aria-controls="gis-panel" tabIndex={tab === key ? 0 : -1} onClick={() => onTab(key)}
          onKeyDown={(e) => {
            const step = { ArrowRight: 1, ArrowLeft: -1 }[e.key]
            if (!step) return
            const next = keys[(i + step + keys.length) % keys.length]
            onTab(next)
            document.getElementById(`gis-tab-${next}`).focus()
          }}
          className={`-mb-px flex-1 whitespace-nowrap border-b-2 px-2 py-2.5 text-[13px] font-semibold focus-visible:-outline-offset-2 ${tab === key ? 'border-leaf-600 text-leaf-700' : 'border-transparent text-ink/70 hover:text-ink'}`}
        >
          {label}{key === 'filters' && filtered > 0 && ` (${filtered})`}
        </button>
      ))}
    </div>
  )
}

/**
 * Map, panel and dialogs of one project, or of all projects somebody sees (project = null).
 * The view, the layers and the filters stand in the address; what is shown is always asked for again.
 */
export default function MapWorkspace({ project = null, title, projects = null }) {
  const root = project ? `/projects/${project}/map` : '/map'
  // Where the map starts: the address, else the study areas, else the sites. The map of all projects shows both.
  const [params] = useListParams(DEFAULTS)
  const given = readPlace(params.at)
  const overlays = useApi(`${root}/overlays`, {}, root)
  const extent = useApi(`${root}/extent`, {}, root)
  const home = useMemo(() => startBox(boundsOf((overlays.data?.study_areas ?? []).map((a) => a.geometry)), extent.data?.bounds ?? null, !project), [overlays.data, extent.data, project])
  const ready = given || ((overlays.data || overlays.error) && (extent.data || extent.error))
  const start = useRef(null)
  if (!ready && !start.current) return <Loadable request={{ data: null, error: null }} />
  start.current ??= given ?? home ?? BANGLADESH
  return <Workspace root={root} project={project} title={title} projects={projects} overlays={overlays} home={home} start={start.current} />
}

function Workspace({ root, project, title, projects, overlays: plans, home, start }) {
  const navigate = useNavigate()
  const frame = useRef(null)
  const map = useRef(null)
  const [params, set] = useListParams(DEFAULTS)
  const [view, setView] = useState(null) // { box, wide, zoom, at }
  const [open, setOpen] = useState(isWide)
  const { user } = useWorkspace()
  const [tab, setTab] = useState('sites')
  const [selected, setSelected] = useState(null)
  const [tool, setTool] = useState(null) // distance, area, circle or draw
  const [points, setPoints] = useState([])
  const [radius, setRadius] = useState('5')
  const [message, setMessage] = useState('')
  const [tilesOk, setTilesOk] = useState(true)
  const [states, setStates] = useState({}) // of the layers: { loading, error, cut }
  const [exporting, setExporting] = useState(false)

  const base = GIS_BASES[params.base] ? params.base : 'street'
  const zoom = view?.zoom ?? 7
  const filterText = JSON.stringify(FILTERS.map((key) => params[key]))
  const filters = useMemo(() => Object.fromEntries(JSON.parse(filterText).map((value, i) => [FILTERS[i], value])), [filterText])
  const group = params.group !== '0'

  const marks = useApi(view ? `${root}/sites` : null, { ...filters, bbox: view?.box, zoom: view?.zoom, group: group ? 1 : 0 }, root)
  useSamplesLive(project, marks.refresh) // the number of samples at each site
  const catalogue = useApi(project ? `${root}/layers` : '/map/layers', {}, root)
  const layers = catalogue.data ?? NO_ROWS
  const shown = useMemo(() => readLayers(params.l, layers).flatMap(({ id, opacity }) => { const layer = layers.find((l) => l.id === id); return layer ? [{ layer, opacity }] : [] }), [params.l, layers])
  const kinds = useMemo(() => readList(params.o), [params.o])
  const overlays = useMemo(() => plans.data && Object.fromEntries(['study_areas', 'points', 'strata', 'exclusions'].map((key) => [key, kinds.includes(key) ? plans.data[key] ?? NO_ROWS : NO_ROWS])), [plans.data, kinds])
  const area = useApi(filters.admin_area ? `/map/areas/${filters.admin_area}` : null, {}, filters.admin_area, { live: false })

  const outline = useMemo(() => {
    const corners = readOutline(filters.drawn).map(({ lat, lng }) => [lng, lat])
    const geometries = [area.data?.geometry, corners.length > 2 && { type: 'Polygon', coordinates: [[...corners, corners[0]]] }].filter(Boolean)
    return geometries.length ? { type: 'GeometryCollection', geometries } : null
  }, [area.data, filters.drawn])
  const line = useMemo(() => (tool && tool !== 'circle' ? { points, closed: tool !== 'distance' } : null), [tool, points])
  const km = Number(radius)
  const circle = useMemo(() => (tool === 'circle' && points[0] && km > 0 ? { ...points[0], metres: Math.min(km, 300) * 1000 } : null), [tool, points, km])
  const here = selected && (marks.data?.sites.find((s) => s.id === selected.id) ?? selected) // it may have been moved meanwhile

  const chooseTool = (next) => { setTool(next); setPoints([]) }
  const setFilters = useCallback((patch) => set(patch), [set])
  const goToArea = useRef(false)
  const chooseFilters = useCallback((patch) => {
    if (patch.admin_area) goToArea.current = true
    setFilters(patch)
  }, [setFilters])
  const bounds = area.data?.bounds
  useEffect(() => {
    if (!bounds || !goToArea.current) return
    goToArea.current = false
    map.current?.fit(bounds)
  }, [bounds])

  const onView = useCallback((next) => { setView(next); set({ at: next.at }) }, [set])
  const onPoint = (point) => setPoints((all) => (tool === 'circle' ? [point] : [...all, point]))
  const onLayerState = useCallback((id, state) => setStates((all) => ({ ...all, [id]: state })), [])
  const onLocated = ({ point, denied }) => {
    if (!point) return setMessage(denied ? 'Your browser does not allow this page to use your location.' : 'Your location could not be found.')
    setMessage(`Your location: ${formatCoords(point)}`)
    setSelected({ id: null, latitude: point.lat, longitude: point.lng })
    return map.current.go(point, 15)
  }
  const show = (site) => {
    setSelected(site)
    if (!isWide()) setOpen(false)
    // The popup moves the map a little itself, so it comes when the map has arrived.
    map.current.leaflet.once('moveend', () => map.current?.open(site))
    map.current.go({ lat: site.latitude, lng: site.longitude }, Math.max(zoom, 14))
  }
  const onPlace = (point, row) => {
    setSelected({ id: null, latitude: point.lat, longitude: point.lng })
    setMessage(`${row.name}: ${formatCoords(point)}`)
    map.current.go(point, Math.max(zoom, 14))
  }
  const openTab = (next) => {
    setTab(next)
    if ((next !== 'measure' && tool !== 'draw') || (next !== 'filters' && tool === 'draw')) chooseTool(null)
  }

  const stateOf = () => {
    const { lat, lng, zoom: z } = readPlace(view.at)
    return { latitude: lat, longitude: lng, zoom: z, base, layers: shown.map(({ layer, opacity }) => ({ id: layer.id, opacity })), overlays: kinds, filters: Object.fromEntries(Object.entries(filters).filter(([, value]) => value)), group }
  }
  const openView = (state) => {
    const at = { lat: state.latitude, lng: state.longitude }
    chooseTool(null)
    map.current.go(at, state.zoom)
    set({ at: writePlace(at, state.zoom), base: state.base ?? 'street', l: writeLayers(state.layers), o: writeList(state.overlays ?? []), group: state.group === false ? '0' : '1', ...Object.fromEntries(FILTERS.map((key) => [key, String(state.filters?.[key] ?? '')])) })
  }

  const waiting = useWaiting(marks.loading)
  const missing = layers.length > 0 && params.l && params.l !== '-' ? readLayers(params.l, layers).length - shown.length : 0
  const Toggle = open ? PanelRightClose : PanelRightOpen
  return (
    <div ref={frame} className="relative flex min-h-0 flex-1 overflow-hidden bg-white">
      <div className="relative isolate min-w-0 flex-1 bg-[#eef3f1]">
        <GisMap
          mapRef={map} start={start} base={base} layers={shown} marks={marks.data} overlays={overlays} outline={outline} line={line} circle={circle} selected={here} tool={!!tool} label={title}
          siteLink={siteLink} onOpen={navigate} onSelect={setSelected} onView={onView} onPoint={onPoint} onLayerState={onLayerState} onTiles={setTilesOk} onLocated={onLocated}
        />
        {tool && <span className="pointer-events-none absolute left-1/2 top-1/2 z-500 h-5 w-5 -translate-x-1/2 -translate-y-1/2 bg-[linear-gradient(#0f3445,#0f3445),linear-gradient(#0f3445,#0f3445)] bg-size-[2px_100%,100%_2px] bg-center bg-no-repeat opacity-60" aria-hidden="true" />}
        <div className="absolute left-2.5 top-2.5 z-1001 flex w-[calc(100%-4.5rem)] max-w-96 gap-2">
          <div className="min-w-0 flex-1 rounded-lg shadow-md">
            <MapSearch project={project} onSite={(row) => { setMessage(''); setSelected(row); map.current.go({ lat: row.latitude, lng: row.longitude }, Math.max(zoom, 14)) }} onPlace={onPlace} onBounds={(b, row) => { setMessage(row.name); map.current.fit(b) }} onProject={(row) => navigate(`/dashboard/project-map?project=${row.id}`)} onArea={(id) => chooseFilters({ admin_area: id })} />
          </div>
          <button type="button" aria-expanded={open} aria-controls="gis-side" onClick={() => setOpen(!open)} className={`${BTN_GHOST} shrink-0 shadow-md`}><Toggle className="h-4 w-4" aria-hidden="true" /> Panel</button>
        </div>
        <MapButtons page={frame} allLabel={project ? 'Back to the study area' : 'Show all sites'} onAll={() => map.current.fit(home ?? BANGLADESH)} onLocate={() => { setMessage('Finding your location…'); map.current.locate() }} />
        <div className="pointer-events-none absolute bottom-14 left-2.5 z-1000 flex max-w-[min(24rem,calc(100%-5rem))] flex-col items-start gap-2 *:pointer-events-auto">
          {!tilesOk && <p className={NOTE} role="alert">The background could not be loaded. Sites and layers still work. Check your connection or choose another map style.</p>}
          {marks.error && <p className={NOTE} role="alert">{marks.error.message} <button type="button" className="font-semibold text-[#0b7a86] underline" onClick={marks.reload}>Try again</button></p>}
          {plans.error && <p className={NOTE} role="alert">The study areas could not be loaded. {plans.error.message}</p>}
          {catalogue.error && <p className={NOTE} role="alert">The map layers could not be loaded. {catalogue.error.message}</p>}
          {missing > 0 && <p className={NOTE} role="status">{missing === 1 ? 'One layer of this view is' : `${missing} layers of this view are`} no longer there, or not for you.</p>}
          {marks.meta?.truncated && <p className={NOTE} role="status">Showing {marks.meta.shown.toLocaleString('en-US')} of {marks.meta.total.toLocaleString('en-US')} sites. Zoom in or group close sites.</p>}
          {overlays && plans.data.points_total > (plans.data.points?.length ?? 0) && kinds.includes('points') && <p className={NOTE} role="status">Showing {plans.data.points.length.toLocaleString('en-US')} of {plans.data.points_total.toLocaleString('en-US')} suggested points.</p>}
          {waiting && <p className={`${NOTE} flex items-center gap-2`} role="status"><Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> {waiting}</p>}
          {message && <p className={`${NOTE} flex items-center gap-1 py-1! pr-1!`} role="status">{message}<button type="button" aria-label="Close" className="grid h-7 w-7 shrink-0 place-items-center rounded-md text-ink/60 hover:bg-mint hover:text-ink" onClick={() => { setMessage(''); setSelected(null) }}><X className="h-4 w-4" aria-hidden="true" /></button></p>}
        </div>
      </div>
      {/* No z-index here: a dialog opened inside must lie above the bar of the page. */}
      <aside id="gis-side" aria-label="Map panel" className={`${open ? 'flex' : 'hidden'} w-88 shrink-0 flex-col border-ink/12 bg-[#fbfcf8] max-lg:absolute max-lg:inset-x-0 max-lg:bottom-0 max-lg:h-[58%] max-lg:w-auto max-lg:rounded-t-xl max-lg:border-t max-lg:shadow-[0_-6px_20px_rgb(15_52_69/0.18)] lg:border-l`}>
        <div className="flex items-center justify-between gap-2 py-1.5 pl-4 pr-2 lg:py-2.5">
          <button type="button" className={`${BTN_GHOST} py-1.5!`} onClick={() => setExporting(true)} disabled={!view}><Download className="h-4 w-4" aria-hidden="true" /> Export</button>
          <button type="button" aria-label="Close the panel" className="grid h-9 w-9 place-items-center rounded-lg text-ink/70 hover:bg-mint hover:text-ink" onClick={() => setOpen(false)}><X className="h-4.5 w-4.5" aria-hidden="true" /></button>
        </div>
        <Tabs tab={tab} onTab={openTab} filtered={Object.values(filters).filter(Boolean).length} />
        <div id="gis-panel" role="tabpanel" aria-labelledby={`gis-tab-${tab}`} tabIndex={-1} className="min-h-0 flex-1 overflow-y-auto p-4">
          {tab === 'sites' && <SitesPanel filters={project ? { ...filters, project_id: project } : filters} box={view?.box} group={group} onGroup={(on) => set({ group: on ? '1' : '0' })} selected={selected} onSelect={show} total={marks.meta?.total ?? null} />}
          {tab === 'filters' && (
            <FiltersPanel
              filters={filters} setFilters={chooseFilters} samples={can(user, 'samples.view')} projects={projects} areaName={area.data?.name}
              draw={{
                active: tool === 'draw', corners: points, start: () => chooseTool('draw'), cancel: () => chooseTool(null), undo: () => setPoints(points.slice(0, -1)), addCentre: () => onPoint(map.current.centre()),
                finish: () => { setFilters({ drawn: writeOutline(points) }); chooseTool(null) },
              }}
            />
          )}
          {tab === 'layers' && (
            <Loadable request={catalogue}>
              {() => (
                <LayersPanel
                  base={base} onBase={(next) => set({ base: next })} layers={layers} shown={shown} onShown={(rows) => set({ l: writeLayers(rows.map(({ layer, opacity }) => ({ id: layer.id, opacity }))) })}
                  overlays={kinds} onOverlays={(keys) => set({ o: writeList(keys) })} hasPlans={!!project} zoom={zoom} states={states} onZoomTo={(b) => map.current.fit(b)}
                />
              )}
            </Loadable>
          )}
          {tab === 'measure' && <MeasurePanel tool={tool === 'draw' ? null : tool} setTool={chooseTool} points={points} setPoints={setPoints} addCentre={() => onPoint(map.current.centre())} radius={radius} setRadius={setRadius} />}
          {tab === 'views' && <ViewsPanel project={project} stateOf={stateOf} onOpen={openView} />}
        </div>
      </aside>
      {exporting && <ExportDialog map={map.current.leaflet} name={title} project={project} base={base} layers={shown} zoom={zoom} marks={marks.data} overlays={overlays} filters={project ? { ...filters, project_id: project } : filters} box={view.box} onClose={() => setExporting(false)} />}
    </div>
  )
}
