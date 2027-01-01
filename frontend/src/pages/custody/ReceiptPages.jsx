import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { CheckCircle2, CircleHelp, ClipboardCheck, Inbox, Microscope, PackageCheck, PackageX, PenLine, Thermometer, Truck, Undo2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useScanSound } from '../../hooks/useScanner.js'
import { useCustodyLive, useServerNow } from '../../hooks/useTracking.js'
import { api, apiError } from '../../lib/api.js'
import { amountOf, CUSTODY, filled, fromLocal, receiptPath, SEAL_STATES, toLocal, transferPath } from '../../lib/custody.js'
import { labelOf } from '../../lib/research.js'
import { nameOf, spanOf, typeName } from '../../lib/samples.js'
import { CONDITIONS, showCode } from '../../lib/tracking.js'
import { BTN, BTN_GHOST, Empty, Field, ICON_BTN, PageHeader, PANEL, Table } from '../../components/dashboard/ui.jsx'
import { Loadable, Notice, Pagination, Section } from '../../components/access/ui.jsx'
import { FormDialog, Options } from '../../components/organization/parts.jsx'
import { Details } from '../../components/research/fields.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { HoldingLeft, LiveState, Pick } from '../../components/samples/parts.jsx'
import { ActionDialog, NeedsConnection, ProblemList, Result, SampleLink, signatureOf, SignatureFields, TransferState, TransferTable, unsigned, useMessage } from '../../components/custody/parts.jsx'
import Scanner from '../../components/tracking/Scanner.jsx'
import { TemperatureTable, WithTransfer } from './TransferPage.jsx'

/** Laboratories in which this person works, for a page about one of them. */
export function useLaboratory() {
  const [search, setSearch] = useSearchParams()
  const request = useApi('/custody-laboratories', {}, 'laboratories')
  const list = (request.data ?? []).filter((l) => l.can.board)
  const id = search.get('laboratory_id') ?? (list.length === 1 ? String(list[0].id) : '')
  return { request, list, id, choose: (next) => setSearch(next ? { laboratory_id: next } : {}, { replace: true }) }
}

export function ReceiptsPage() {
  const navigate = useNavigate()
  const sound = useScanSound()
  const laboratory = useLaboratory()
  const [page, setPage] = useState(1)
  const [problem, setProblem] = useState('')
  const request = useApi(laboratory.id ? `/laboratories/${laboratory.id}/custody-board` : null, { show: 'to_receive', page }, laboratory.id)
  const live = useCustodyLive(request.refresh, (m) => m.type === 'transfer')
  const find = async (code) => {
    setProblem('')
    try {
      const { data: { data } } = await api.get(`/scan/${code}`)
      const transfer = data.container?.transfer
      if (!transfer || transfer.state === 'draft') throw Object.assign(new Error(), { text: 'This container is in no transfer that is on its way.' })
      sound.play('ok')
      navigate(receiptPath(transfer.id))
    } catch (err) { sound.play('bad'); setProblem(err.text ?? apiError(err).message) }
  }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={PackageCheck} title="Laboratory receipt" desc="Scan what arrived, check each container and sign." />
      <NeedsConnection live={live} />
      <Loadable request={laboratory.request}>
        {() => (laboratory.list.length === 0 ? <section className={PANEL}><Empty icon={Microscope} title="You work in no laboratory yet">An owner or administrator of the organization adds you on the page <Link to={`${CUSTODY}/laboratories`} className="font-semibold text-leaf-700 underline">Laboratories and people</Link>.</Empty></section> : (
          <div className="space-y-5">
            <Scanner onCode={find} sound={sound} action="Find its transfer" />
            <Notice>{problem}</Notice>
            <section aria-label="To receive" className={PANEL}>
              <div className="flex flex-wrap items-center gap-3 border-b border-ink/10 p-4"><div className="w-full sm:w-72"><Pick label="Laboratory" all="Choose a laboratory" value={laboratory.id} list={laboratory.list.map((l) => [String(l.id), l.name])} onChange={(id) => { setPage(1); laboratory.choose(id) }} /></div><LiveState live={live} /></div>
              {!laboratory.id ? <Empty icon={Inbox} title="Choose a laboratory" /> : (
                <Loadable request={request}>{(board) => (board.rows.length === 0 ? <Empty icon={Inbox} title="Nothing to receive">Transfers to this laboratory appear here at once when they are sent.</Empty> : <TransferTable rows={board.rows} to={(t) => receiptPath(t.id)} />)}</Loadable>
              )}
              <Pagination meta={request.meta} onPage={setPage} />
            </section>
          </div>
        ))}
      </Loadable>
    </div>
  )
}

const YES = [['label_readable', 'Label can be read'], ['amount_enough', 'Amount is enough'], ['container_correct', 'Correct container'], ['preservation_ok', 'Preserved as it should be']]
const START = { result: '', condition: '', seal_state: '', label_readable: '', amount_enough: '', container_correct: '', preservation_ok: '', ph: '', arrival_temperature: '', thermometer: '', laboratory_number: '', reason: '' }
const yesNo = (value) => (value === null || value === undefined ? '' : value ? '1' : '0')

/** One container, or the same answers for many of them. */
function CheckDialog({ transfer: t, items, onDone, onClose }) {
  const [one] = items
  const many = items.length > 1
  const initial = many ? START : Object.fromEntries(Object.keys(START).map((name) => [name, YES.some(([key]) => key === name) ? yesNo(one[name]) : one[name] ?? '']))
  // What was left empty for many containers is not touched.
  const send = (v) => api.put(`/transfers/${t.id}/items`, { containers: items.map((i) => i.container_id), ...Object.fromEntries(Object.entries(filled(v)).filter(([, value]) => !many || value !== null).map(([name, value]) => [name, YES.some(([key]) => key === name) && value !== null ? value === '1' : value])) })
  return (
    <FormDialog clear wide title={many ? `Check ${items.length} containers` : `${one.sample_code}, container ${one.number}`} submitLabel="Save check" initial={initial} send={send} onDone={onDone} onClose={onClose}>
      {({ values, errors, set, bind }) => (
        <>
          <div className="flex flex-wrap items-center justify-between gap-3">
            <p className="text-[13px] text-ink">{many ? 'The same answers are saved for all of them. Empty fields stay as they are.' : [typeName(one.sample_type), nameOf(one.type), amountOf(one.amount, one.unit), one.preservation_method && nameOf(one.preservation_method), one.preservation_ph !== null && `preserved at pH ${one.preservation_ph}`, one.seal_number && `seal ${one.seal_number}`].filter(Boolean).join(', ')}</p>
            <button type="button" className={BTN_GHOST} onClick={() => Object.entries({ result: 'accepted', condition: 'good', seal_state: items.every((i) => i.seal_number) ? 'intact' : items.some((i) => i.seal_number) ? values.seal_state : 'none', label_readable: '1', amount_enough: '1', container_correct: '1', preservation_ok: '1' }).forEach(([name, value]) => set(name, value))}><CheckCircle2 className="h-4 w-4" aria-hidden="true" /> Everything is in order</button>
          </div>
          <div className="grid gap-3.5 sm:grid-cols-2">
            <Field label="Condition" error={errors.condition}><select {...bind('condition')}><option value="">Not checked</option><Options list={Object.entries(CONDITIONS).map(([value, [label]]) => [value, label])} /></select></Field>
            <Field label="Seal" error={errors.seal_state}><select {...bind('seal_state')}><option value="">Not checked</option><Options list={SEAL_STATES} /></select></Field>
            {YES.map(([name, label]) => <Field key={name} label={label} error={errors[name]}><select {...bind(name)}><option value="">Not checked</option><option value="1">Yes</option><option value="0">No</option></select></Field>)}
            <Field label="pH" error={errors.ph} hint="Where it applies."><input type="number" step="any" min={0} max={14} inputMode="decimal" {...bind('ph')} /></Field>
            {!many && <Field label="Laboratory sample number" error={errors.laboratory_number} hint={t.laboratory.number_by_format ? 'Leave it empty to get the next number.' : 'The number your laboratory uses.'}><input maxLength={50} {...bind('laboratory_number')} /></Field>}
            <Field label="Arrival temperature (°C)" error={errors.arrival_temperature}><input type="number" step="any" min={-100} max={100} inputMode="decimal" {...bind('arrival_temperature')} /></Field>
            <Field label="Thermometer ID" error={errors.thermometer} required={values.arrival_temperature !== ''}><input maxLength={50} {...bind('thermometer')} /></Field>
            <Field label="Result" error={errors.result}><select {...bind('result')}><option value="">No result yet</option><option value="accepted">Accepted</option><option value="problem">Accepted with a problem</option><option value="rejected">Rejected</option></select></Field>
            <Field label="Reason" required={['problem', 'rejected'].includes(values.result)} error={errors.reason} hint={['problem', 'rejected'].includes(values.result) ? 'The Project Managers are told.' : undefined}><input maxLength={500} {...bind('reason')} /></Field>
          </div>
        </>
      )}
    </FormDialog>
  )
}

function TemperatureDialog({ transfer: t, ...rest }) {
  const coolers = [...new Set([t.cooler, ...t.items.map((i) => i.cooler)].filter(Boolean))]
  return (
    <ActionDialog title="Arrival temperature" submitLabel="Save temperature" url={`/transfers/${t.id}/temperatures`} initial={{ cooler: coolers.length === 1 ? coolers[0] : '', value: '', thermometer: '', measured_at: toLocal(new Date()), note: '' }} body={(v) => ({ ...filled(v), measured_at: fromLocal(v.measured_at) })} {...rest}>
      {({ errors, bind }) => (
        <>
          <p className="text-[13px] text-ink">Accepted range: <strong>{t.laboratory.temperature_min === null && t.laboratory.temperature_max === null ? 'Range not set' : [t.laboratory.temperature_min !== null && `from ${t.laboratory.temperature_min} °C`, t.laboratory.temperature_max !== null && `up to ${t.laboratory.temperature_max} °C`].filter(Boolean).join(' ')}</strong></p>
          <Field label="Cooler or box" error={errors.cooler} hint="Empty means the whole transfer."><input list="coolers" maxLength={50} {...bind('cooler')} /></Field>
          <datalist id="coolers">{coolers.map((name) => <option key={name} value={name} />)}</datalist>
          <ReadingFields errors={errors} bind={bind} />
        </>
      )}
    </ActionDialog>
  )
}

/** One reading of a thermometer, typed by hand. */
export const ReadingFields = ({ errors, bind }) => (
  <>
    <div className="grid gap-3.5 sm:grid-cols-2">
      <Field label="Temperature (°C)" required error={errors.value}><input type="number" step="any" min={-100} max={100} inputMode="decimal" {...bind('value')} /></Field>
      <Field label="Thermometer ID" required error={errors.thermometer}><input maxLength={50} {...bind('thermometer')} /></Field>
    </div>
    <Field label="Measured at" required error={errors.measured_at}><input type="datetime-local" {...bind('measured_at')} /></Field>
    <Field label="Note" error={errors.note}><input maxLength={500} {...bind('note')} /></Field>
  </>
)

function SignDialog({ transfer: t, ...rest }) {
  const { user } = useWorkspace()
  const places = (useApi('/storage-places', {}, 'places', { live: false }).data?.places ?? []).filter((x) => x.laboratory_id === t.to_laboratory_id && x.is_active && x.can.work)
  const count = (test) => t.items.filter(test).length
  const open = count((i) => i.counted_at && !i.result)
  return (
    <ActionDialog title={`Sign the receipt of ${t.number}`} submitLabel="Sign receipt" url={`/transfers/${t.id}/receive`} initial={{ storage_place_id: '', ...unsigned(user) }} body={(v) => ({ version: t.version, storage_place_id: v.storage_place_id || null, signature: signatureOf(v) })} {...rest}>
      {(form) => (
        <>
          <dl className="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-ink/12 bg-ink/12 text-[13px] text-ink sm:grid-cols-4">{[['Accepted', count((i) => i.result === 'accepted')], ['With a problem', count((i) => i.result === 'problem')], ['Rejected', count((i) => i.result === 'rejected')], ['Missing', count((i) => i.open && !i.counted_at)]].map(([label, n]) => <div key={label} className="bg-white px-3 py-2.5"><dd className="font-display text-[20px] font-semibold tabular-nums">{n}</dd><dt>{label}</dt></div>)}</dl>
          {open > 0 && <Notice>{`${open} scanned ${open === 1 ? 'container has' : 'containers have'} no result yet.`}</Notice>}
          <p className="text-[13px] text-ink">The signature completes the receipt and locks it. Missing containers can still be received when they arrive.</p>
          <Field label="Put the accepted containers into" error={form.errors.storage_place_id} hint={places.length ? 'Without a place they stay with you.' : 'Your laboratory has no storage place yet. They stay with you.'}><select {...form.bind('storage_place_id')}><option value="">No storage place</option><Options list={places.map((x) => [x.id, x.path])} /></select></Field>
          <SignatureFields form={form} consent="I checked these containers. What is accepted is with this laboratory from now on." />
        </>
      )}
    </ActionDialog>
  )
}

const FOUND = { found: [CheckCircle2, 'ok', 'text-leaf-700'], repeat: [Undo2, 'repeat', 'text-[#9a4a06]'], done: [Undo2, 'repeat', 'text-[#9a4a06]'], unexpected: [CircleHelp, 'bad', 'text-red-700'] }
const TABS = [['missing', 'Missing', PackageX], ['received', 'Received', PackageCheck], ['unexpected', 'Unexpected', CircleHelp]]

function Receipt({ transfer: t, request }) {
  const { readOnly } = useWorkspace()
  const sound = useScanSound()
  const { say, notice } = useMessage()
  const [tab, setTab] = useState(t.completed_at && t.open === 0 ? 'received' : 'missing')
  const [chosen, setChosen] = useState([])
  const [dialog, setDialog] = useState(null)
  const [last, setLast] = useState(null)
  const live = useCustodyLive(request.refresh, (m) => m.type === 'transfer' && m.id === t.id)
  const now = useServerNow(request.meta?.server_time)
  // The answer to an older scan must not take the page back.
  const put = useCallback((next) => request.mutate((old) => (old && old.version > next.version ? old : next)), [request.mutate]) // eslint-disable-line react-hooks/exhaustive-deps
  const lists = { missing: t.items.filter((i) => i.open && !i.counted_at), received: t.items.filter((i) => i.counted_at), unexpected: t.problems.filter((x) => x.kind === 'unexpected') }
  const can = t.can.receive && !readOnly
  const scan = async (code) => {
    setLast({ text: `${showCode(code)}: Sending…`, look: 'text-ink' })
    try {
      const { data } = await api.post(`/transfers/${t.id}/scans`, { code })
      const { result, container, transfer } = data.data
      put(transfer)
      setLast({ text: `${container ? `${container.sample_code}, container ${container.number}: ` : ''}${data.message}`, look: FOUND[result][2] })
      sound.play(FOUND[result][1])
      if (result === 'found') setTab('received')
    } catch (err) {
      setLast({ text: `${showCode(code)} was not saved. ${apiError(err).message}`, look: 'text-red-700' })
      sound.play('bad')
    }
  }
  const undo = (i) => api.delete(`/transfers/${t.id}/scans/${i.container_id}`).then(({ data }) => { put(data.data); say(data.message) }, (err) => say(apiError(err).message, false))
  const close = () => setDialog(null)
  const done = ({ data, message }) => { close(); setChosen([]); put(data); request.refresh(); say(message) }
  const open = lists.received.filter((i) => i.open)
  const rows = lists[tab]
  useEffect(() => { setChosen((ids) => ids.filter((id) => open.some((i) => i.container_id === id))) }, [t.version]) // eslint-disable-line react-hooks/exhaustive-deps
  const left = (i) => (i.holding_minutes_left === null ? <HoldingLeft sample={i} now={now} /> : i.holding_minutes_left < 0 ? <span className="font-semibold text-red-700">Over by {spanOf(i.holding_minutes_left * 60000)}</span> : `${spanOf(i.holding_minutes_left * 60000)} left at receipt`)
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={ClipboardCheck} title={`Receive ${t.number}`} desc={<span className="flex flex-wrap items-center gap-x-4 gap-y-1"><TransferState value={t.state} /><span>{t.to_laboratory?.name}</span><LiveState live={live} /></span>}>
        {can && open.length > 0 && <button type="button" className={BTN} onClick={() => setDialog({ kind: 'sign', transfer: t })}><PenLine className="h-4 w-4" aria-hidden="true" /> Sign receipt</button>}
        {can && <button type="button" className={BTN_GHOST} onClick={() => setDialog({ kind: 'temperature', transfer: t })}><Thermometer className="h-4 w-4" aria-hidden="true" /> Temperature</button>}
        <Link to={transferPath(t.id)} className={BTN_GHOST}><Truck className="h-4 w-4" aria-hidden="true" /> Transfer details</Link>
      </PageHeader>
      <NeedsConnection live={live} />
      {notice}
      {can ? <Scanner onCode={scan} sound={sound} action="Count" paused={dialog ? 'Finish or close the open form first. The scan was not used.' : ''} /> : <Notice ok>{t.completed_at ? 'This receipt is complete and locked.' : 'Only people of this laboratory can receive it.'}</Notice>}
      <p role="status" aria-live="polite" className={last ? `rounded-xl border border-ink/15 bg-white px-4 py-3 text-[15px] font-semibold wrap-anywhere ${last.look}` : 'sr-only'}>{last?.text}</p>
      <section aria-label="Containers" className={PANEL}>
        <div role="group" aria-label="Show" className="grid grid-cols-3 gap-px border-b border-ink/12 bg-ink/12 [&>button:first-child]:rounded-tl-xl [&>button:last-child]:rounded-tr-xl">
          {TABS.map(([key, label, Icon]) => <button key={key} type="button" aria-pressed={tab === key} onClick={() => setTab(key)} className={`px-3 py-3 text-left text-[13px] focus-visible:-outline-offset-2 ${tab === key ? 'bg-mint font-semibold' : 'bg-white hover:bg-mint/60'} text-ink`}><span className="block font-display text-[24px] font-semibold leading-none tabular-nums">{lists[key].length}</span><span className="inline-flex items-center gap-1.5"><Icon className="h-4 w-4 shrink-0 max-sm:hidden" aria-hidden="true" /> {label}</span></button>)}
        </div>
        {can && tab === 'received' && open.length > 0 && (
          <div className="flex flex-wrap items-center gap-3 border-b border-ink/10 p-4">
            <button type="button" className={BTN_GHOST} onClick={() => setChosen(chosen.length === open.length ? [] : open.map((i) => i.container_id))}>{chosen.length === open.length ? 'Choose none' : `Choose all ${open.length}`}</button>
            <button type="button" className={BTN} disabled={!chosen.length} onClick={() => setDialog({ kind: 'check', transfer: t, items: open.filter((i) => chosen.includes(i.container_id)) })}><ClipboardCheck className="h-4 w-4" aria-hidden="true" /> Check {chosen.length || ''} together</button>
          </div>
        )}
        {rows.length === 0 ? <Empty icon={TABS.find(([key]) => key === tab)[2]} title={{ missing: 'Nothing is missing', received: 'Nothing scanned yet', unexpected: 'Nothing unexpected' }[tab]} /> : tab === 'unexpected' ? <ProblemList rows={rows} withSample canExplain={t.can.explain && !readOnly} onDone={({ message }) => { request.refresh(); say(message) }} /> : (
          <Table
            heads={[...(can && tab === 'received' ? ['Choose'] : []), 'Container', 'Type', 'Amount', 'Cooler', 'Holding time', ...(tab === 'received' ? ['Scanned by', 'Checked', 'Result', ...(can ? ['Work'] : [])] : [])]}
            rows={rows.map((i) => [i.container_id, [
              ...(can && tab === 'received' ? [i.open && <input key="c" type="checkbox" className="h-4 w-4 accent-leaf-600" checked={chosen.includes(i.container_id)} onChange={() => setChosen((ids) => (ids.includes(i.container_id) ? ids.filter((id) => id !== i.container_id) : [...ids, i.container_id]))} aria-label={`Choose ${i.sample_code}, container ${i.number}`} />] : []),
              <SampleLink key="s" sample={i} number={i.number} />, `${typeName(i.sample_type)}, ${nameOf(i.type)}`, amountOf(i.amount, i.unit), i.cooler ?? t.cooler, <span key="h">{left(i)}</span>,
              ...(tab === 'received' ? [
                i.counted_by, <span key="f" className="text-[12.5px]">{[i.condition && CONDITIONS[i.condition][0], i.seal_state && `seal: ${labelOf(SEAL_STATES, i.seal_state).toLowerCase()}`, i.arrival_temperature !== null && `${i.arrival_temperature} °C${i.temperature_ok === false ? ', outside the range' : ''}`, i.laboratory_number && `no. ${i.laboratory_number}`].filter(Boolean).join(', ') || 'Not checked yet'}</span>,
                <span key="r" className="flex flex-col items-start gap-1"><Result item={i} />{i.reason && <span className="text-[12px] text-ink/75 wrap-anywhere">{i.reason}</span>}</span>,
                ...(can ? [i.open && <span key="w" className="flex gap-1"><button type="button" className={ICON_BTN} title="Check" aria-label={`Check ${i.sample_code}, container ${i.number}`} onClick={() => setDialog({ kind: 'check', transfer: t, items: [i] })}><ClipboardCheck className="h-4 w-4" aria-hidden="true" /></button><button type="button" className={ICON_BTN} title="Take back this scan" aria-label={`Take back the scan of ${i.sample_code}, container ${i.number}`} onClick={() => undo(i)}><Undo2 className="h-4 w-4" aria-hidden="true" /></button></span>] : []),
              ] : []),
            ]])}
          />
        )}
      </section>
      <div className="grid gap-5 xl:grid-cols-2">
        <Section icon={Thermometer} title="Arrival temperatures">{t.temperatures.length ? <TemperatureTable rows={t.temperatures} /> : <Empty icon={Thermometer} title="No temperature yet" />}</Section>
        <Section icon={Truck} title="What was sent"><div className="px-4 pb-4 pt-2 sm:px-5"><Details rows={[['Sender', t.sender?.name], ['Carrier', t.carrier_name], ['Seal numbers', t.seals.join(', ')], ['Cooling', t.cooling_method], ['Departure temperature', t.departure_temperature === null ? null : `${t.departure_temperature} °C`], ['Requested analyses', t.metals.map((m) => `${m.name} (${m.symbol})`).join(', ')], ['Notes', t.notes, true]]} /></div></Section>
      </div>
      {dialog?.kind === 'check' && <CheckDialog transfer={dialog.transfer} items={dialog.items} onDone={done} onClose={close} />}
      {dialog?.kind === 'temperature' && <TemperatureDialog transfer={dialog.transfer} onDone={done} onClose={close} />}
      {dialog?.kind === 'sign' && <SignDialog transfer={dialog.transfer} onDone={done} onClose={close} />}
    </div>
  )
}

export const ReceiptPage = () => <WithTransfer>{(transfer, request) => <Receipt key={transfer.id} transfer={transfer} request={request} />}</WithTransfer>
