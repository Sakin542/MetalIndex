import { useState } from 'react'
import { Link } from 'react-router-dom'
import { ArrowRightLeft, SquareKanban } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useListParams } from '../../hooks/useListParams.js'
import { collectedOf, depthOf, plannedOf, SAMPLES_HOME, typeName } from '../../lib/samples.js'
import { labelOf, SAMPLE_STATUS } from '../../lib/research.js'
import { BTN_GHOST, PageHeader } from '../../components/dashboard/ui.jsx'
import { Loadable, Notice } from '../../components/access/ui.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import SampleFilters from '../../components/samples/SampleFilters.jsx'
import { HoldingLeft, LiveState, SampleStatus, SampleTabs, StatusDialog, useNow, useSampleOptions, useSamplesLive } from '../../components/samples/parts.jsx'

const PATH = ['planned', 'collected', 'stored', 'sent_to_laboratory', 'received', 'in_analysis', 'completed']

function Card({ sample: s, p, now, hours, movable, onMove, onDrag }) {
  return (
    <li draggable={movable} onDragStart={(e) => { e.dataTransfer.setData('text/plain', String(s.id)); e.dataTransfer.effectAllowed = 'move'; onDrag(s) }} onDragEnd={() => onDrag(null)} className={`flex min-h-44 flex-col rounded-lg border border-ink/12 bg-white p-3 text-[12.5px] text-ink ${movable ? 'cursor-grab active:cursor-grabbing' : ''}`}>
      <Link to={`${SAMPLES_HOME}/${s.id}`} draggable={false} className={`${LINK} wrap-anywhere`}>{s.sample_code}</Link>
      <span className="wrap-anywhere">{s.sampling_site.site_name}</span>
      <span className="text-ink/70">{[typeName(s.sample_type), depthOf(s, p)].filter(Boolean).join(', ')}</span>
      <span className="text-ink/70">{collectedOf(s, p) ?? (plannedOf(s, p) ? `Planned for ${plannedOf(s, p)}` : 'No date planned')}</span>
      <HoldingLeft sample={s} now={now} warnHours={hours} />
      {movable && <button type="button" className={`${BTN_GHOST} mt-auto w-full px-2! py-1.5!`} aria-label={`Change the status of ${s.sample_code}`} onClick={() => onMove(s)}><ArrowRightLeft className="h-4 w-4" aria-hidden="true" /> Change status</button>}
    </li>
  )
}

/** Samples in columns by status. A card can be dragged, or moved with its button. */
export default function SampleBoard() {
  const { p, summary: menu } = useWorkspace()
  const [params, setParams] = useListParams({ search: '', project_id: '', sample_type: '' })
  const { page: _page, ...filters } = params
  const request = useApi('/samples/board', filters)
  const live = useSamplesLive(filters.project_id, request.refresh)
  const options = useSampleOptions(null).data
  const now = useNow()
  const [dragged, setDragged] = useState(null)
  const [over, setOver] = useState(null)
  const [dialog, setDialog] = useState(null)
  const [result, setResult] = useState({ ok: true, message: '' })
  const nextOf = (sample) => options?.statuses.find((s) => s.value === sample.status)?.next ?? []
  const drop = (to) => (e) => {
    e.preventDefault()
    setOver(null)
    const sample = dragged
    setDragged(null)
    if (!sample || sample.status === to) return
    if (nextOf(sample).includes(to)) return setDialog({ sample, to })
    const possible = nextOf(sample).map((s) => labelOf(SAMPLE_STATUS, s)).join(', ')
    setResult({ ok: false, message: `${sample.sample_code} cannot go from ${labelOf(SAMPLE_STATUS, sample.status)} to ${labelOf(SAMPLE_STATUS, to)} here. ${possible ? `Possible: ${possible}.` : 'Its next step is set by a transfer or the laboratory.'}` })
  }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={SquareKanban} title="Status board" desc={<LiveState live={live} />} />
      <SampleTabs />
      <SampleFilters short params={params} setParams={setParams} />
      <Notice ok={result.ok}>{result.message}</Notice>
      <Loadable request={request}>
        {(columns) => (
          <div className="overflow-x-auto pb-3" tabIndex={0} role="region" aria-label="Columns by status">
            <ol className="flex min-w-max items-stretch gap-3">
              {columns.filter((c) => PATH.includes(c.status) || c.count > 0).map((c) => {
                const allowed = dragged && nextOf(dragged).includes(c.status)
                return (
                  <li
                    key={c.status} onDragOver={(e) => { if (dragged) { e.preventDefault(); setOver(c.status) } }} onDragLeave={() => setOver(null)} onDrop={drop(c.status)}
                    className={`flex w-64 flex-col rounded-xl border bg-[#f4f8f0] p-2.5 ${over === c.status && dragged ? (allowed ? 'border-leaf-600 ring-2 ring-leaf-600/30' : 'border-red-400') : 'border-ink/12'}`}
                  >
                    <h2 className="flex items-center justify-between gap-2 px-1 pb-2 text-[13px] text-ink"><SampleStatus value={c.status} /><strong className="tabular-nums" aria-label={`${c.count} samples`}>{c.count}</strong></h2>
                    {c.samples.length === 0 ? <p className="px-1 py-6 text-center text-[12.5px] text-ink/65">No samples</p> : (
                      <ul className="space-y-2">
                        {c.samples.map((s) => <Card key={s.id} sample={s} p={p} now={now} hours={options?.holding_warning_hours} movable={s.can.update && nextOf(s).length > 0} onMove={(sample) => setDialog({ sample })} onDrag={setDragged} />)}
                      </ul>
                    )}
                    {c.count > c.samples.length && <Link to={`${SAMPLES_HOME}?${new URLSearchParams({ status: c.status, ...Object.fromEntries(Object.entries(filters).filter(([, v]) => v)) })}`} className={`${LINK} mt-2 px-1 text-[12.5px]`}>All {c.count} in the list</Link>}
                  </li>
                )
              })}
            </ol>
          </div>
        )}
      </Loadable>
      {dialog && (
        <StatusDialog
          sample={dialog.sample} to={dialog.to} statuses={options.statuses} next={nextOf(dialog.sample)} onStale={request.refresh} onClose={() => setDialog(null)}
          onDone={({ message }) => { setDialog(null); setResult({ ok: true, message }); request.refresh(); menu.reload() }}
        />
      )}
    </div>
  )
}
