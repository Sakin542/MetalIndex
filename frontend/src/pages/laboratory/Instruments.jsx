import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { Gauge, Plus } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useDebouncedInput, useListParams } from '../../hooks/useListParams.js'
import { useLaboratoryLive, useLaboratoryOptions } from '../../hooks/useLaboratory.js'
import { daysBetween, dueText, INSTRUMENT_STATES, instrumentPath } from '../../lib/laboratory.js'
import { fmtDay } from '../../lib/research.js'
import { BTN, Empty, PANEL, SearchBox, Table } from '../../components/dashboard/ui.jsx'
import { Loadable } from '../../components/access/ui.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { Pick } from '../../components/samples/parts.jsx'
import InstrumentDialog from '../../components/laboratory/InstrumentDialog.jsx'
import { InstrumentState, NotSet, Warning } from '../../components/laboratory/parts.jsx'

/** Next calibration or maintenance, with what is late or soon. */
export function Due({ on, late, interval, today, warn }) {
  const { p } = useWorkspace()
  if (!on) return <NotSet>{interval ? 'Nothing recorded yet' : 'Interval not set'}</NotSet>
  const text = `${fmtDay(on, p)}, ${dueText(on, today)}`
  return late || daysBetween(today, on) <= warn ? <Warning>{late ? 'Late: ' : 'Due soon: '}{text}</Warning> : text
}

export default function Instruments({ laboratory: l }) {
  const { readOnly } = useWorkspace()
  const navigate = useNavigate()
  const [f, set] = useListParams({ search: '', state: '' })
  const [text, setText] = useDebouncedInput(f.search, (search) => set({ search }))
  const request = useApi(`/laboratories/${l.id}/instruments`, { search: f.search, state: f.state }, l.id)
  useLaboratoryLive(request.refresh, (m) => m.kind === 'instrument' && m.laboratory_id === l.id)
  const warn = useLaboratoryOptions().data?.settings.laboratory_warning_days ?? 30
  const [adding, setAdding] = useState(false)
  const change = l.can.manage && !readOnly && l.status !== 'archived'
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap items-center gap-2.5 [&>select]:w-full sm:[&>select]:w-auto"><SearchBox value={text} onChange={setText} placeholder="Search name or number" /><Pick label="State" all="All but retired" value={f.state} list={INSTRUMENT_STATES} onChange={(state) => set({ state })} /></div>
        {change && <button type="button" className={BTN} onClick={() => setAdding(true)}><Plus className="h-4 w-4" aria-hidden="true" /> New instrument</button>}
      </div>
      <section className={`${PANEL} overflow-hidden`}>
        <Loadable request={request} empty={<Empty icon={Gauge} title={f.search || f.state ? 'No instrument matches' : 'No instruments yet'}>{f.search || f.state ? 'Change the filters.' : 'They are added by a manager of the laboratory.'}</Empty>}>
          {(rows) => (
            <Table
              heads={['Instrument', 'State', 'Type', 'Serial number', 'Room', 'Responsible', 'Next calibration']}
              rows={rows.map((i) => [i.id, [
                <span key="n"><Link to={instrumentPath(i.id)} className={`${LINK} wrap-anywhere`}>{i.name}</Link><span className="block text-[12px] text-ink/70">{i.instrument_code}</span></span>, <InstrumentState key="s" value={i.state} />, <span key="t">{i.instrument_type}<span className="block text-[12px] text-ink/70">{[i.manufacturer, i.model].filter(Boolean).join(' ')}</span></span>,
                i.serial_number ?? <NotSet key="x">None{i.no_serial_reason && `: ${i.no_serial_reason}`}</NotSet>, i.room, i.responsible?.name, <span key="d" className="flex flex-col gap-1"><Due on={i.next_calibration_date} late={i.late} interval={i.calibration_interval_days} today={i.today} warn={warn} />{i.last_calibration_result === 'failed' && <Warning>The last calibration failed</Warning>}</span>,
              ]])}
            />
          )}
        </Loadable>
      </section>
      <p className="text-[12.5px] text-ink/70">The state is what people record here. MetalIndex is not connected to the instruments.</p>
      {adding && <InstrumentDialog laboratoryId={l.id} onClose={() => setAdding(false)} onDone={({ data }) => navigate(instrumentPath(data.id))} />}
    </div>
  )
}
