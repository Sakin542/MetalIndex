import { Link } from 'react-router-dom'
import { PackagePlus, Truck } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { useCustodyLive } from '../../hooks/useTracking.js'
import { can } from '../../lib/access.js'
import { CUSTODY, STATES, TYPES } from '../../lib/custody.js'
import { BTN, Empty, PageHeader, PANEL, SearchBox } from '../../components/dashboard/ui.jsx'
import { Loadable, Pagination } from '../../components/access/ui.jsx'
import { ProjectFilter } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState, Pick } from '../../components/samples/parts.jsx'
import { NeedsConnection, TransferTable } from '../../components/custody/parts.jsx'

/** All transfers of a project. What waits for one person is on My custody. */
export default function TransfersPage() {
  const { user, readOnly } = useWorkspace()
  const [{ project_id: projectId, ...params }, setParams] = useListParams({ project_id: '', state: '', type: '', search: '' })
  const [search, setSearch] = useDebouncedInput(params.search, (text) => setParams({ search: text }))
  const request = useApi(projectId ? `/projects/${projectId}/transfers` : null, params, projectId)
  const live = useCustodyLive(request.refresh, (m) => m.type === 'transfer')
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Truck} title="Transfers" desc="Who sends which containers to whom, and what was accepted.">
        {can(user, 'samples.transfer') && !readOnly && <Link to={`${CUSTODY}/new-transfer`} className={BTN}><PackagePlus className="h-4 w-4" aria-hidden="true" /> New transfer</Link>}
      </PageHeader>
      <NeedsConnection live={live} />
      <section aria-label="Transfers" className={PANEL}>
        <div className="flex flex-wrap items-center gap-3 border-b border-ink/10 p-4">
          <div className="w-full sm:w-56"><ProjectFilter required value={projectId} onChange={(id) => setParams({ project_id: id })} /></div>
          <div className="w-full sm:w-44"><Pick label="State" all="All states" value={params.state} list={STATES} onChange={(state) => setParams({ state })} /></div>
          <div className="w-full sm:w-44"><Pick label="Type" all="All types" value={params.type} list={TYPES} onChange={(type) => setParams({ type })} /></div>
          <SearchBox value={search} onChange={setSearch} placeholder="Transfer number" />
          <LiveState live={live} />
        </div>
        {!projectId ? <Empty icon={Truck} title="Choose a project">Transfers that you sent or that wait for you are on <Link to={`${CUSTODY}/mine`} className="font-semibold text-leaf-700 underline">My custody</Link>.</Empty> : (
          <Loadable request={request} empty={<Empty icon={Truck} title="No transfers found">{params.state || params.type || params.search ? 'Change the filters.' : 'They appear here when somebody of the project prepares one.'}</Empty>}>
            {(rows) => <TransferTable rows={rows} />}
          </Loadable>
        )}
        <Pagination meta={request.meta} onPage={(page) => setParams({ page })} />
      </section>
    </div>
  )
}
