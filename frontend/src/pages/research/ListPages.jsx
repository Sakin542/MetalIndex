import { Link } from 'react-router-dom'
import { Barcode, Microscope, TestTube } from 'lucide-react'
import { can } from '../../lib/access.js'
import { BTN_GHOST, PageHeader } from '../../components/dashboard/ui.jsx'
import RecordPage, { Tabs } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { CITATIONS, DATASETS, INSTRUMENTS, LABORATORIES, MEASUREMENTS, METHODS, NOTES, PROJECTS, QAQC, SAMPLES, SITES, TASKS, TRANSFERS } from './modules.jsx'

// Pages that are one list, or a few lists in tabs.
const CONFIGS = { projects: PROJECTS, 'sampling-sites': SITES, measurements: MEASUREMENTS, qaqc: QAQC, datasets: DATASETS, 'research-notes': NOTES, citations: CITATIONS, tasks: TASKS }

export function ListPage({ page }) {
  return <RecordPage config={CONFIGS[page]} />
}

export function SamplesPage() {
  const { user } = useWorkspace()
  const labels = (params) => can(user, 'samples.print_labels') && (
    <Link to={`/dashboard/samples/labels?${new URLSearchParams(Object.entries(params).filter(([k, v]) => v && k !== 'page'))}`} className={BTN_GHOST}><Barcode className="h-4 w-4" aria-hidden="true" /> Print labels</Link>
  )
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={TestTube} title="Samples" desc={SAMPLES.desc} />
      <Tabs label="Samples" tabs={[['samples', 'Samples', <RecordPage key="s" embedded config={SAMPLES} header={labels} />], ['transfers', 'Transfers', <RecordPage key="t" embedded config={TRANSFERS} />]]} />
    </div>
  )
}

export function LaboratoriesPage() {
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Microscope} title="Laboratories" desc="Laboratories of the organization with their instruments and methods." />
      <Tabs label="Laboratories" tabs={[['laboratories', 'Laboratories', LABORATORIES], ['instruments', 'Instruments', INSTRUMENTS], ['methods', 'Methods', METHODS]].map(([key, label, config]) => [key, label, <RecordPage key={key} embedded config={config} />])} />
    </div>
  )
}
