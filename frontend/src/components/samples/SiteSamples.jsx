import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Plus, TestTube } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { can } from '../../lib/access.js'
import { labelOf } from '../../lib/research.js'
import { collectedOf, depthOf, plannedOf, QC_KINDS, SAMPLES_HOME, typeName } from '../../lib/samples.js'
import { BTN_GHOST, DataTable, Empty, TD, TH } from '../dashboard/ui.jsx'
import { Loadable, Pagination, Section } from '../access/ui.jsx'
import { LINK } from '../research/RecordPage.jsx'
import { useWorkspace } from '../research/context.js'
import { LiveState, SampleStatus, useSamplesLive } from './parts.jsx'

/** Newest first, and those of one moment from the top down. */
export const byDateAndDepth = (rows) => [...rows].sort((a, b) => `${b.collection_date ?? ''}${b.collection_time ?? ''}`.localeCompare(`${a.collection_date ?? ''}${a.collection_time ?? ''}`) || (a.depth_top_m ?? 0) - (b.depth_top_m ?? 0))

export default function SiteSamples({ site, onChange }) {
  const { user, p, readOnly } = useWorkspace()
  const [page, setPage] = useState(1)
  const request = useApi('/samples', { sampling_site_id: site.id, sort: 'collected', direction: 'desc', page, per_page: 20 }, `${site.id}`)
  const live = useSamplesLive(site.project.id, () => { request.refresh(); onChange() })
  const query = new URLSearchParams({ project_id: site.project.id, site_id: site.id })
  return (
    <Section
      icon={TestTube} title="Samples"
      action={can(user, 'samples.create') && request.meta?.can_create && !readOnly && site.site_status !== 'archived' && <Link to={`${SAMPLES_HOME}/new?${query}`} className={BTN_GHOST}><Plus className="h-4 w-4" aria-hidden="true" /> New sample</Link>}
    >
      <div className="px-4 py-2.5 sm:px-5"><LiveState live={live} /></div>
      <Loadable request={request} empty={<Empty icon={TestTube} title="No samples from this site yet" />}>
        {(rows) => (
          <div className="overflow-x-auto">
            <DataTable className="dash-table-small">
              <thead className="border-y border-ink/8"><tr>{['Collected', 'Depth', 'Sample', 'Type', 'QC kind', 'Status'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
              <tbody className="divide-y divide-ink/6">
                {byDateAndDepth(rows).map((s) => (
                  <tr key={s.id}>
                    <td className={TD}>{collectedOf(s, p) ?? (s.planned_date ? `Planned for ${plannedOf(s, p)}` : '–')}</td><td className={TD}>{depthOf(s, p) ?? '–'}</td>
                    <td className={TD}><Link to={`${SAMPLES_HOME}/${s.id}`} className={`${LINK} wrap-anywhere`}>{s.sample_code}</Link></td><td className={TD}>{typeName(s.sample_type)}</td><td className={TD}>{labelOf(QC_KINDS, s.qc_kind)}</td><td className={TD}><SampleStatus value={s.status} /></td>
                  </tr>
                ))}
              </tbody>
            </DataTable>
          </div>
        )}
      </Loadable>
      <Pagination meta={request.meta} onPage={setPage} />
    </Section>
  )
}
