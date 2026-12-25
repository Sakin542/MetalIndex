import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Download, Map as MapIcon, Waypoints } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useListParams } from '../../hooks/useListParams.js'
import { apiError } from '../../lib/api.js'
import { can } from '../../lib/access.js'
import { fmtConcentration, fmtDay, fmtNumber, MEDIA, preferredUnit } from '../../lib/research.js'
import { BTN, BTN_GHOST, Empty, INPUT, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { downloadFromApi, Loadable, Notice } from '../../components/access/ui.jsx'
import { Options } from '../../components/organization/parts.jsx'
import SiteMap from '../../components/dashboard/SiteMap.jsx'
import { Legend } from '../../components/research/charts.jsx'
import { useMetals } from '../../components/research/fields.jsx'
import { PROJECT, ProjectFilter, RecordForm } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { Table } from './AnalysisPage.jsx'

/** Mean of a site divided by the reference value -> colour. The number stands in the table and in the popup. */
const CLASSES = [
  [0.5, '#9cc3e0', 'Up to half of the reference'], [1, '#1d6fa8', 'Up to the reference'], [2, '#f0a35e', 'Up to twice the reference'], [Infinity, '#a63d00', 'More than twice'],
]
const NO_REFERENCE = '#5f6f76'
export const colorOf = (ratio) => (ratio === null ? NO_REFERENCE : CLASSES.find(([max]) => ratio <= max)[1])

export default function GisPage() {
  const { p, user, readOnly } = useWorkspace()
  const navigate = useNavigate()
  const [params, setParams] = useListParams({ metal: 'Pb', medium: 'water', project_id: '', standard_id: '' })
  const { page: _page, ...query } = params
  const request = useApi('/gis', query)
  const standards = useApi('/standards', { medium: params.medium === 'solid' ? 'soil' : 'water', per_page: 100 })
  const metals = useMetals()
  const [analyzing, setAnalyzing] = useState(false)
  const [failure, setFailure] = useState('')

  const exportMap = async () => {
    setFailure('')
    try {
      await downloadFromApi('/gis/export', query, `map-${params.metal}.geojson`)
    } catch (err) {
      setFailure(apiError(err).message)
    }
  }
  const spatial = {
    path: 'analyses', one: 'spatial analysis', submitLabel: 'Calculate',
    fields: [
      PROJECT, { key: 'analysis_type', type: 'hidden', initial: 'spatial' }, { key: 'name', label: 'Name', required: true, wide: true, initial: `${params.metal} at the sampling sites` },
      { key: 'medium', label: 'Medium', type: 'select', options: MEDIA, required: true, initial: params.medium }, { key: 'metal', label: 'Metal', type: 'metal', required: true, initial: params.metal },
    ],
  }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={MapIcon} title="Maps and GIS" desc="Mean of the approved results at every sampling site.">
        {request.data?.sites.length > 0 && can(user, 'gis.export') && <button type="button" className={BTN_GHOST} onClick={exportMap}><Download className="h-4 w-4" aria-hidden="true" /> Export GeoJSON</button>}
        {can(user, 'gis.analyze') && !readOnly && <button type="button" className={BTN} onClick={() => setAnalyzing(true)}><Waypoints className="h-4 w-4" aria-hidden="true" /> Find hotspots</button>}
      </PageHeader>
      <Notice>{failure}</Notice>
      <section className={`${PANEL} overflow-hidden`} aria-label="Map">
        <div className="flex flex-wrap items-center gap-2 border-b border-ink/8 p-4">
          <select aria-label="Metal" value={params.metal} onChange={(e) => setParams({ metal: e.target.value })} className={`${INPUT} sm:w-44`}><Options list={metals.length ? metals : [[params.metal, params.metal]]} /></select>
          <select aria-label="Medium" value={params.medium} onChange={(e) => setParams({ medium: e.target.value, standard_id: '' })} className={`${INPUT} sm:w-44`}><Options list={MEDIA} /></select>
          <ProjectFilter value={params.project_id} onChange={(id) => setParams({ project_id: id })} />
          <select aria-label="Reference" value={params.standard_id} onChange={(e) => setParams({ standard_id: e.target.value })} className={`${INPUT} sm:w-64`}>
            <option value="">Usual reference</option>
            {(standards.data ?? []).map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
          </select>
        </div>
        <Loadable request={request}>
          {({ sites, reference, unit }) => {
            const [, shown] = preferredUnit(unit, p)
            const c = (value) => fmtConcentration(value, unit, p, false)
            const points = sites.map((s) => ({
              id: s.site_id, name: s.site, lat: Number(s.latitude), lng: Number(s.longitude), color: colorOf(s.ratio),
              lines: [s.project, `Mean ${c(s.mean)} ${shown} (${s.n} ${s.n === 1 ? 'result' : 'results'})`, `Maximum ${c(s.max)} ${shown}`, s.ratio !== null && `${fmtNumber(s.ratio, p, 3)} times the reference`].filter(Boolean),
            }))
            return (
              <>
                <SiteMap points={points} className="h-105" label={`Map of ${params.metal}`} />
                {sites.length === 0 ? (
                  <Empty icon={MapIcon} title={`No approved results for ${params.metal}`}>Choose another metal, medium or project. Results appear after a project manager approved them.</Empty>
                ) : (
                  <>
                    <div className="space-y-1.5 border-b border-ink/8 p-4">
                      <Legend items={(reference ? CLASSES.map(([, color, label]) => [label, color]) : [['Sampling site; choose a reference to compare', NO_REFERENCE]]).map(([label, color]) => [label, <span key="m" className="h-3 w-3 rounded-full" style={{ background: color }} aria-hidden="true" />])} />
                      {reference && <p className="text-[12.5px] text-ink/75">{reference.name}: {c(reference.value)} {shown}</p>}
                      {params.standard_id && !reference && <p className="text-[12.5px] text-ink/75">This reference has no value for {params.metal}.</p>}
                    </div>
                    <Table heads={['Site', 'Project', 'Results', `Mean (${shown})`, `Maximum (${shown})`, 'Times the reference', 'Last sample']} rows={sites.map((s) => [s.site, s.project, s.n, c(s.mean), c(s.max), s.ratio === null ? '–' : fmtNumber(s.ratio, p, 3), fmtDay(s.last_date, p)])} />
                  </>
                )}
              </>
            )
          }}
        </Loadable>
      </section>
      {analyzing && <RecordForm config={spatial} preset={params.project_id ? { project_id: Number(params.project_id) } : {}} onDone={(body) => navigate(`/dashboard/analyses/${body.data.id}`)} onClose={() => setAnalyzing(false)} />}
    </div>
  )
}
