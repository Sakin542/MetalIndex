import { useMemo } from 'react'
import { useApi } from '../../hooks/useApi.js'
import { labelOf } from '../../lib/research.js'
import { colorOfType, coverOf, SITE_TYPES, TYPE_COLORS } from '../../lib/sites.js'
import { Notice } from '../access/ui.jsx'
import { MapLegend } from '../map/controls.jsx'
import { BoundaryMap } from '../project/StudyArea.jsx'
import { SITES_HOME } from './frame.jsx'

export const typeOf = (site) => (site.site_type === 'other' ? (site.type_description ?? 'Other') : labelOf(SITE_TYPES, site.site_type))

/** The sites that match the filters, on a map that stays up to date. filters = null asks for nothing. */
export default function PointsMap({ filters, label, empty, className }) {
  const request = useApi(filters ? '/sites/points' : null, filters ?? {})
  const points = useMemo(() => (request.data ?? []).map((s) => ({ id: s.id, name: s.site_name, lat: s.latitude, lng: s.longitude, color: colorOfType(s.site_type), href: `${SITES_HOME}/${s.id}`, lines: [s.site_code, typeOf(s)], photo: coverOf(s) })), [request.data])
  const { total, shown } = request.meta ?? {}
  return (
    <div className="space-y-3 p-4">
      {request.error && <Notice>{request.error.message}</Notice>}
      <BoundaryMap points={points} label={label} className={className} />
      <div className="flex flex-wrap justify-between gap-2">
        <MapLegend items={TYPE_COLORS} />
        {empty && !points.length && !request.loading && !request.error && <p className="text-[12px] text-ink/70">{empty}</p>}
        {total > shown && <p className="text-[12px] text-ink/70">The first {shown} of {total} sites are on the map. Use the filters to see the others.</p>}
      </div>
    </div>
  )
}
