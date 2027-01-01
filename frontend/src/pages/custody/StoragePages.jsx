import { useRef, useState } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { Archive, ClipboardCheck, CornerDownRight, PackageMinus, PackageOpen, Pencil, Plus, Printer, SearchX, Thermometer, TriangleAlert, Warehouse } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useScanSound } from '../../hooks/useScanner.js'
import { useCustodyLive, useServerNow } from '../../hooks/useTracking.js'
import { api, apiError } from '../../lib/api.js'
import { can as may } from '../../lib/access.js'
import { CUSTODY, filled, fromLocal, placePath, readPlace, toLocal, treeOf } from '../../lib/custody.js'
import { fmtTime } from '../../lib/research.js'
import { newKey } from '../../lib/samples.js'
import { Badge, BTN, BTN_GHOST, Empty, Field, INPUT, PageHeader, PANEL, Table } from '../../components/dashboard/ui.jsx'
import { ConfirmDialog, downloadFromApi, Loadable, Pagination, Section } from '../../components/access/ui.jsx'
import { FormDialog, Options } from '../../components/organization/parts.jsx'
import { Details } from '../../components/research/fields.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { LiveState } from '../../components/samples/parts.jsx'
import { ActionDialog, Check, NeedsConnection, useMessage } from '../../components/custody/parts.jsx'
import { containerName, ContainerTable } from '../../components/tracking/parts.jsx'
import Scanner from '../../components/tracking/Scanner.jsx'
import { ReadingFields } from './ReceiptPages.jsx'

const Outside = ({ entry }) => (entry ? <span className={entry.is_outside ? 'inline-flex items-center gap-1.5 font-semibold text-red-700' : ''}>{entry.is_outside && <TriangleAlert className="h-4 w-4 shrink-0" aria-hidden="true" />}{entry.value} °C{entry.is_outside && ', outside'}</span> : null)
const full = (place) => place.capacity !== null && place.inside >= place.capacity

function PlaceDialog({ place = null, tree, parent = null, onDone, onClose }) {
  const from = place ?? parent
  const initial = { laboratory_id: from?.laboratory_id ?? '', parent_id: (place ? place.parent_id : parent?.id) ?? '', kind: place?.kind ?? '', code: place?.code ?? '', name: place?.name ?? '', responsible_id: place?.responsible.id ?? '', capacity: place?.capacity ?? '', temperature_min: place?.temperature_min ?? '', temperature_max: place?.temperature_max ?? '', is_active: place?.is_active ?? true }
  const send = (v) => { const body = { ...filled(v), is_active: v.is_active }; return place ? api.put(`/storage-places/${place.id}`, { ...body, version: place.version }) : api.post('/storage-places', body) }
  const owners = [...(tree.can_add.organization ? [['', 'The organization']] : []), ...tree.can_add.laboratories.map((l) => [l.id, l.name])]
  return (
    <FormDialog clear title={place ? `Edit ${place.code}` : 'New storage place'} submitLabel="Save" initial={owners.length === 1 && !from ? { ...initial, laboratory_id: owners[0][0] } : initial} send={send} onDone={onDone} onClose={onClose}>
      {(form) => <PlaceFields form={form} tree={tree} place={place} owners={owners} />}
    </FormDialog>
  )
}

function PlaceFields({ form, tree, place, owners }) {
  const { values, errors, set, bind } = form
  const people = useApi('/storage-places/people', { laboratory_id: values.laboratory_id }, String(values.laboratory_id), { live: false })
  const parents = tree.places.filter((x) => String(x.laboratory_id ?? '') === String(values.laboratory_id ?? '') && x.id !== place?.id)
  return (
    <>
      <div className="grid gap-3.5 sm:grid-cols-2">
        <Field label="Belongs to" error={errors.laboratory_id}><select {...bind('laboratory_id')} disabled={!!place} onChange={(e) => { set('laboratory_id', e.target.value); set('parent_id', ''); set('responsible_id', '') }}><Options list={owners} /></select></Field>
        <Field label="Inside" error={errors.parent_id}><select {...bind('parent_id')}><option value="">Nothing, it stands alone</option><Options list={parents.map((x) => [x.id, x.path])} /></select></Field>
        <Field label="Kind" required error={errors.kind}><select {...bind('kind')}><option value="">Choose</option><Options list={tree.kinds.map((k) => [k.value, k.label])} /></select></Field>
        <Field label="Code" required error={errors.code} hint="Printed on its label. For example FR-1."><input maxLength={40} autoCapitalize="characters" {...bind('code')} /></Field>
        <Field label="Name" required error={errors.name}><input maxLength={100} {...bind('name')} /></Field>
        <Field label="Responsible person" required error={errors.responsible_id ?? people.error?.message}><select {...bind('responsible_id')}><option value="">Choose</option><Options list={(people.data ?? []).map((x) => [x.id, x.name])} /></select></Field>
        <Field label="Room for (containers)" error={errors.capacity} hint="Empty means no limit."><input type="number" min={1} step={1} inputMode="numeric" {...bind('capacity')} /></Field>
        <span className="hidden sm:block" />
        <Field label="Lowest temperature (°C)" error={errors.temperature_min}><input type="number" step="any" inputMode="decimal" {...bind('temperature_min')} /></Field>
        <Field label="Highest temperature (°C)" error={errors.temperature_max} hint="Empty: the range of the place around it."><input type="number" step="any" inputMode="decimal" {...bind('temperature_max')} /></Field>
      </div>
      {place && <Check form={form} name="is_active">In use. Nothing can be put into a place that is not in use.</Check>}
    </>
  )
}

export function StoragePage() {
  const navigate = useNavigate()
  const { readOnly } = useWorkspace()
  const sound = useScanSound()
  const request = useApi('/storage-places', {}, 'storage')
  const live = useCustodyLive(request.refresh, (m) => ['storage', 'custody', 'transfer', 'disposal'].includes(m.type))
  const { say, notice } = useMessage()
  const [dialog, setDialog] = useState(null)
  const tree = request.data
  const places = tree?.places ?? []
  const mayAdd = !readOnly && tree && (tree.can_add.organization || tree.can_add.laboratories.length > 0)
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Warehouse} title="Storage" desc="Where containers are kept, and who is responsible for each place.">
        {mayAdd && <button type="button" className={BTN} onClick={() => setDialog({})}><Plus className="h-4 w-4" aria-hidden="true" /> New place</button>}
      </PageHeader>
      <NeedsConnection live={live} />
      {notice}
      {places.length > 0 && <Scanner onCode={(place) => { sound.play('ok'); navigate(placePath(place.id)) }} sound={sound} action="Open" read={(text) => readPlace(text, places)} label="Code of the storage place" placeholder={places[0].code} />}
      <section aria-label="Storage places" className={PANEL}>
        <div className="border-b border-ink/10 p-4"><LiveState live={live} /></div>
        <Loadable request={request}>
          {() => (places.length === 0 ? <Empty icon={Warehouse} title="No storage places yet">{mayAdd ? 'Start with a building or a room, then add what stands in it.' : 'They appear here when somebody who manages storage adds them.'}</Empty> : (
            <Table heads={['Place', 'Code', 'Kind', 'Responsible', 'Containers', 'Temperature range', 'Last reading', 'Belongs to']} rows={treeOf(places).map(([x, depth]) => [x.id, [
              <span key="n" className="inline-flex items-center gap-1.5" style={{ paddingLeft: `${Math.min(depth, 6) * 14}px` }}>{depth > 0 && <CornerDownRight className="h-3.5 w-3.5 shrink-0 text-ink/45" aria-hidden="true" />}<Link to={placePath(x.id)} className={`${LINK} wrap-anywhere`}>{x.name}</Link>{!x.is_active && <Badge>Not in use</Badge>}</span>,
              <span key="c" className="font-mono">{x.code}</span>, x.kind_label, x.responsible.name, <span key="i" className={full(x) ? 'font-semibold text-[#9a4a06]' : ''}>{x.inside}{x.capacity !== null && ` of ${x.capacity}`}{full(x) && ', full'}</span>, x.range, <Outside key="t" entry={x.last_temperature} />, x.laboratory?.name ?? 'Organization',
            ]])} />
          ))}
        </Loadable>
      </section>
      {dialog && <PlaceDialog tree={tree} onClose={() => setDialog(null)} onDone={({ message }) => { setDialog(null); say(message); request.refresh() }} />}
    </div>
  )
}

function StockCheckDialog({ place, onDone, onClose }) {
  return <ActionDialog title={`Stock check of ${place.name}`} submitLabel="Start" url={`/storage-places/${place.id}/stock-checks`} initial={{ name: '' }} onDone={onDone} onClose={onClose}>{({ errors, bind }) => <><p className="text-[13px] text-ink">It compares what lies there with what should be there now.</p><Field label="Name" required error={errors.name}><input maxLength={100} placeholder="Monthly check" {...bind('name')} /></Field></>}</ActionDialog>
}

const CheckTable = ({ rows }) => {
  const { p } = useWorkspace()
  return <Table heads={['Name', 'Status', 'Found', 'Missing', 'Unexpected', 'Started by', 'Started']} rows={rows.map((l) => [l.id, [<Link key="n" to={`${CUSTODY}/stock-checks/${l.id}`} className={`${LINK} wrap-anywhere`}>{l.name}</Link>, <Badge key="s" tone={l.status === 'open' ? 'green' : 'gray'}>{l.status === 'open' ? 'Open' : 'Closed'}</Badge>, `${l.counts.found} of ${l.counts.expected}`, l.counts.missing, l.counts.unexpected, l.created_by, fmtTime(l.created_at, p)]])} />
}

function Place({ data, meta, request, onPage }) {
  const { user, p, readOnly } = useWorkspace()
  const { place, containers } = data
  const navigate = useNavigate()
  const sound = useScanSound()
  const { say, notice } = useMessage()
  const [dialog, setDialog] = useState(null)
  const sent = useRef({}) // the same try again keeps its key
  const live = useCustodyLive(request.refresh, (m) => ['storage', 'custody', 'transfer', 'disposal', 'list'].includes(m.type))
  const now = useServerNow(meta?.server_time)
  const tree = useApi(dialog?.kind === 'edit' || dialog?.kind === 'add' ? '/storage-places' : null, {}, 'tree', { live: false }).data
  const work = data.can.work && !readOnly
  const close = () => setDialog(null)
  const done = ({ message }) => { close(); say(message); request.refresh() }
  const outside = data.temperatures[0]?.is_outside ? data.temperatures[0] : null
  const inside = (meta?.total ?? containers.length) + data.hidden

  const store = async (container, confirmed = false) => {
    const key = (sent.current[container.id] ??= newKey())
    const body = { type: 'stored', storage_place_id: place.id, holder_seen: container.holder?.id ?? null, device_at: new Date().toISOString(), request_key: key, ...(confirmed ? { confirmed: true } : {}) }
    await api.post(`/containers/${container.id}/custody-events`, body)
    delete sent.current[container.id]
    sound.play('ok')
    say(`${containerName(container)} is in ${place.path} now.`)
    request.refresh()
  }
  const take = async (code) => {
    say('')
    let container
    try {
      container = (await api.get(`/scan/${code}`)).data.data.container
      if (!container) { sound.play('bad'); say('This label is not linked to a container yet.', false); return }
      if (container.place?.id === place.id) { sound.play('repeat'); say(`${containerName(container)} is here already.`); return }
      await store(container)
    } catch (err) {
      sound.play('bad')
      if (err.response?.data?.code === 'storage_warning') setDialog({ kind: 'warning', container, text: apiError(err).message })
      else say(`Not saved. ${apiError(err).message}`, false)
    }
  }
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Archive} title={place.name} desc={<span className="flex flex-wrap items-center gap-x-4 gap-y-1"><span className="font-mono">{place.code}</span><span>{place.path}</span><LiveState live={live} /></span>}>
        {work && <button type="button" className={BTN} onClick={() => setDialog({ kind: 'temperature' })}><Thermometer className="h-4 w-4" aria-hidden="true" /> Temperature</button>}
        {work && <button type="button" className={BTN_GHOST} onClick={() => setDialog({ kind: 'check' })}><ClipboardCheck className="h-4 w-4" aria-hidden="true" /> Stock check</button>}
        {data.can.set_up && !readOnly && <button type="button" className={BTN_GHOST} onClick={() => setDialog({ kind: 'add' })}><Plus className="h-4 w-4" aria-hidden="true" /> Place inside it</button>}
        {data.can.set_up && !readOnly && <button type="button" className={BTN_GHOST} onClick={() => setDialog({ kind: 'edit' })}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit</button>}
        {may(user, 'samples.print_labels', 'storage.manage') && ['qr', 'barcode'].map((symbol) => <button key={symbol} type="button" className={BTN_GHOST} onClick={() => downloadFromApi(`/storage-places/${place.id}/label`, { symbol }, `${place.code}-${symbol}.svg`).catch((err) => say(apiError(err).message, false))}><Printer className="h-4 w-4" aria-hidden="true" /> {symbol === 'qr' ? 'QR label' : 'Barcode label'}</button>)}
        <Link to={`${CUSTODY}/storage`} className={BTN_GHOST}>All places</Link>
      </PageHeader>
      <NeedsConnection live={live} />
      {notice}
      {outside && (
        <p role="alert" className="flex items-start gap-2 rounded-xl border-2 border-[#c46a14] bg-white px-4 py-3 text-[14px] font-semibold text-ink"><TriangleAlert className="mt-0.5 h-4.5 w-4.5 shrink-0 text-[#9a4a06]" aria-hidden="true" /> The last temperature, {outside.value} °C, was outside the range ({outside.range}). {inside} {inside === 1 ? 'container is' : 'containers are'} affected: see the list below.</p>
      )}
      {work && place.is_active && <Section icon={PackageOpen} title="Put in"><div className="p-4 sm:p-5"><p className="mb-3 text-[13px] text-ink">Scan a container. It is put here at once, and {place.responsible.name} is responsible for it.</p><Scanner onCode={take} sound={sound} action="Put in" paused={dialog ? 'Finish or close the open form first. The scan was not used.' : ''} /></div></Section>}
      <Section icon={Archive} title="What is here">
        <div className="px-4 pb-4 pt-2 sm:px-5"><Details rows={[['Kind', place.kind_label], ['Responsible', place.responsible.name], ['Belongs to', place.laboratory?.name ?? 'The organization'], ['Room for', place.capacity === null ? 'No limit' : `${place.capacity} containers`], ['Temperature range', place.range], ['Status', place.is_active ? 'In use' : 'Not in use']]} /></div>
        {containers.length === 0 ? <Empty icon={PackageOpen} title="No containers here" /> : (
          <ContainerTable rows={containers} now={now} columns={['type', 'place', 'since', 'holding']} after={work ? [['Take out', (c) => <button type="button" className={BTN_GHOST} aria-label={`Take out ${containerName(c)}`} disabled={!!c.transfer} title={c.transfer ? `It is in the transfer ${c.transfer.number}.` : undefined} onClick={() => setDialog({ kind: 'out', container: c })}><PackageMinus className="h-4 w-4" aria-hidden="true" /> Take out</button>]] : []} />
        )}
        {data.hidden > 0 && <p className="border-t border-ink/8 px-4 py-3 text-[12.5px] text-ink/75">{data.hidden} more belong to samples that you cannot open.</p>}
        <Pagination meta={meta} onPage={onPage} />
      </Section>
      <div className="grid gap-5 xl:grid-cols-2">
        <Section icon={Thermometer} title="Temperatures">
          {data.temperatures.length === 0 ? <Empty icon={Thermometer} title="No temperature yet">Temperatures are typed by hand. Nothing is measured automatically.</Empty> : <Table heads={['Measured', 'Temperature', 'Thermometer', 'By', 'Note']} rows={data.temperatures.map((e) => [e.id, [fmtTime(e.measured_at, p), <Outside key="t" entry={e} />, e.thermometer, e.person, e.note]])} />}
        </Section>
        <Section icon={ClipboardCheck} title="Stock checks">{data.stock_checks.length === 0 ? <Empty icon={ClipboardCheck} title="No stock checks yet" /> : <CheckTable rows={data.stock_checks} />}</Section>
      </div>
      {dialog?.kind === 'temperature' && (
        <ActionDialog title={`Temperature of ${place.name}`} submitLabel="Save temperature" url={`/storage-places/${place.id}/temperatures`} initial={{ value: '', thermometer: '', measured_at: toLocal(new Date()), note: '' }} body={(v) => ({ ...filled(v), measured_at: fromLocal(v.measured_at) })} onClose={close} onDone={done}>
          {({ errors, bind }) => <><p className="text-[13px] text-ink">Range: <strong>{place.range}</strong></p><ReadingFields errors={errors} bind={bind} /></>}
        </ActionDialog>
      )}
      {dialog?.kind === 'check' && <StockCheckDialog place={place} onClose={close} onDone={({ data: list }) => navigate(`${CUSTODY}/stock-checks/${list.id}`)} />}
      {dialog?.kind === 'out' && (
        <ActionDialog title={`Take out ${containerName(dialog.container)}?`} submitLabel="Take out" url={`/containers/${dialog.container.id}/custody-events`} initial={{ location: '', note: '' }} body={(v) => ({ ...filled(v), type: 'taken', holder_seen: dialog.container.holder?.id ?? null, device_at: new Date().toISOString() })} onDone={done} onClose={close}>
          {({ errors, bind }) => <><p className="text-[13px] text-ink">You have it from then on, and you are responsible for it.</p><Field label="Where do you take it?" error={errors.location}><input maxLength={255} {...bind('location')} /></Field><Field label="Note" error={errors.note}><input maxLength={1000} {...bind('note')} /></Field></>}
        </ActionDialog>
      )}
      {dialog?.kind === 'warning' && <ConfirmDialog title="Put it here anyway?" confirmLabel="Put in anyway" consequences={[dialog.text, 'The warning stays in the history of the container.']} onClose={close} onConfirm={async () => { await store(dialog.container, true); close() }} />}
      {tree && dialog?.kind === 'edit' && <PlaceDialog place={place} tree={tree} onDone={done} onClose={close} />}
      {tree && dialog?.kind === 'add' && <PlaceDialog parent={place} tree={tree} onDone={done} onClose={close} />}
    </div>
  )
}

export function PlacePage() {
  const { id } = useParams()
  const [page, setPage] = useState(1)
  const request = useApi(`/storage-places/${id}`, { page }, id)
  if (request.data?.place.id === Number(id) && !request.error) return <Place key={id} data={request.data} meta={request.meta} request={request} onPage={setPage} />
  if (request.error?.status === 404) return <div className="p-4 sm:p-6"><section className={PANEL}><Empty icon={SearchX} title="Storage place not found"><Link to={`${CUSTODY}/storage`} className={`${LINK} mt-2 block`}>All places</Link></Empty></section></div>
  return <div className="p-4 sm:p-6"><section className={PANEL}><Loadable request={request}>{() => null}</Loadable></section></div>
}

export function StockChecksPage() {
  const navigate = useNavigate()
  const { readOnly } = useWorkspace()
  const [search, setSearch] = useSearchParams()
  const placeId = search.get('place_id') ?? ''
  const places = useApi('/storage-places', {}, 'storage', { live: false })
  const request = useApi(placeId ? `/storage-places/${placeId}` : null, {}, placeId)
  const live = useCustodyLive(request.refresh, (m) => ['list', 'storage'].includes(m.type))
  const [starting, setStarting] = useState(false)
  const may = request.data?.can.work && !readOnly
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={ClipboardCheck} title="Stock checks" desc="Compare a storage place with what should be in it.">{may && <button type="button" className={BTN} onClick={() => setStarting(true)}><Plus className="h-4 w-4" aria-hidden="true" /> New stock check</button>}</PageHeader>
      <section aria-label="Stock checks" className={PANEL}>
        <div className="flex flex-wrap items-center gap-3 border-b border-ink/10 p-4"><div className="w-full sm:w-96"><select aria-label="Storage place" value={placeId} onChange={(e) => setSearch(e.target.value ? { place_id: e.target.value } : {}, { replace: true })} className={INPUT}><option value="">Choose a storage place</option><Options list={(places.data?.places ?? []).map((x) => [x.id, x.path])} /></select></div><LiveState live={live} /></div>
        {!placeId ? <Empty icon={ClipboardCheck} title={places.data?.places.length === 0 ? 'No storage places yet' : 'Choose a storage place'} /> : <Loadable request={request}>{(data) => (data.stock_checks.length === 0 ? <Empty icon={ClipboardCheck} title="No stock checks yet">{may && 'Start one, then scan every container that lies there.'}</Empty> : <CheckTable rows={data.stock_checks} />)}</Loadable>}
      </section>
      {starting && <StockCheckDialog place={request.data.place} onClose={() => setStarting(false)} onDone={({ data: list }) => navigate(`${CUSTODY}/stock-checks/${list.id}`)} />}
    </div>
  )
}
