import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Download, FileText, Plus } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { useLaboratoryLive } from '../../hooks/useLaboratory.js'
import { reportPath } from '../../lib/laboratory.js'
import { BTN, BTN_GHOST, Empty, PANEL, SearchBox } from '../../components/dashboard/ui.jsx'
import { Loadable, Pagination } from '../../components/access/ui.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { useMessage } from '../../components/custody/parts.jsx'
import ReportDialog from '../../components/laboratory/ReportDialog.jsx'
import { exportList, ReportTable } from '../../components/laboratory/ReportTable.jsx'

export default function Reports({ laboratory: l }) {
  const { readOnly } = useWorkspace()
  const navigate = useNavigate()
  const [f, set] = useListParams({ search: '', state: '' })
  const [text, setText] = useDebouncedInput(f.search, (search) => set({ search }))
  const request = useApi(`/laboratories/${l.id}/reports`, f, l.id)
  useLaboratoryLive(request.refresh, (m) => m.kind === 'report' && m.laboratory_id === l.id)
  const { say, notice } = useMessage()
  const [adding, setAdding] = useState(false)
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap items-center gap-2.5 [&>select]:w-full sm:[&>select]:w-auto"><SearchBox value={text} onChange={setText} placeholder="Search number or customer" /><ReportTable.States value={f.state} onChange={(state) => set({ state })} /></div>
        <span className="btn-row"><button type="button" className={BTN_GHOST} onClick={() => exportList({ ...f, laboratory_id: l.id }, say)}><Download className="h-4 w-4" aria-hidden="true" /> CSV</button>{l.can.work && !readOnly && l.status !== 'archived' && <button type="button" className={BTN} onClick={() => setAdding(true)}><Plus className="h-4 w-4" aria-hidden="true" /> New report</button>}</span>
      </div>
      {notice}
      <section className={`${PANEL} overflow-hidden`}>
        <Loadable request={request} empty={<Empty icon={FileText} title={f.search || f.state ? 'No report matches' : 'No reports yet'}>{f.search || f.state ? 'Change the filters.' : l.can.work ? 'Write down the report and add its PDF.' : 'You see the reports of your projects here.'}</Empty>}>
          {(rows) => <><ReportTable rows={rows} withLaboratory={false} /><Pagination meta={request.meta} onPage={(page) => set({ page })} /></>}
        </Loadable>
      </section>
      {adding && <ReportDialog laboratoryId={l.id} onClose={() => setAdding(false)} onDone={({ data }) => navigate(reportPath(data.id))} />}
    </div>
  )
}
