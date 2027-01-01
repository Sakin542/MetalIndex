import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Inbox, LayoutDashboard, PackageOpen, PackagePlus, PackageX, Send, StickyNote } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useListParams } from '../../hooks/useListParams.js'
import { useCustodyLive, useServerNow } from '../../hooks/useTracking.js'
import { can } from '../../lib/access.js'
import { BOXES, CUSTODY, CUSTODY_STATES, receiptPath, transferPath } from '../../lib/custody.js'
import { TYPES as SAMPLE_TYPES } from '../../lib/samples.js'
import { BTN, BTN_GHOST, Empty, Field, INPUT, PageHeader, PANEL } from '../../components/dashboard/ui.jsx'
import { Loadable, Pagination, Section } from '../../components/access/ui.jsx'
import { Options } from '../../components/organization/parts.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState, Pick, useSampleOptions } from '../../components/samples/parts.jsx'
import { CustodyState, NeedsConnection, ProblemList, TransferTable, useMessage } from '../../components/custody/parts.jsx'
import { ContainerTable, useTrackingOptions } from '../../components/tracking/parts.jsx'

const NONE = { project: '', laboratory: '', show: 'waiting', sampling_site_id: '', sample_type: '', holder: '', laboratory_id: '', state: '', from: '', to: '' }

/** What is open for one project or one laboratory. */
export function CustodyBoard() {
  const { user } = useWorkspace()
  const [params, setParams] = useListParams(NONE)
  const { project, laboratory, ...filter } = params
  const projects = useApi('/projects', { per_page: 100 }, 'projects', { live: false }).data ?? []
  const laboratories = useApi(can(user, 'laboratories.view') ? '/custody-laboratories' : null, {}, 'laboratories', { live: false }).data ?? []
  const own = laboratories.filter((l) => l.can.board)
  const scope = project ? `/projects/${project}` : laboratory ? `/laboratories/${laboratory}` : null
  const request = useApi(scope && `${scope}/custody-board`, filter, scope)
  const live = useCustodyLive(request.refresh)
  const now = useServerNow(request.meta?.server_time)
  const sites = useSampleOptions(project || null).data?.sites ?? []
  const people = useTrackingOptions(project || null).data?.holders ?? []
  const { say, notice } = useMessage()
  const filtered = ['sampling_site_id', 'sample_type', 'holder', 'laboratory_id', 'state', 'from', 'to'].some((name) => params[name])
  const board = request.data
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={LayoutDashboard} title="Custody board" desc="Who has the containers now, and what is open. The place is the last one that was recorded, not a GPS position." />
      <NeedsConnection live={live} />
      {notice}
      <section aria-label="Filters" className={`${PANEL} space-y-3 p-4`}>
        <div className="flex flex-wrap items-center gap-3">
          <div className="w-full sm:w-80">
            <select aria-label="Project or laboratory" value={project ? `p${project}` : laboratory ? `l${laboratory}` : ''} onChange={(e) => setParams({ ...NONE, show: params.show, [e.target.value[0] === 'l' ? 'laboratory' : 'project']: e.target.value.slice(1) })} className={INPUT}>
              <option value="">Choose a project or laboratory</option>
              {projects.length > 0 && <optgroup label="Projects"><Options list={projects.map((x) => [`p${x.id}`, x.name])} /></optgroup>}
              {own.length > 0 && <optgroup label="Laboratories"><Options list={own.map((x) => [`l${x.id}`, x.name])} /></optgroup>}
            </select>
          </div>
          <LiveState live={live} />
          {filtered && <button type="button" className={BTN_GHOST} onClick={() => setParams({ ...NONE, project, laboratory, show: params.show })}>Clear filters</button>}
        </div>
        {scope && (
          <div className="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4">
            {project && <Pick label="Site" all="All sites" value={params.sampling_site_id} list={sites.map((s) => [String(s.id), `${s.site_name} (${s.site_code})`])} onChange={(v) => setParams({ sampling_site_id: v })} />}
            <Pick label="Type" all="All types" value={params.sample_type} list={SAMPLE_TYPES.filter(([value]) => value !== 'water')} onChange={(v) => setParams({ sample_type: v })} />
            {project && <Pick label="Holder" all="All holders" value={params.holder} list={people.map((x) => [String(x.id), x.name])} onChange={(v) => setParams({ holder: v })} />}
            {project && laboratories.length > 0 && <Pick label="Laboratory" all="All laboratories" value={params.laboratory_id} list={laboratories.map((l) => [String(l.id), l.name])} onChange={(v) => setParams({ laboratory_id: v })} />}
            <Pick label="Custody" all="All states" value={params.state} list={CUSTODY_STATES} onChange={(v) => setParams({ state: v })} />
            {['from', 'to'].map((name) => <Field key={name} label={`Collected ${name}`}><input type="date" value={params[name]} onChange={(e) => setParams({ [name]: e.target.value })} className={INPUT} /></Field>)}
          </div>
        )}
      </section>
      {!scope ? <section className={PANEL}><Empty icon={LayoutDashboard} title="Choose a project or laboratory">What is with you is on <Link to={`${CUSTODY}/mine`} className="font-semibold text-leaf-700 underline">My custody</Link>.</Empty></section> : (
        <>
          <div role="group" aria-label="Show" className="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-ink/12 bg-ink/12 sm:grid-cols-5">
            {Object.entries(BOXES).map(([key, label]) => (
              <button key={key} type="button" aria-pressed={params.show === key} onClick={() => setParams({ show: key })} className={`flex min-h-20 flex-col justify-between px-3.5 py-3 text-left text-[13px] text-ink focus-visible:-outline-offset-2 ${params.show === key ? 'bg-mint font-semibold' : 'bg-white hover:bg-mint/60'}`}><span>{label}</span><span className={`font-display text-[24px] font-semibold leading-none tabular-nums ${board && ['late', 'problems'].includes(key) && board.counts[key] ? 'text-[#9a4a06]' : ''}`}>{board ? board.counts[key] : '…'}</span></button>
            ))}
          </div>
          <section aria-label={BOXES[params.show] ?? 'List'} className={PANEL}>
            <Loadable request={request}>
              {({ rows, kind }) => (rows.length === 0 ? <Empty icon={PackageOpen} title={filtered ? 'Nothing fits these filters' : `${BOXES[params.show]}: nothing`} /> : kind === 'transfer' ? <TransferTable rows={rows} to={(t) => (laboratory && params.show === 'to_receive' ? receiptPath(t.id) : transferPath(t.id))} />
                : kind === 'problem' ? <ProblemList rows={rows} withSample /> : <ContainerTable rows={rows} now={now} columns={['holder', 'since', 'holding', 'status']} after={[['Custody', (c) => <CustodyState value={c.custody_state} />]]} />)}
            </Loadable>
            <Pagination meta={request.meta?.total === undefined ? null : request.meta} onPage={(page) => setParams({ page })} />
          </section>
        </>
      )}
    </div>
  )
}

/** Everything that is with the person, and what waits for them. */
export function MyCustody() {
  const { user, readOnly } = useWorkspace()
  const request = useApi('/me/custody', {}, 'mine')
  const live = useCustodyLive(request.refresh)
  const now = useServerNow(request.meta?.server_time)
  const [all, setAll] = useState(false)
  const d = request.data
  const lists = d && [['waiting', Inbox, 'Waiting for you', 'Nothing waits for your acceptance', (t) => (t.to_laboratory_receipt ? receiptPath(t.id) : transferPath(t.id))], ['sent', Send, 'Sent by you, not accepted yet', 'You have no open transfers'], ['drafts', StickyNote, 'Your drafts', 'No drafts']]
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={PackageOpen} title="My custody" desc={<LiveState live={live} />}>{can(user, 'samples.transfer') && !readOnly && <Link to={`${CUSTODY}/new-transfer`} className={BTN}><PackagePlus className="h-4 w-4" aria-hidden="true" /> New transfer</Link>}</PageHeader>
      <NeedsConnection live={live} />
      <Loadable request={request}>
        {() => (
          <div className="space-y-5">
            {lists.map(([key, Icon, title, none, to]) => <Section key={key} icon={Icon} title={`${title} (${d[key].length})`}>{d[key].length === 0 ? <Empty icon={Icon} title={none} /> : <TransferTable rows={d[key]} to={to} />}</Section>)}
            <Section icon={PackageOpen} title={`You are responsible for (${d.held_count})`}>
              {d.held.length === 0 ? <Empty icon={PackageX} title="No containers are with you" /> : <ContainerTable rows={all ? d.held : d.held.slice(0, 50)} now={now} columns={['place', 'since', 'holding', 'status']} after={[['Custody', (c) => <CustodyState value={c.custody_state} />], ['Transfer', (c) => c.transfer && <Link to={transferPath(c.transfer.id)} className="font-semibold text-leaf-700 underline">{c.transfer.number}</Link>]]} />}
              {!all && d.held.length > 50 && <p className="border-t border-ink/8 p-3 text-center"><button type="button" className={BTN_GHOST} onClick={() => setAll(true)}>Show all {d.held.length}</button></p>}
              {d.held_count > d.held.length && <p className="border-t border-ink/8 px-4 py-3 text-[12.5px] text-ink/75">The newest {d.held.length} are shown. Use the custody board to find the others.</p>}
            </Section>
          </div>
        )}
      </Loadable>
    </div>
  )
}
