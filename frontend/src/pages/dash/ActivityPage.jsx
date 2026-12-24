import { useState } from 'react'
import { Download, History } from 'lucide-react'
import { useDB } from '../../data/store.js'
import { BTN_GHOST, Empty, INPUT, PANEL, PageHeader, SearchBox, download, toCSV, today } from '../../components/dashboard/ui.jsx'
import ActivityList from '../../components/dashboard/ActivityList.jsx'

const KINDS = [
  ['all', 'All activity'],
  ['projects', 'Projects'],
  ['sites', 'Sampling sites'],
  ['samples', 'Samples'],
  ['measurements', 'Lab results'],
  ['users', 'Team'],
  ['references', 'Reference values'],
  ['data', 'Data resets'],
]

const COLUMNS = [
  ['at', 'time'],
  ['by', 'user'],
  ['action', 'action'],
  ['kind', 'area'],
  ['text', 'description'],
]

export default function ActivityPage() {
  const { activity } = useDB()
  const [q, setQ] = useState('')
  const [kind, setKind] = useState('all')
  const rows = activity.filter((a) => (kind === 'all' || a.kind === kind) && `${a.text} ${a.by}`.toLowerCase().includes(q.toLowerCase()))

  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={History} title="Activity" desc="The last 200 changes to the data in this browser, updated live.">
        <button type="button" className={BTN_GHOST} disabled={!rows.length} onClick={() => download(`metalindex-activity-${today()}.csv`, toCSV(rows, COLUMNS))}>
          <Download className="h-4 w-4" /> Export CSV
        </button>
      </PageHeader>

      <div className={PANEL}>
        <div className="flex flex-col gap-2 border-b border-ink/8 p-4 sm:flex-row sm:items-center sm:justify-between">
          <SearchBox value={q} onChange={setQ} placeholder="Search activity" />
          <select value={kind} onChange={(e) => setKind(e.target.value)} className={`${INPUT} sm:w-44`} aria-label="Filter by area">
            {KINDS.map(([k, label]) => (
              <option key={k} value={k}>
                {label}
              </option>
            ))}
          </select>
        </div>
        {rows.length ? (
          <ActivityList entries={rows} />
        ) : (
          <Empty icon={History} title={activity.length ? 'No matching activity' : 'No activity yet'}>
            {activity.length ? 'Try a different search or area.' : 'Changes to projects, sites, samples and results are listed here as they happen.'}
          </Empty>
        )}
      </div>
    </div>
  )
}
