import { Calculator, LineChart, TrendingUp } from 'lucide-react'
import { useOutletContext } from 'react-router-dom'
import { can } from '../../lib/access.js'
import { ANALYSIS_TYPES, fmtNumber, fmtTime, GROUPS, labelOf, MEDIA } from '../../lib/research.js'
import { PageHeader } from '../../components/dashboard/ui.jsx'
import RecordPage, { PROJECT, Tabs } from '../../components/research/RecordPage.jsx'

const MEDIUM = { key: 'medium', label: 'Medium', type: 'select', options: MEDIA, required: true, initial: 'water' }
const NAME = { key: 'name', label: 'Name', required: true, wide: true }
const COLUMNS = [
  ['Name', (r) => r.name], ['Kind', (r) => labelOf(ANALYSIS_TYPES, r.analysis_type)], ['Project', (r) => r.project?.name], ['Medium', (r) => labelOf(MEDIA, r.analysis_parameters?.medium)], ['Metal', (r) => r.analysis_parameters?.metal],
  ['By', (r) => r.creator?.name], ['Calculated', (r, p) => fmtTime(r.completed_at, p)],
]
const ANALYSIS = { path: 'analyses', one: 'analysis', submitLabel: 'Calculate', project: true, name: (r) => r.name, href: (r) => `/dashboard/analyses/${r.id}`, after: (r) => `/dashboard/analyses/${r.id}`, columns: COLUMNS }
const NEEDS_METAL = ['trend', 'spatial']

export function AnalysesPage() {
  const { user } = useOutletContext()
  const kinds = ANALYSIS_TYPES.slice(0, 4).filter(([type]) => can(user, type === 'spatial' ? 'gis.analyze' : 'analyses.run'))
  return (
    <RecordPage
      config={{
        ...ANALYSIS, icon: LineChart, title: 'Analyses', desc: 'Statistics, correlation, trends and spatial analysis of approved results.', empty: 'Calculate the first analysis. It needs approved results in the project.', creates: 'analyses.run',
        filters: [{ key: 'analysis_type', all: 'All kinds', options: ANALYSIS_TYPES }],
        fields: [
          PROJECT, { key: 'analysis_type', label: 'Kind', type: 'select', options: kinds, required: true, initial: kinds[0]?.[0] }, NAME, MEDIUM,
          { key: 'metal', label: 'Metal', type: 'metal', required: true, show: (v) => NEEDS_METAL.includes(v.analysis_type) },
          { key: 'group_by', label: 'Group by', type: 'select', options: GROUPS, initial: 'none', show: (v) => v.analysis_type === 'descriptive_statistics' }, { key: 'description', label: 'Description', type: 'textarea' },
        ],
      }}
    />
  )
}

export function PredictionsPage() {
  return (
    <RecordPage
      fixedParams={{ analysis_type: 'regression' }}
      config={{
        ...ANALYSIS, icon: TrendingUp, title: 'Predictions', one: 'prediction', creates: 'ai.predictions.run', desc: 'Continues the trend of approved results and shows the 95 % range. It needs samples of at least three days.', empty: 'Choose a project and a metal to see where its trend leads.',
        fields: [PROJECT, { key: 'analysis_type', type: 'hidden', initial: 'regression' }, NAME, MEDIUM, { key: 'metal', label: 'Metal', type: 'metal', required: true }, { key: 'horizon_days', label: 'Days ahead', type: 'number', required: true, initial: 365, hint: '1 to 3650' }],
      }}
    />
  )
}

const RUNS = {
  ...ANALYSIS, icon: Calculator, title: 'Calculations', one: 'calculation', newLabel: 'Calculate indices', creates: 'indices.calculate', createPath: '/index-runs', empty: 'Calculate the indices of a project. It needs approved results.',
  fields: [
    PROJECT, MEDIUM,
    { key: 'standard_id', label: 'Reference', type: 'record', required: true, wide: true, hint: 'Limits for water; natural amounts for soil and sediment.', record: { path: () => '/standards', params: (v) => ({ medium: v.medium === 'solid' ? 'soil' : 'water' }), name: (s) => `${s.name} (${s.issuing_authority})` } },
    { key: 'name', label: 'Name', wide: true, hint: 'Leave empty for a name with the date.' },
  ],
}
const RESULTS = {
  path: 'index-results', icon: Calculator, title: 'Results', one: 'result', project: true, noActions: true, name: (r) => r.classification,
  columns: [
    ['Sample', (r) => r.sample?.sample_code], ['Site', (r) => r.sampling_site?.site_name], ['Index', (r) => <span title={r.pollution_index?.name}>{r.pollution_index?.code}</span>], ['Metal', (r) => r.metal ?? 'All'],
    ['Value', (r, p) => <span className="tabular-nums">{fmtNumber(r.result_value, p, 4)}</span>], ['Class', (r) => r.classification], ['Reference', (r) => r.reference],
  ],
}

export function IndicesPage() {
  const { user } = useOutletContext()
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Calculator} title="Pollution indices" desc="HPI and HEI for water; PLI, CF, Igeo and EF for soil and sediment; Nemerow for both. Calculated for every sample with approved results." />
      <Tabs label="Pollution indices" tabs={[['results', 'Results', <RecordPage key="r" embedded config={RESULTS} />], ...(can(user, 'analyses.view') ? [['calculations', 'Calculations', <RecordPage key="c" embedded config={RUNS} fixedParams={{ analysis_type: 'pollution_index' }} />]] : [])]} />
    </div>
  )
}
