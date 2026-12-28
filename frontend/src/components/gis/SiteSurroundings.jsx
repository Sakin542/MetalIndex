import { useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import { Map as MapIcon, Mountain } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { distanceKm, formatDistance } from '../../lib/geo.js'
import { fmtTime } from '../../lib/research.js'
import { BTN_GHOST, DataTable, Modal, TD, TH } from '../dashboard/ui.jsx'
import { Loadable, Section } from '../access/ui.jsx'
import { useWorkspace } from '../research/context.js'
import GisMap from './GisMap.jsx'
import { Swatch } from './LayersPanel.jsx'

const RADII = [[500, '500 m'], [1000, '1 km'], [5000, '5 km']]
const NEARBY = ['waterways', 'water_bodies', 'roads', 'industrial']
const siteLink = (site) => `/dashboard/sampling-sites/${site.id}`

/** [west, south, east, north] around a circle */
function boxAround({ lat, lng }, metres) {
  const up = metres / 1000 / distanceKm([{ lat, lng }, { lat: lat + 1, lng }])
  const side = up / Math.cos((lat * Math.PI) / 180)
  return [lng - side, lat - up, lng + side, lat + up]
}
const Source = ({ layer }) => {
  if (!layer) return <span className="text-[12.5px] text-ink/65">No layer</span>
  return (
    <Link to={`/dashboard/map-layers/${layer.id}`} title={layer.source} className="block text-[12.5px] text-ink/75 hover:text-ink hover:underline">
      <span className="block truncate">{layer.source}</span>{layer.data_date && <span className="block">{layer.data_date}</span>}
    </Link>
  )
}
const NO_DATA = <span className="text-ink/65">No data</span>
const kindOf = ({ kind, count }) => kind?.replaceAll('_', ' ') ?? (count === 1 ? 'shape' : 'shapes')

/** Rows have one height, so a long list is shortened here and complete in a window. */
function Short({ text, title, head, rows, needed }) {
  const [open, setOpen] = useState(false)
  if (!needed) return text
  return (
    <span className="flex items-center justify-between gap-2">
      <span className="line-clamp-2">{text}</span>
      <button type="button" aria-label={`All of ${title}`} onClick={() => setOpen(true)} className="shrink-0 rounded-md px-2 py-1 text-[12px] font-semibold text-[#0b7a86] ring-1 ring-ink/12 hover:bg-mint">All</button>
      {open && (
        <Modal title={title} wide onClose={() => setOpen(false)}>
          <DataTable className="dash-table-small">
            <thead className="border-b border-ink/8"><tr>{head.map((h) => <th key={h} scope="col" className={`${TH} ${h === 'Names' ? 'md:w-1/2' : ''}`}>{h}</th>)}</tr></thead>
            <tbody className="divide-y divide-ink/6">{rows.map((cells, r) => <tr key={r}>{cells.map((cell, i) => <td key={head[i]} className={TD}>{cell}</td>)}</tr>)}</tbody>
          </DataTable>
        </Modal>
      )}
    </span>
  )
}
/** "1 river (Buriganga)", or "319 residential, 132 living street" and the rest in a window */
function Inside({ label, rows }) {
  const [first, ...more] = rows
  const single = more.length === 0 && first.names.length < 2
  const most = [...rows].sort((a, b) => b.count - a.count).slice(0, 2)
  return (
    <Short
      needed={!single} title={label} head={['Kind', 'Number', 'Nearest', 'Names']}
      text={single ? `${first.count} ${kindOf(first)}${first.names[0] ? ` (${first.names[0]})` : ''}` : most.map((r) => `${r.count} ${kindOf(r)}`).join(', ')}
      rows={rows.map((r) => [kindOf(r), r.count.toLocaleString('en-US'), r.distance_m === 0 ? 'At the site' : formatDistance(r.distance_m / 1000), <span key="names" className="md:line-clamp-2">{r.names.join(', ') || '–'}</span>])}
    />
  )
}

function Row({ label, value, near, layer }) {
  return <tr><th scope="row" className={`${TD} text-left font-semibold`}>{label}</th><td className={TD}><span className="line-clamp-2">{value}</span></td><td className={TD}>{near ?? '–'}</td><td className={TD}><Source layer={layer} /></td></tr>
}
/** What a layer says about the place. "No data": it does not cover the site. "None": it does, and there is nothing. */
const distance = ({ state, distance_m: metres, name }, none) => (state === 'no_data' ? NO_DATA : state === 'none' ? none : `${metres === 0 ? 'At the site' : formatDistance(metres / 1000)}${name ? `, ${name}` : ''}`)

function Table({ data, label }) {
  const { land_use: use, land_cover: cover } = data
  return (
    <DataTable className="dash-table-small">
      <thead className="border-b border-ink/8"><tr>{['What', 'At or nearest to the site', `Within ${label}`, 'Source and date'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
      <tbody className="divide-y divide-ink/6">
        {data.areas.map((a) => <Row key={a.key} label={a.label} value={a.state === 'no_data' ? NO_DATA : `${a.name}${a.name_bn ? ` (${a.name_bn})` : ''}${a.code ? `, code ${a.code}` : ''}`} layer={a.layer} />)}
        <Row label="Land use" value={use.state === 'no_data' ? NO_DATA : use.state === 'none' ? 'Not mapped here' : `${use.class}${use.source_class ? `, source: ${use.source_class}` : ''}`} layer={use.layer} />
        <Row
          label="Land cover (seen by satellite)" value={cover.state === 'no_data' ? NO_DATA : cover.class} layer={cover.layer}
          near={cover.shares.length > 0 && <Short needed={cover.shares.length > 2} title={`Land cover within ${label}`} head={['Kind', 'Share']} text={cover.shares.slice(0, 2).map((s) => `${s.class} ${s.percent}%`).join(', ')} rows={cover.shares.map((s) => [<span key={s.class} className="flex items-center gap-1.5"><Swatch color={s.color} /> {s.class}</span>, `${s.percent}%`])} />}
        />
        {data.nearest.map((n) => <Row key={n.key} label={n.label} value={distance(n, 'None within 100 km')} near={n.state === 'no_data' ? NO_DATA : n.within ? <Inside label={`${n.label} within ${label}`} rows={n.inside} /> : 'None'} layer={n.layer} />)}
        {data.project_layers.map((l) => <Row key={l.layer.id} label={l.name} value={distance(l, `None within ${label}`)} near={l.state === 'no_data' ? NO_DATA : l.within ? <Inside label={`${l.name} within ${label}`} rows={l.inside} /> : 'None'} layer={l.layer} />)}
      </tbody>
    </DataTable>
  )
}

/** What the map layers say about the place of a site. */
export default function SiteSurroundings({ site }) {
  const { p } = useWorkspace()
  const [radius, setRadius] = useState(1000)
  const { id, latitude: lat, longitude: lng } = site
  const request = useApi(`/sites/${id}/surroundings`, { radius }, `${lat},${lng}`)
  const { data: catalogue } = useApi(`/projects/${site.project.id}/map/layers`)
  const layers = useMemo(() => (catalogue ?? []).filter((l) => NEARBY.includes(l.code)).map((layer) => ({ layer, opacity: 1 })), [catalogue])
  const circle = useMemo(() => ({ lat, lng, metres: radius }), [lat, lng, radius])
  const { site_name: name, site_code: code, site_type: type, site_status: status } = site
  const marks = useMemo(() => ({ sites: [{ id, site_name: name, site_code: code, site_type: type, site_status: status, latitude: lat, longitude: lng }], clusters: [] }), [id, name, code, type, status, lat, lng])
  const label = RADII.find(([metres]) => metres === radius)[1]
  return (
    <Section
      icon={Mountain} title="Surroundings"
      action={(
        <div className="flex flex-wrap items-center gap-2">
          <div role="group" aria-label="Radius" className="flex gap-1">
            {RADII.map(([metres, text]) => <button key={metres} type="button" aria-pressed={radius === metres} onClick={() => setRadius(metres)} className={`rounded-lg px-2.5 py-1.5 text-[12.5px] font-semibold ring-1 ${radius === metres ? 'bg-leaf-600 text-white ring-leaf-600' : 'bg-white text-ink ring-ink/12 hover:bg-mint'}`}>{text}</button>)}
          </div>
          <Link to={`/dashboard/project-map?project=${site.project.id}&at=${lat.toFixed(5)},${lng.toFixed(5)},14`} className={`${BTN_GHOST} py-1.5!`}><MapIcon className="h-4 w-4" aria-hidden="true" /> Open on the map</Link>
        </div>
      )}
    >
      <div className="grid">
        <div className="relative isolate h-96">
          <GisMap key={`${radius} ${lat} ${lng}`} start={boxAround({ lat, lng }, radius * 1.1)} layers={layers} marks={marks} circle={circle} scroll={false} siteLink={siteLink} label={`Map of the surroundings of ${name}`} />
        </div>
        <div className="min-w-0 border-t border-ink/10">
          <Loadable request={request}>
            {(data) => (
              <>
                {!data.covered && <p role="status" className="px-4 pt-3 text-[13px] text-ink/75">The map layers do not cover this place, so most values are not known.</p>}
                <Table data={data} label={label} />
                <p className="px-4 py-3 text-[12px] leading-snug text-ink/70">Straight-line distances, measured {fmtTime(data.measured_at, p)}. They show what lies nearby, not where a pollution comes from.</p>
              </>
            )}
          </Loadable>
        </div>
      </div>
    </Section>
  )
}
