import { useState } from 'react'
import { CalendarClock, Hand, Trash2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useListParams } from '../../hooks/useListParams.js'
import { useCustodyLive, useServerNow } from '../../hooks/useTracking.js'
import { fmtDay } from '../../lib/research.js'
import { Empty, PageHeader, PANEL, today } from '../../components/dashboard/ui.jsx'
import { Loadable, Pagination, Section } from '../../components/access/ui.jsx'
import { ProjectFilter } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState, Pick } from '../../components/samples/parts.jsx'
import { DISPOSAL_STATES, DisposalTable } from '../../components/custody/DisposalTable.jsx'
import { Mark, NeedsConnection, useMessage } from '../../components/custody/parts.jsx'
import { ContainerTable } from '../../components/tracking/parts.jsx'

export default function DisposalPage() {
  const { p } = useWorkspace()
  const [params, setParams] = useListParams({ state: '', project_id: '' })
  const [page, setPage] = useState(1)
  const request = useApi('/disposals', params, 'disposals')
  const ending = useApi('/storage-ending', { page }, 'ending')
  const live = useCustodyLive(() => { request.refresh(); ending.refresh() }, (m) => ['disposal', 'custody', 'transfer'].includes(m.type))
  const now = useServerNow(ending.meta?.server_time)
  const { say, notice } = useMessage()
  const days = ending.meta?.keep_days
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Trash2} title="Disposal" desc="One person asks, another one approves, then it is recorded. Ask for it on the custody page of the sample." />
      <NeedsConnection live={live} />
      {notice}
      <section aria-label="Disposals" className={PANEL}>
        <div className="flex flex-wrap items-center gap-3 border-b border-ink/10 p-4">
          <div className="w-full sm:w-52"><Pick label="State" all="All states" value={params.state} list={Object.entries(DISPOSAL_STATES).map(([value, [label]]) => [value, label])} onChange={(state) => setParams({ state })} /></div>
          <ProjectFilter value={params.project_id} onChange={(id) => setParams({ project_id: id })} />
          <LiveState live={live} />
        </div>
        <Loadable request={request} empty={<Empty icon={Trash2} title="No disposals found" />}>{(rows) => <DisposalTable rows={rows} onDone={({ message }) => { say(message); request.refresh() }} />}</Loadable>
        <Pagination meta={request.meta} onPage={(n) => setParams({ page: n })} />
      </section>
      <Section icon={CalendarClock} title="Keep-until date ends soon">
        <Loadable request={ending}>
          {(rows) => (days === null ? <Empty icon={CalendarClock} title="No number of days is set">An owner or administrator can set how long samples are kept, in the settings of the organization.</Empty> : rows.length === 0 ? <Empty icon={CalendarClock} title="Nothing ends within 30 days">Samples are kept for {days} days after the collection.</Empty> : (
            <ContainerTable rows={rows} now={now} columns={['type', 'holder', 'status']} after={[['Keep until', (c) => <span className={c.keep_until <= today() ? 'font-semibold text-[#9a4a06]' : ''}>{fmtDay(c.keep_until, p)}{c.keep_until <= today() && ', over'}</span>], ['Hold', (c) => c.on_hold && <Mark icon={Hand} tone="orange">On hold</Mark>]]} />
          ))}
        </Loadable>
        <p className="border-t border-ink/8 px-4 py-3 text-[12.5px] text-ink/75 sm:px-5">Nothing is disposed of automatically.</p>
        {ending.meta?.current_page && <Pagination meta={ending.meta} onPage={setPage} />}
      </Section>
    </div>
  )
}
