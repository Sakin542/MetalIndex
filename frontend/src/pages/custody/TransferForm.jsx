import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { ArrowRightLeft, FlaskConical, ListPlus, Loader2, PackageOpen, PackagePlus, Truck, X } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useScanSound } from '../../hooks/useScanner.js'
import { useCustodyLive, useServerNow } from '../../hooks/useTracking.js'
import { api, apiError } from '../../lib/api.js'
import { CUSTODY, DRAFT, filled, fromLocal, toLocal, transferPath } from '../../lib/custody.js'
import { readDraft, writeDraft } from '../../lib/drafts.js'
import { newKey, typeName } from '../../lib/samples.js'
import { showCode } from '../../lib/tracking.js'
import { BTN, BTN_GHOST, Empty, Field, ICON_BTN, INPUT, Modal, PageHeader, PANEL, SearchBox, Table } from '../../components/dashboard/ui.jsx'
import { Loadable, Notice, Section } from '../../components/access/ui.jsx'
import { Options, useForm } from '../../components/organization/parts.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { HoldingLeft, LiveState } from '../../components/samples/parts.jsx'
import { NeedsConnection } from '../../components/custody/parts.jsx'
import { MetalChecks, useMetalNames } from '../../components/metals/select.jsx'
import { CapabilityList } from '../../components/laboratory/CapabilityList.jsx'
import Scanner from '../../components/tracking/Scanner.jsx'

const TIMES = ['planned_departure_at', 'planned_arrival_at']
const EMPTY = {
  type: '', to_user_id: '', to_laboratory_id: '', to_storage_place_id: '', from_location: '', to_location: '', reason: '', planned_departure_at: '', planned_arrival_at: '', transport_method: '', carrier_name: '', tracking_number: '', cooler: '', cooling_method: '', departure_temperature: '', notes: '', metal_ids: [], containers: [], codes: [],
}
const short = (c) => ({ id: c.id, number: c.number, sample_code: c.sample.sample_code, sample_type: c.sample.sample_type, cooler: '' })

/** What the person has now and did not put into another open transfer. */
function PickDialog({ chosen, onAdd, onClose }) {
  const mine = useApi('/me/custody')
  const now = useServerNow(mine.meta?.server_time)
  const [picked, setPicked] = useState([])
  const [search, setSearch] = useState('')
  const rows = (mine.data?.held ?? []).filter((c) => !c.transfer && !chosen.includes(c.id) && `${c.sample.sample_code} ${c.sample.field_code ?? ''}`.toLowerCase().includes(search.trim().toLowerCase()))
  const flip = (id) => setPicked((all) => (all.includes(id) ? all.filter((x) => x !== id) : [...all, id]))
  return (
    <Modal wide title="Containers you hold" onClose={onClose} footer={<><button type="button" className={BTN_GHOST} onClick={onClose}>Cancel</button><button type="button" className={BTN} disabled={!picked.length} onClick={() => onAdd(mine.data.held.filter((c) => picked.includes(c.id)).map(short))}>Add {picked.length || ''}</button></>}>
      <div className="space-y-3">
        <div className="flex flex-wrap items-center gap-3">
          <SearchBox value={search} onChange={setSearch} placeholder="Search by sample ID" />
          {rows.length > 0 && <button type="button" className={BTN_GHOST} onClick={() => setPicked(picked.length === rows.length ? [] : rows.map((c) => c.id))}>{picked.length === rows.length ? 'Choose none' : `Choose all ${rows.length}`}</button>}
        </div>
        <Loadable request={mine}>
          {() => (rows.length === 0 ? <Empty icon={PackageOpen} title="Nothing to choose">Only containers that are with you, and in no other open transfer, can be sent.</Empty> : (
            <div className="max-h-[50vh] overflow-y-auto">
              <Table heads={['Choose', 'Container', 'Type', 'Holding time']} rows={rows.map((c) => [c.id, [
                <input key="c" type="checkbox" className="h-4 w-4 accent-leaf-600" checked={picked.includes(c.id)} onChange={() => flip(c.id)} aria-label={`${c.sample.sample_code}, container ${c.number}`} />,
                <span key="n" className="wrap-anywhere">{c.sample.sample_code}<span className="block text-[12px] text-ink/70">Container {c.number}</span></span>, typeName(c.sample.sample_type), <HoldingLeft key="h" sample={c.sample} now={now} />,
              ]])} />
            </div>
          ))}
        </Loadable>
      </div>
    </Modal>
  )
}

/** Which of the laboratories can measure the chosen metals in these samples. Facts only, in the order of the list. */
function CanMeasure({ containers, metals, laboratories, chosen }) {
  const names = useMetalNames()
  const types = [...new Set(containers.map((c) => c.sample_type))]
  if (!metals.length || !types.length) return <p className="text-[12.5px] text-ink/75 sm:col-span-2">Choose the metals below to see what each laboratory can measure.</p>
  return (
    <details className="rounded-lg border border-ink/12 sm:col-span-2" open>
      <summary className="cursor-pointer px-3.5 py-2.5 text-[13px] font-semibold text-ink">What the laboratories can measure</summary>
      <div className="max-h-96 space-y-4 overflow-y-auto border-t border-ink/8 p-3.5">
        {metals.flatMap((metal) => types.map((type) => <MetalCapability key={`${metal}-${type}`} metal={metal} type={type} title={`${names([metal])} in ${typeName(type).toLowerCase()}`} ids={chosen ? [Number(chosen)] : laboratories.map((l) => l.id)} />))}
      </div>
    </details>
  )
}
function MetalCapability({ metal, type, title, ids }) {
  const request = useApi('/capabilities', { metal_id: metal, sample_type: type }, `${metal}-${type}`)
  return (
    <section>
      <h3 className="mb-1.5 text-[13px] font-semibold text-ink">{title}</h3>
      <Loadable request={request} empty={<p className="text-[13px] text-ink/75">No laboratory has an approved method for it here.</p>}>
        {(rows) => { const shown = rows.filter((r) => ids.includes(r.laboratory.id)); return shown.length ? <CapabilityList rows={shown} withLaboratory /> : <p className="text-[13px] text-ink/75">{ids.length === 1 ? 'This laboratory has no approved method for it here.' : 'None of them has an approved method for it here.'}</p> }}
      </Loadable>
    </section>
  )
}

function Editor({ initial, transfer = null, restored = false }) {
  const { user, org } = useWorkspace()
  const navigate = useNavigate()
  const sound = useScanSound()
  const key = useRef(newKey())
  const [picking, setPicking] = useState(false)
  const [scan, setScan] = useState({ ok: true, text: '' })
  const [old, setOld] = useState(restored)
  const draft = [user.id, org.id, DRAFT]
  const live = useCustodyLive(() => {}, () => false)

  const send = (v) => {
    const { containers, codes: _codes, metal_ids, ...rest } = v
    const body = { ...filled(rest), ...Object.fromEntries(TIMES.map((name) => [name, fromLocal(v[name])])), metal_ids, containers: containers.map((c) => ({ id: c.id, cooler: c.cooler.trim() || null })), request_key: key.current }
    return transfer ? api.put(`/transfers/${transfer.id}`, { ...body, version: transfer.version }) : api.post('/transfers', body)
  }
  const form = useForm(initial, send, ({ data }) => { if (!transfer) writeDraft(null, ...draft); navigate(transferPath(data.id)) })
  const { values, errors, set, bind } = form
  const content = JSON.stringify(values)
  // What is typed stays on this device, also when the connection is gone or the page is closed.
  useEffect(() => { if (!transfer) writeDraft(content === JSON.stringify(EMPTY) ? null : values, ...draft) }, [content]) // eslint-disable-line react-hooks/exhaustive-deps
  const latest = useRef(values)
  latest.current = values
  const add = (rows) => set('containers', [...latest.current.containers, ...rows.filter((r) => !latest.current.containers.some((c) => c.id === r.id))])

  /** A scan gives the container. Without a connection the code waits in the draft. */
  const take = async (code, again = false) => {
    try {
      const { data: { data } } = await api.get(`/scan/${code}`)
      if (again) set('codes', latest.current.codes.filter((x) => x !== code))
      if (!data.container) { sound.play('bad'); return setScan({ ok: false, text: 'This label is not linked to a container yet.' }) }
      const row = short(data.container)
      const name = `${row.sample_code}, container ${row.number}`
      if (latest.current.containers.some((c) => c.id === row.id)) { sound.play('repeat'); return setScan({ ok: true, text: `${name} is already in the list.` }) }
      add([row])
      sound.play('ok')
      return setScan({ ok: true, text: `${name} added.` })
    } catch (err) {
      if (err.response) {
        if (again) set('codes', latest.current.codes.filter((x) => x !== code))
        sound.play('bad')
        return setScan({ ok: false, text: apiError(err).message })
      }
      if (!latest.current.codes.includes(code)) set('codes', [...latest.current.codes, code])
      sound.play('repeat')
      return setScan({ ok: true, text: `No connection. ${showCode(code)} is kept in the draft and looked up later.` })
    }
  }
  const look = async () => { for (const code of latest.current.codes) await take(code, true) }
  const online = live.state !== 'offline'
  useEffect(() => { if (online && latest.current.codes.length) look() }, [online]) // eslint-disable-line react-hooks/exhaustive-deps

  const first = values.containers[0]?.id
  const options = useApi(first ? `/transfer-options` : null, { container_id: first }, 'options', { live: false }) // the first container says from where it goes
  const o = options.data
  const to = { person: 'to_user_id', return: 'to_user_id', storage: 'to_storage_place_id', laboratory: 'to_laboratory_id', between_laboratories: 'to_laboratory_id' }[values.type]
  const receivers = !o ? [] : { to_user_id: (values.type === 'return' ? o.team : o.people).map((x) => [x.id, x.name]), to_storage_place_id: o.places.map((x) => [x.id, `${x.path} (${x.responsible.name})`]), to_laboratory_id: o.laboratories.map((x) => [x.id, x.name]) }[to] ?? []
  const outside = to === 'to_laboratory_id' && o?.laboratories.find((l) => String(l.id) === String(values.to_laboratory_id))?.without_account
  const text = (name, label, props = {}) => <Field label={label} error={errors[name]} hint={props.hint} required={props.required}><input maxLength={150} {...bind(name)} {...props.input} /></Field>
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={PackagePlus} title={transfer ? `Edit ${transfer.number}` : 'New transfer'} desc={<LiveState live={live} />}>
        <Link to={transfer ? transferPath(transfer.id) : `${CUSTODY}/transfers`} className={BTN_GHOST}>{transfer ? 'Back to the transfer' : 'All transfers'}</Link>
      </PageHeader>
      <NeedsConnection live={live} />
      {old && <p role="status" className="flex flex-wrap items-center gap-3 rounded-lg border border-ink/15 bg-white px-3.5 py-2.5 text-[13px] text-ink">This is the draft from this device. <button type="button" className={BTN_GHOST} onClick={() => { Object.entries(EMPTY).forEach(([name, value]) => set(name, value)); setOld(false) }}>Start again</button></p>}
      <Scanner onCode={take} sound={sound} action="Add" paused={picking ? 'Finish or close the open list first. The scan was not used.' : ''} />
      <Notice ok={scan.ok}>{scan.text}</Notice>
      <form onSubmit={form.submit} noValidate className="space-y-5">
        <Section icon={PackageOpen} title={`Containers (${values.containers.length})`} action={<button type="button" className={BTN_GHOST} onClick={() => setPicking(true)}><ListPlus className="h-4 w-4" aria-hidden="true" /> Choose from a list</button>}>
          {values.containers.length === 0 ? <Empty icon={PackageOpen} title="No container yet">Scan the labels, or choose from what you hold.</Empty> : (
            <Table heads={['Container', 'Type', 'Cooler or box', 'Remove']} rows={values.containers.map((c) => [c.id, [
              <span key="n" className="wrap-anywhere">{c.sample_code}<span className="block text-[12px] text-ink/70">Container {c.number}</span></span>, typeName(c.sample_type),
              <input key="c" aria-label={`Cooler of ${c.sample_code}, container ${c.number}`} maxLength={50} placeholder={values.cooler || 'Same for all'} value={c.cooler} onChange={(e) => set('containers', values.containers.map((x) => (x.id === c.id ? { ...x, cooler: e.target.value } : x)))} className={`${INPUT} min-w-28 max-w-44`} />,
              <button key="b" type="button" className={ICON_BTN} aria-label={`Remove ${c.sample_code}, container ${c.number}`} onClick={() => set('containers', values.containers.filter((x) => x.id !== c.id))}><X className="h-4 w-4" aria-hidden="true" /></button>,
            ]])} />
          )}
          {values.codes.length > 0 && <div className="flex flex-wrap items-center gap-3 border-t border-ink/8 px-4 py-3 text-[13px] text-ink sm:px-5"><span>{values.codes.length} scanned without a connection: <span className="font-mono">{values.codes.map(showCode).join(', ')}</span></span><button type="button" className={BTN_GHOST} onClick={look}>Look up now</button></div>}
          {errors.containers && <p role="alert" className="border-t border-ink/8 px-4 py-3 text-[13px] text-red-700 sm:px-5">{errors.containers}</p>}
        </Section>
        <div className="grid gap-5 xl:grid-cols-2">
          <Section icon={ArrowRightLeft} title="From and to">
            <div className="grid gap-3.5 p-4 sm:grid-cols-2 sm:p-5">
              {!o && <p className="text-[13px] text-ink/75 sm:col-span-2">{options.error ? options.error.message : first ? 'Loading the choices…' : 'Add a container first. It decides who can receive the transfer.'}</p>}
              <Field label="Type" required error={errors.type}><select {...bind('type')} disabled={!o}><option value="">Choose</option><Options list={(o?.types ?? []).map((t) => [t.value, t.label])} /></select></Field>
              <Field label={{ to_laboratory_id: 'Laboratory', to_storage_place_id: 'Storage place' }[to] ?? 'Receiver'} required error={errors[to]} hint={outside ? 'Nobody there has an account. Record the handover with a name and a proof.' : to && o && !receivers.length ? 'There is nothing to choose yet.' : undefined}>
                <select value={(to && values[to]) ?? ''} disabled={!to || !o} onChange={(e) => set(to, e.target.value)} className={INPUT} aria-invalid={!!errors[to]}><option value="">Choose</option><Options list={receivers} /></select>
              </Field>
              {to === 'to_laboratory_id' && o && <CanMeasure containers={values.containers} metals={values.metal_ids} laboratories={o.laboratories} chosen={values.to_laboratory_id} />}
              {text('from_location', 'From place', { input: { maxLength: 255 } })}
              {text('to_location', 'To place', { input: { maxLength: 255 } })}
              <Field label="Reason" error={errors.reason} className="sm:col-span-2"><textarea rows={2} maxLength={500} {...bind('reason')} /></Field>
            </div>
          </Section>
          <Section icon={Truck} title="Transport">
            <div className="grid gap-3.5 p-4 sm:grid-cols-2 sm:p-5">
              <Field label="Planned departure" error={errors.planned_departure_at}><input type="datetime-local" {...bind('planned_departure_at')} /></Field>
              <Field label="Planned arrival" error={errors.planned_arrival_at}><input type="datetime-local" {...bind('planned_arrival_at')} /></Field>
              {text('transport_method', 'Transport method', { input: { maxLength: 100 } })}
              {text('cooling_method', 'Cooling method', { input: { maxLength: 100 } })}
              {text('cooler', 'Cooler or box number', { input: { maxLength: 50 } })}
              <Field label="Departure temperature (°C)" error={errors.departure_temperature}><input type="number" step="any" min={-100} max={100} inputMode="decimal" {...bind('departure_temperature')} /></Field>
              {text('carrier_name', 'Carrier')}
              {text('tracking_number', 'Tracking number', { input: { maxLength: 100 } })}
            </div>
          </Section>
        </div>
        <Section icon={FlaskConical} title="Requested analyses">
          <div className="space-y-3.5 p-4 sm:p-5">
            <MetalChecks label="For which metals?" value={values.metal_ids} onChange={(ids) => set('metal_ids', ids)} error={errors.metal_ids} />
            <Field label="Notes" error={errors.notes}><textarea rows={2} maxLength={2000} {...bind('notes')} /></Field>
          </div>
        </Section>
        <Notice>{form.failure && `Not saved. ${form.failure}`}</Notice>
        <div className={`${PANEL} flex flex-wrap items-center justify-between gap-3 p-4`}>
          <p className="text-[13px] text-ink/75">Saving makes a draft with a number. Nothing changes hands before you send it and the receiver accepts.</p>
          <button type="submit" className={BTN} disabled={form.busy || !online}>{form.busy && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} {form.busy ? 'Sending…' : 'Save draft'}</button>
        </div>
      </form>
      {picking && <PickDialog chosen={values.containers.map((c) => c.id)} onClose={() => setPicking(false)} onAdd={(rows) => { add(rows); setPicking(false) }} />}
    </div>
  )
}

export function NewTransfer() {
  const { user, org } = useWorkspace()
  const [draft] = useState(() => readDraft(user.id, org.id, DRAFT))
  return <Editor initial={{ ...EMPTY, ...draft }} restored={!!draft} />
}

export function EditTransfer() {
  const { id } = useParams()
  const request = useApi(`/transfers/${id}`, {}, id, { live: false })
  const t = request.data
  if (t && !t.can.edit) return <div className="p-4 sm:p-6"><section className={PANEL}><Empty icon={PackageOpen} title="This transfer cannot be changed any more"><Link to={transferPath(id)} className={`${BTN_GHOST} mt-3`}>Open it</Link></Empty></section></div>
  if (!t) return <div className="p-4 sm:p-6"><section className={PANEL}><Loadable request={request}>{() => null}</Loadable></section></div>
  const initial = { ...EMPTY, ...Object.fromEntries(Object.keys(EMPTY).filter((name) => name in t).map((name) => [name, t[name] ?? ''])), ...Object.fromEntries(TIMES.map((name) => [name, toLocal(t[name])])), metal_ids: t.metals.map((m) => m.id), codes: [], containers: t.items.map((i) => ({ id: i.container_id, number: i.number, sample_code: i.sample_code, sample_type: i.sample_type, cooler: i.cooler ?? '' })) }
  return <Editor key={t.id} initial={initial} transfer={t} />
}
