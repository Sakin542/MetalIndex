import { useCallback, useRef, useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { CheckCircle2, CircleHelp, ClipboardCheck, Clock, ListChecks, Loader2, Lock, PackageOpen, Plus, Printer, RotateCcw, SearchX, Undo2, XCircle } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useScanSound } from '../../hooks/useScanner.js'
import { useTrackingLive } from '../../hooks/useTracking.js'
import { api, apiError } from '../../lib/api.js'
import { can as may } from '../../lib/access.js'
import { fmtTime, SAMPLE_STATUS } from '../../lib/research.js'
import { newKey, SAMPLES_HOME, typeName, TYPES } from '../../lib/samples.js'
import { showCode } from '../../lib/tracking.js'
import { CUSTODY, placePath } from '../../lib/custody.js'
import { Badge, BTN, BTN_GHOST, DataTable, Empty, Field, ICON_BTN, PageHeader, PANEL, TD, TH } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, Loadable, Notice, Pagination, Section } from '../../components/access/ui.jsx'
import { FormDialog, Options } from '../../components/organization/parts.jsx'
import { LINK, ProjectFilter } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState, SampleStatus, useSampleOptions } from '../../components/samples/parts.jsx'
import CustodyDialog from '../../components/tracking/CustodyDialog.jsx'
import { useTrackingOptions } from '../../components/tracking/parts.jsx'
import Scanner from '../../components/tracking/Scanner.jsx'

const KIND = {
  check: { home: '/dashboard/check-lists', icon: ClipboardCheck, title: 'Check lists', one: 'check list', start: 'New check list', desc: 'Compare what is really there with what should be there.', none: 'No check lists yet' },
  stock: { home: `${CUSTODY}/stock-checks`, icon: ClipboardCheck },
  batch: { home: '/dashboard/batch-scan', icon: ListChecks, title: 'Batch scan', one: 'batch', start: 'New batch', desc: 'Scan many containers into a list, then record one action for all of them.', none: 'No batches yet' },
}
/** result -> [icon, sound, look] */
const RESULT = {
  found: [CheckCircle2, 'ok', 'text-leaf-700'], added: [CheckCircle2, 'ok', 'text-leaf-700'], repeat: [Undo2, 'repeat', 'text-[#9a4a06]'], unexpected: [CircleHelp, 'repeat', 'text-[#9a4a06]'],
  unused: [XCircle, 'bad', 'text-red-700'], other_project: [XCircle, 'bad', 'text-red-700'], removed: [XCircle, 'bad', 'text-red-700'],
}

function NewCheckList({ projectId, onDone, onClose }) {
  const options = useSampleOptions(projectId).data
  const key = useRef(newKey())
  const send = ({ name, ...filter }) => api.post(`/projects/${projectId}/check-lists`, { kind: 'check', name, request_key: key.current, expected: Object.fromEntries(Object.entries(filter).filter(([, value]) => value !== '')) }, { timeout: 60000 })
  return (
    <FormDialog title="New check list" submitLabel="Start" initial={{ name: '', sampling_visit_id: '', sampling_site_id: '', sample_type: '', status: '', location: '' }} send={send} onDone={onDone} onClose={onClose}>
      {({ errors, bind }) => (
        <>
          <Field label="Name" required error={errors.name}><input maxLength={100} placeholder="Fridge 2, before transport" {...bind('name')} /></Field>
          <p className="text-[13px] font-semibold text-ink">Which containers should be there?</p>
          <Notice>{errors.expected}</Notice>
          <div className="grid gap-3.5 sm:grid-cols-2">
            <Field label="Visit"><select {...bind('sampling_visit_id')}><option value="">All visits</option><Options list={(options?.visits ?? []).map((v) => [v.id, `${v.start_date}, ${v.plan}`])} /></select></Field>
            <Field label="Site"><select {...bind('sampling_site_id')}><option value="">All sites</option><Options list={(options?.sites ?? []).map((s) => [s.id, `${s.site_name} (${s.site_code})`])} /></select></Field>
            <Field label="Type"><select {...bind('sample_type')}><option value="">All types</option><Options list={TYPES} /></select></Field>
            <Field label="Status"><select {...bind('status')}><option value="">All statuses</option><Options list={SAMPLE_STATUS} /></select></Field>
          </div>
          <LocationField projectId={projectId} bind={bind} />
        </>
      )}
    </FormDialog>
  )
}

function LocationField({ projectId, bind }) {
  const places = useTrackingOptions(projectId).data?.locations ?? []
  return <Field label="Last known location"><select {...bind('location')}><option value="">All locations</option><Options list={places.map((name) => [name, name])} /></select></Field>
}

export function ListsPage({ kind }) {
  const { user, p, readOnly } = useWorkspace()
  const [search, setSearch] = useSearchParams()
  const projectId = search.get('project_id') ?? ''
  const [page, setPage] = useState(1)
  const [starting, setStarting] = useState(false)
  const [failure, setFailure] = useState('')
  const navigate = useNavigate()
  const words = KIND[kind]
  const request = useApi(projectId ? `/projects/${projectId}/check-lists` : null, { kind, page }, projectId)
  const mayStart = useTrackingOptions(projectId && may(user, 'samples.track') && !readOnly ? projectId : null).data?.can.track
  const live = useTrackingLive(projectId, request.refresh, (m) => m.type === 'list')
  const startBatch = () => {
    setFailure('')
    const name = `Batch ${new Date().toLocaleString('en-GB', { timeZone: p.timezone, dateStyle: 'medium', timeStyle: 'short' })}`
    api.post(`/projects/${projectId}/check-lists`, { kind: 'batch', name, request_key: newKey() }).then(({ data }) => navigate(`${words.home}/${data.data.id}`), (err) => setFailure(apiError(err).message))
  }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={words.icon} title={words.title} desc={words.desc}>
        {mayStart && <button type="button" className={BTN} onClick={kind === 'batch' ? startBatch : () => setStarting(true)}><Plus className="h-4 w-4" aria-hidden="true" /> {words.start}</button>}
      </PageHeader>
      <Notice>{failure}</Notice>
      <section aria-label="Project" className={`${PANEL} flex flex-wrap items-center gap-3 p-4`}><div className="w-full sm:w-72"><ProjectFilter required value={projectId} onChange={(id) => { setPage(1); setSearch(id ? { project_id: id } : {}, { replace: true }) }} /></div>{projectId && <LiveState live={live} />}</section>
      <section aria-label={words.title} className={PANEL}>
        {!projectId ? <Empty icon={words.icon} title="Choose a project" /> : (
          <Loadable request={request} empty={<Empty icon={words.icon} title={words.none}>{mayStart ? words.desc : 'They appear here when somebody of the project starts one.'}</Empty>}>
            {(rows) => (
              <div className="overflow-x-auto">
                <DataTable className="dash-table-small">
                  <thead className="border-b border-ink/8"><tr>{['Name', 'Status', kind === 'check' ? 'Found' : 'Scanned', ...(kind === 'check' ? ['Missing', 'Unexpected'] : []), 'Started by', 'Started'].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
                  <tbody className="divide-y divide-ink/6">
                    {rows.map((l) => (
                      <tr key={l.id}>
                        <td className={TD}><Link to={`${words.home}/${l.id}`} className={`${LINK} wrap-anywhere`}>{l.name}</Link></td>
                        <td className={TD}><Badge tone={l.status === 'open' ? 'green' : 'gray'}>{l.status === 'open' ? 'Open' : 'Closed'}</Badge></td>
                        {(kind === 'check' ? [`${l.counts.found} of ${l.counts.expected}`, l.counts.missing, l.counts.unexpected] : [l.counts.unexpected]).map((n, i) => <td key={i} className={`${TD} tabular-nums`}>{n}</td>)}
                        <td className={TD}>{l.created_by}</td>
                        <td className={TD}>{fmtTime(l.created_at, p)}</td>
                      </tr>
                    ))}
                  </tbody>
                </DataTable>
              </div>
            )}
          </Loadable>
        )}
        <Pagination meta={request.meta} onPage={setPage} />
      </section>
      {starting && <NewCheckList projectId={projectId} onDone={({ data }) => navigate(`${words.home}/${data.id}`)} onClose={() => setStarting(false)} />}
    </div>
  )
}

/** What this person scanned, and whether the server has it. */
function ScanLog({ rows, onRetry }) {
  return (
    <Section icon={Clock} title="Your scans">
      <ul className="max-h-80 divide-y divide-ink/6 overflow-y-auto">
        {rows.map((r) => {
          const [Icon, , look] = r.state === 'sending' ? [Loader2, null, 'text-ink/65'] : r.state === 'failed' ? RESULT.unused : RESULT[r.result]
          return (
            <li key={r.key} className="flex items-center gap-2.5 px-4 py-2.5 text-[13px] text-ink">
              <Icon className={`h-4.5 w-4.5 shrink-0 ${look} ${r.state === 'sending' ? 'animate-spin' : ''}`} aria-hidden="true" />
              <span className="min-w-0 flex-1 wrap-anywhere"><strong className={r.name ? '' : 'font-mono'}>{r.name ?? showCode(r.code)}</strong> <span className="block text-ink/75">{r.state === 'sending' ? 'Sending…' : r.state === 'failed' ? `Failed: ${r.message}` : r.message}</span></span>
              {r.state === 'failed' && <button type="button" className={BTN_GHOST} onClick={() => onRetry(r)}><RotateCcw className="h-4 w-4" aria-hidden="true" /> Retry</button>}
            </li>
          )
        })}
      </ul>
    </Section>
  )
}

const CHECK_TABS = [['missing', 'Missing'], ['found', 'Found'], ['unexpected', 'Unexpected']]
const TABS = { check: CHECK_TABS, stock: CHECK_TABS, batch: [['unexpected', 'Scanned']] }
const inTab = { missing: (i) => i.expected && !i.found_at, found: (i) => i.expected && i.found_at, unexpected: (i) => !i.expected }
const SHOWN = 100

function Items({ list, kind, canScan, onTake }) {
  const { p } = useWorkspace()
  const [tab, setTab] = useState(TABS[kind][0][0])
  const [more, setMore] = useState(1)
  const rows = list.items.filter(inTab[tab])
  if (tab !== 'missing') rows.sort((a, b) => new Date(b.found_at) - new Date(a.found_at))
  return (
    <section aria-label="Containers" className={PANEL}>
      {kind !== 'batch' && (
        <div role="group" aria-label="Show" className="grid grid-cols-3 gap-px border-b border-ink/12 bg-ink/12 [&>button:first-child]:rounded-tl-xl [&>button:last-child]:rounded-tr-xl">
          {CHECK_TABS.map(([key, label]) => (
            <button key={key} type="button" aria-pressed={tab === key} onClick={() => { setTab(key); setMore(1) }} className={`px-3 py-3 text-left text-[13px] focus-visible:-outline-offset-2 ${tab === key ? 'bg-mint font-semibold' : 'bg-white hover:bg-mint/60'} text-ink`}>
              <span className="block font-display text-[24px] font-semibold leading-none tabular-nums">{list.counts[key]}</span> {label}
            </button>
          ))}
        </div>
      )}
      {rows.length === 0 ? <Empty icon={KIND[kind].icon} title={{ missing: 'Nothing is missing', found: 'Nothing found yet', unexpected: kind === 'batch' ? 'Nothing scanned yet' : 'Nothing unexpected' }[tab]} /> : (
        <div className="overflow-x-auto">
          <DataTable className="dash-table-small">
            <thead className="border-b border-ink/8"><tr>{['Container', 'Type', 'Status', 'Holder', 'Last known location', ...(tab === 'missing' ? [] : ['Scanned by']), ...(canScan && tab !== 'missing' ? ['Undo'] : [])].map((h) => <th key={h} scope="col" className={TH}>{h}</th>)}</tr></thead>
            <tbody className="divide-y divide-ink/6">
              {rows.slice(0, more * SHOWN).map((i) => (
                <tr key={i.container_id}>
                  <td className={TD}><Link to={`${SAMPLES_HOME}/${i.sample_id}?tab=timeline`} className={`${LINK} wrap-anywhere`}>{i.sample_code}<span className="block text-[12px] font-normal text-ink/70">Container {i.number}</span></Link></td>
                  <td className={TD}>{typeName(i.sample_type)}</td>
                  <td className={TD}><SampleStatus value={i.status} /></td>
                  <td className={TD}>{i.holder?.name ?? '–'}</td>
                  <td className={`${TD} wrap-anywhere`}>{i.last_location ?? '–'}</td>
                  {tab !== 'missing' && <td className={TD}>{i.found_by}<span className="block text-[12px] text-ink/70">{fmtTime(i.found_at, p)}</span></td>}
                  {canScan && tab !== 'missing' && <td className={TD}><button type="button" className={ICON_BTN} aria-label={`Take back the scan of ${i.sample_code}, container ${i.number}`} title="Take back this scan" onClick={() => onTake(i)}><Undo2 className="h-4 w-4" aria-hidden="true" /></button></td>}
                </tr>
              ))}
            </tbody>
          </DataTable>
        </div>
      )}
      {rows.length > more * SHOWN && <p className="border-t border-ink/8 p-3 text-center"><button type="button" className={BTN_GHOST} onClick={() => setMore(more + 1)}>Show more ({rows.length - more * SHOWN})</button></p>}
      {list.hidden > 0 && <p className="border-t border-ink/8 px-4 py-3 text-[12.5px] text-ink/75">{list.hidden} more belong to samples that you cannot open. They are in the numbers.</p>}
    </section>
  )
}

function OpenList({ kind, request, list }) {
  const { user, readOnly } = useWorkspace()
  const words = KIND[kind]
  const sound = useScanSound()
  const [log, setLog] = useState([])
  const [dialog, setDialog] = useState(null)
  const [message, setMessage] = useState({ ok: true, text: '' })
  const [results, setResults] = useState(null)
  const options = useTrackingOptions(list.project_id).data
  const live = useTrackingLive(list.project_id ?? 'custody', request.refresh, (m) => (m.type === 'list' ? m.id === list.id && m.version > list.version : m.type !== 'label'))
  // An answer can arrive after a newer one: it must not take the page back.
  const put = useCallback((next) => request.mutate((old) => (old && old.version > next.version ? old : next)), [request.mutate]) // eslint-disable-line react-hooks/exhaustive-deps
  const canScan = list.can.scan && !readOnly
  const change = (key, patch) => setLog((rows) => rows.map((r) => (r.key === key ? { ...r, ...patch } : r)))
  const send = async ({ key, code }) => {
    change(key, { state: 'sending' })
    try {
      const { data } = await api.post(`/check-lists/${list.id}/scans`, { code })
      const { result, container, list: next } = data.data
      put(next)
      change(key, { state: 'saved', result, message: data.message, name: container && `${container.sample_code}, container ${container.number}` })
      sound.play(RESULT[result][1])
    } catch (err) {
      change(key, { state: 'failed', message: apiError(err).message })
      sound.play('bad')
      if (err.response?.status === 409) request.refresh()
    }
  }
  const take = (code) => {
    const row = { key: newKey(), code, state: 'sending' }
    setLog((rows) => [row, ...rows].slice(0, 100))
    send(row)
  }
  const undo = (item) => api.delete(`/check-lists/${list.id}/items/${item.container_id}`).then(({ data }) => { put(data.data); setMessage({ ok: true, text: data.message }) }, (err) => { setMessage({ ok: false, text: apiError(err).message }); request.refresh() })
  const last = log[0]
  const waiting = log.filter((r) => r.state !== 'saved').length
  const rows = list.items.map((i) => ({ id: i.container_id, number: i.number, holder: i.holder, sample: { sample_code: i.sample_code } }))
  const failed = results?.filter((r) => !r.ok) ?? []
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={words.icon} title={list.name} desc={<span className="flex flex-wrap items-center gap-x-4 gap-y-1"><Badge tone={list.status === 'open' ? 'green' : 'gray'}>{list.status === 'open' ? 'Open' : 'Closed'}</Badge><span>{list.place ? `${list.place.path}, started` : 'Started'} by {list.created_by}</span><LiveState live={live} /></span>}>
        <Link to={list.place ? `${words.home}?place_id=${list.place.id}` : `${words.home}?project_id=${list.project_id}`} className={BTN_GHOST}>All lists</Link>
        {list.place && <Link to={placePath(list.place.id)} className={BTN_GHOST}>Open the place</Link>}
        {kind === 'batch' && rows.length > 0 && options?.can.print && <Link to={`/dashboard/labels?project_id=${list.project_id}&container_ids=${rows.map((c) => c.id).join(',')}`} className={BTN_GHOST}><Printer className="h-4 w-4" aria-hidden="true" /> Print labels</Link>}
        {canScan && <button type="button" className={BTN_GHOST} onClick={() => setDialog('close')}><Lock className="h-4 w-4" aria-hidden="true" /> Close list</button>}
        {kind === 'batch' && rows.length > 0 && options && may(user, 'samples.track') && !readOnly && options.can.track && <button type="button" className={BTN} onClick={() => { setResults(null); setDialog('custody') }}><PackageOpen className="h-4 w-4" aria-hidden="true" /> Record custody of all {rows.length}</button>}
      </PageHeader>
      <Notice ok={message.ok}>{message.text}</Notice>
      {results && (
        <div role={failed.length ? 'alert' : 'status'} className={`rounded-xl border bg-white px-4 py-3 text-[13px] text-ink ${failed.length ? 'border-red-300' : 'border-ink/15'}`}>
          <p className="font-semibold">{results.length - failed.length} of {results.length} containers saved.</p>
          {failed.length > 0 && <ul className="mt-1 max-h-48 space-y-1 overflow-y-auto">{failed.map((r) => { const c = rows.find((x) => x.id === r.container_id); return <li key={r.container_id}><strong>{c ? `${c.sample.sample_code}, container ${c.number}` : `Container ${r.container_id}`}</strong>: {r.message}</li> })}</ul>}
        </div>
      )}
      {canScan && (
        <>
          <Scanner onCode={take} sound={sound} action="Add" paused={dialog ? 'Finish or close the open form first. The scan was not used.' : ''} />
          <p role="status" aria-live="polite" className={last && last.state !== 'sending' ? `rounded-xl border bg-white px-4 py-3 text-[15px] font-semibold ${last.state === 'failed' ? 'border-red-300 text-red-700' : 'border-ink/15 text-ink'}` : 'sr-only'}>
            {last && last.state !== 'sending' && (last.state === 'failed' ? `Not saved. ${last.message}` : `${last.name ? `${last.name}: ` : ''}${last.message}`)}
          </p>
        </>
      )}
      <div className="space-y-5">
        <Items list={list} kind={kind} canScan={canScan} onTake={undo} />
        {log.length > 0 && <div className="space-y-2">{waiting > 0 && <p className="text-[12.5px] font-semibold text-ink">{waiting} not saved yet</p>}<ScanLog rows={log} onRetry={send} /></div>}
      </div>
      {dialog === 'close' && (
        <ConfirmDialog
          title={`Close ${list.name}?`} confirmLabel="Close list" onClose={() => setDialog(null)} consequences={['Nobody can scan into it any more. It cannot be opened again.', kind !== 'batch' && list.counts.missing > 0 && `${list.counts.missing} containers are still missing.`]}
          onConfirm={async () => { const { data } = await api.post(`/check-lists/${list.id}/close`); put(data.data); setDialog(null); setMessage({ ok: true, text: data.message }) }}
        />
      )}
      {dialog === 'custody' && <CustodyDialog containers={rows} options={options} onRefresh={request.refresh} onClose={() => setDialog(null)} onDone={({ data, message: text }) => { setDialog(null); if (Array.isArray(data)) setResults(data); else setMessage({ ok: true, text: text ?? 'Custody saved.' }); request.refresh() }} />}
    </div>
  )
}

export function ListPage({ kind }) {
  const { id } = useParams()
  const request = useApi(`/check-lists/${id}`, {}, id)
  if (request.data?.id === Number(id) && !request.error) return <OpenList kind={kind} request={request} list={request.data} />
  if (request.error) return <div className="p-4 sm:p-6"><section className={PANEL}><Empty icon={SearchX} title={request.error.status === 404 ? 'List not found' : 'This could not be loaded'}><span role="alert">{request.error.status === 404 ? 'It does not exist, or you cannot open it.' : request.error.message}</span> <Link to={KIND[kind].home} className={`${LINK} mt-2 block`}>All lists</Link></Empty></section></div>
  return <div className="p-4 sm:p-6"><section className={PANEL}><Loadable request={request}>{() => null}</Loadable></section></div>
}

export const CheckLists = () => <ListsPage kind="check" />
export const CheckList = () => <ListPage kind="check" />
export const StockCheck = () => <ListPage kind="stock" />
export const Batches = () => <ListsPage kind="batch" />
export const Batch = () => <ListPage kind="batch" />
