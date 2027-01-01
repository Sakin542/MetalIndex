import RecordPage from '../../components/research/RecordPage.jsx'
import { CITATIONS, DATASETS, MEASUREMENTS, NOTES, QAQC, TASKS } from './modules.jsx'

// Pages that are one list, or a few lists in tabs.
const CONFIGS = { measurements: MEASUREMENTS, qaqc: QAQC, datasets: DATASETS, 'research-notes': NOTES, citations: CITATIONS, tasks: TASKS }

export function ListPage({ page }) {
  return <RecordPage config={CONFIGS[page]} />
}
