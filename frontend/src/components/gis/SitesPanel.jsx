import { useEffect, useRef, useState } from 'react'
import { MapPin } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { markSvg, nameOfStatus, nameOfType } from '../../lib/gis.js'
import { SITE_STATUS } from '../../lib/sites.js'
import { Empty } from '../dashboard/ui.jsx'
import { Loadable, Pagination } from '../access/ui.jsx'
import { TITLE } from '../map/controls.jsx'

/** The mark is made of fixed values only, see markSvg. */
export const Mark = ({ type, status, size = 22 }) => <span className="shrink-0" dangerouslySetInnerHTML={{ __html: markSvg(type, status, size) }} />

/** The sites in the shown part of the map, with the same filters. Beside the map, it does everything a click on a mark does. */
export default function SitesPanel({ filters, box, group, onGroup, selected, onSelect, total }) {
  const [page, setPage] = useState(1)
  const query = JSON.stringify([filters, box])
  const [seen, setSeen] = useState(query)
  if (seen !== query) {
    setSeen(query)
    setPage(1)
  }
  const request = useApi(box ? '/sites' : null, { ...filters, bbox: box, sort: 'site_name', per_page: 25, page: seen === query ? page : 1 })
  const row = useRef(null)
  const id = selected?.id
  useEffect(() => { row.current?.scrollIntoView({ block: 'nearest' }) }, [id, request.data])
  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h3 className={TITLE} role="status">{total === null ? 'Sites' : `${total.toLocaleString('en-US')} ${total === 1 ? 'site' : 'sites'} in view`}</h3>
        <label className="flex cursor-pointer items-center gap-2 text-[12.5px] text-ink"><input type="checkbox" className="h-4 w-4 accent-leaf-600" checked={group} onChange={(e) => onGroup(e.target.checked)} /> Group close sites</label>
      </div>
      <div className="rounded-lg border border-ink/12 bg-white">
        <Loadable request={request} empty={<Empty icon={MapPin} title="No sites here">Move the map, zoom out or change the filters.</Empty>}>
          {(sites) => (
            <ul className="divide-y divide-ink/8">
              {sites.map((site) => (
                <li key={site.id} ref={site.id === id ? row : null}>
                  <button type="button" aria-current={site.id === id} onClick={() => onSelect(site)} className={`flex w-full items-center gap-2.5 px-3 py-2 text-left transition focus-visible:-outline-offset-2 ${site.id === id ? 'bg-[#fdeee7]' : 'hover:bg-mint'}`}>
                    <Mark type={site.site_type} status={site.site_status} />
                    <span className="min-w-0 flex-1 text-[12.5px] text-ink"><span className="block font-semibold wrap-anywhere">{site.site_name}</span><span className="block text-ink/70">{site.site_code} · {nameOfType(site.site_type)} · {nameOfStatus(site.site_status)}</span></span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </Loadable>
        {request.meta?.last_page > 1 && <Pagination meta={request.meta} onPage={setPage} />}
      </div>
      <section aria-label="Legend">
        <h3 className={TITLE}>Legend</h3>
        <ul className="mt-1.5 grid grid-cols-2 gap-1.5 text-[12px] text-ink/80">
          {SITE_STATUS.map(([value, label]) => <li key={value} className="flex items-center gap-1.5"><Mark type="river" status={value} size={18} /> {label}</li>)}
          {[['river', 'Surface water'], ['tube_well', 'Groundwater'], ['agricultural_field', 'Soil'], ['riverbed', 'Sediment'], ['other', 'Other']].map(([type, label]) => <li key={type} className="flex items-center gap-1.5"><Mark type={type} status="active" size={18} /> {label}</li>)}
        </ul>
        <p className="mt-1.5 text-[12px] text-ink/70">The letter is the first one of the type; coastal sites have an S, tube wells a T. The marks show no pollution levels.</p>
      </section>
    </div>
  )
}
