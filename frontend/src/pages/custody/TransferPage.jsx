import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { Ban, Camera, CircleAlert, CircleCheck, ClipboardList, HandHelping, PackageCheck, PackageOpen, Pencil, PenLine, Send, SearchX, Thermometer, TriangleAlert, Truck, Undo2 } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useCustodyLive, useServerNow } from '../../hooks/useTracking.js'
import { api, apiError } from '../../lib/api.js'
import { amountOf, CUSTODY, filled, fromLocal, listOf, receiptPath, receiverOf, toLocal, waits } from '../../lib/custody.js'
import { fmtTime } from '../../lib/research.js'
import { nameOf, typeName } from '../../lib/samples.js'
import { CONDITIONS } from '../../lib/tracking.js'
import { BTN, BTN_DANGER, BTN_GHOST, Empty, Field, INPUT, PageHeader, PANEL, Table } from '../../components/dashboard/ui.jsx'
import { Loadable, Section } from '../../components/access/ui.jsx'
import { Options } from '../../components/organization/parts.jsx'
import { Details } from '../../components/research/fields.jsx'
import { LINK } from '../../components/research/RecordPage.jsx'
import { useWorkspace } from '../../components/research/context.js'
import { HoldingLeft, LiveState } from '../../components/samples/parts.jsx'
import { ActionDialog, ExportButtons, NeedsConnection, Picture, ProblemList, Reason, Result, SampleLink, signatureOf, SignatureFields, TransferState, unsigned, useMessage } from '../../components/custody/parts.jsx'

const nameOfItem = (i) => `${i.sample_code}, container ${i.number}`

/** Errors stop the sending. A warning needs a reason. */
function Findings({ found, items }) {
  const rows = ['errors', 'warnings'].flatMap((level) => [...found[level].map((text) => [level, null, text]), ...items.flatMap((i) => (found.items[i.container_id]?.[level] ?? []).map((text) => [level, i, text]))])
  if (!rows.length) return <p className="flex items-center gap-2 text-[13px] text-ink"><CircleCheck className="h-4 w-4 text-leaf-700" aria-hidden="true" /> The check found nothing.</p>
  return (
    <ul className="max-h-60 space-y-1.5 overflow-y-auto rounded-xl border border-ink/12 px-4 py-3 text-[13px] text-ink">
      {rows.map(([level, i, text]) => <li key={`${level}${i?.container_id}${text}`} className="flex items-start gap-2 wrap-anywhere">{level === 'errors' ? <CircleAlert className="mt-0.5 h-4 w-4 shrink-0 text-red-700" aria-hidden="true" /> : <TriangleAlert className="mt-0.5 h-4 w-4 shrink-0 text-[#9a4a06]" aria-hidden="true" />}<span><strong>{level === 'errors' ? 'Error' : 'Warning'}{i && `, ${nameOfItem(i)}`}:</strong> {text}</span></li>)}
    </ul>
  )
}

function SendDialog({ transfer: t, ...rest }) {
  const { user } = useWorkspace()
  const [check, setCheck] = useState({ found: null, problem: '' })
  const { found } = check
  useEffect(() => { api.post(`/transfers/${t.id}/check`).then(({ data }) => setCheck({ found: data.data, problem: '' }), (err) => setCheck({ found: null, problem: apiError(err).message })) }, [t.id])
  const has = (level) => found && (found[level].length > 0 || Object.values(found.items).some((x) => x[level].length > 0))
  return (
    <ActionDialog wide title={`Send ${t.number}`} submitLabel="Sign and send" url={`/transfers/${t.id}/send`} initial={{ seals: t.seals.join('\n'), warning_reason: '', ...unsigned(user) }} body={(v) => ({ version: t.version, seals: listOf(v.seals), warning_reason: v.warning_reason.trim() || null, signature: signatureOf(v) })} {...rest}>
      {(form) => (
        <>
          {found ? <Findings found={found} items={t.items} /> : <p role="status" className="text-[13px] text-ink">{check.problem || 'Checking the containers…'}</p>}
          {has('errors') && <p className="text-[13px] font-semibold text-ink">Solve the errors first. The server refuses the transfer as it is.</p>}
          {has('warnings') && <Reason form={form} name="warning_reason" label="Why do you send it anyway?" />}
          <Field label="Seal numbers of the coolers or boxes" error={form.errors.seals} hint="One on each line. Leave it empty if there are none."><textarea rows={2} {...form.bind('seals')} /></Field>
          <SignatureFields form={form} consent={`I hand over ${t.containers} ${t.containers === 1 ? 'container' : 'containers'} to ${receiverOf(t)}. They stay my responsibility until they are accepted.`} />
        </>
      )}
    </ActionDialog>
  )
}

function AcceptDialog({ transfer: t, ...rest }) {
  const { user } = useWorkspace()
  const items = t.items.filter((i) => i.open)
  const initial = { items: Object.fromEntries(items.map((i) => [i.container_id, { result: '', condition: '', temperature: '', reason: '' }])), ...unsigned(user) }
  const body = (v) => ({ version: t.version, signature: signatureOf(v), items: items.map((i) => { const a = v.items[i.container_id]; return { container_id: i.container_id, result: a.result || null, condition: a.condition || null, temperature: a.temperature === '' ? null : Number(a.temperature), reason: a.reason.trim() || null } }) })
  return (
    <ActionDialog wide title={`Accept ${t.number}`} submitLabel="Sign and save" url={`/transfers/${t.id}/accept`} initial={initial} body={body} {...rest}>
      {(form) => {
        const put = (id, patch) => form.set('items', { ...form.values.items, [id]: { ...form.values.items[id], ...patch } })
        const all = () => form.set('items', Object.fromEntries(Object.entries(form.values.items).map(([id, a]) => [id, { ...a, result: 'accepted', condition: a.condition || 'good' }])))
        const answers = Object.values(form.values.items)
        const count = (result) => answers.filter((a) => a.result === result).length
        return (
          <>
            <div className="flex flex-wrap items-center justify-between gap-3"><p className="text-[13px] text-ink">Say for each container whether you have it. From then on you are responsible for it.</p><button type="button" className={BTN_GHOST} onClick={all}><CircleCheck className="h-4 w-4" aria-hidden="true" /> All here and good</button></div>
            <ul className="max-h-[45vh] divide-y divide-ink/8 overflow-y-auto rounded-xl border border-ink/12">
              {items.map((i) => {
                const a = form.values.items[i.container_id]
                const name = nameOfItem(i)
                const wrong = a.result === 'refused' || (a.condition && a.condition !== 'good')
                return (
                  <li key={i.container_id} className="grid gap-2.5 p-3 sm:grid-cols-3">
                    <p className="text-[13px] font-semibold text-ink wrap-anywhere sm:col-span-3">{name}</p>
                    <select aria-label={`Answer for ${name}`} value={a.result} onChange={(e) => put(i.container_id, { result: e.target.value })} className={INPUT}><option value="">Choose</option><option value="accepted">Accept</option><option value="refused">Refuse</option><option value="missing">Missing</option></select>
                    <select aria-label={`Condition of ${name}`} value={a.condition} disabled={a.result === 'missing'} onChange={(e) => put(i.container_id, { condition: e.target.value })} className={INPUT}><option value="">Condition not checked</option><Options list={Object.entries(CONDITIONS).map(([value, [label]]) => [value, label])} /></select>
                    <input aria-label={`Temperature of ${name} in °C`} placeholder="Temperature (°C)" type="number" step="any" min={-100} max={100} inputMode="decimal" value={a.temperature} onChange={(e) => put(i.container_id, { temperature: e.target.value })} className={INPUT} />
                    {(wrong || a.result === 'missing') && <input aria-label={`What is wrong with ${name}`} placeholder={wrong ? 'What is wrong? (required)' : 'Note'} maxLength={500} value={a.reason} onChange={(e) => put(i.container_id, { reason: e.target.value })} className={`${INPUT} sm:col-span-3`} />}
                  </li>
                )
              })}
            </ul>
            {form.errors.items && <p role="alert" className="text-[12.5px] text-red-700">{form.errors.items}</p>}
            <p role="status" className="text-[13px] text-ink">{count('accepted')} accepted, {count('refused')} refused, {count('missing')} missing, {count('')} without an answer.</p>
            <SignatureFields form={form} consent="I checked each container. What I accept is with me from now on." />
          </>
        )
      }}
    </ActionDialog>
  )
}

/** Somebody without an account: a name, an organization, a time and a proof. */
function OutsideDialog({ transfer: t, kind, ...rest }) {
  const carrier = kind === 'pick_up'
  const names = carrier ? [['carrier_name', 'Carrier'], ['carrier_person', 'Name of the person']] : [['outside_organization', 'Organization'], ['outside_name', 'Name of the person']]
  const proof = carrier ? 'carrier_proof' : 'outside_proof'
  const initial = { ...Object.fromEntries(names.map(([name]) => [name, ''])), [proof]: '', at: toLocal(new Date()), ...(carrier ? { carrier_name: t.carrier_name ?? '', tracking_number: t.tracking_number ?? '' } : { outside_organization: t.to_laboratory?.name ?? '' }) }
  return (
    <ActionDialog title={carrier ? 'Carrier picked it up' : 'Hand over without an account'} submitLabel="Save handover" url={`/transfers/${t.id}/${carrier ? 'pick-up' : 'hand-over'}`} initial={initial} body={(v) => ({ ...filled(v), at: fromLocal(v.at) })} {...rest}>
      {({ errors, bind }) => (
        <>
          <p className="text-[13px] text-ink">{carrier ? 'The carrier has the containers from then on.' : 'The laboratory has the containers from then on.'} The record is marked as not verified by login.</p>
          {names.map(([name, label]) => <Field key={name} label={label} required error={errors[name]}><input maxLength={150} {...bind(name)} /></Field>)}
          {carrier && <Field label="Tracking number" error={errors.tracking_number}><input maxLength={100} {...bind('tracking_number')} /></Field>}
          <Field label="Time of the handover" error={errors.at}><input type="datetime-local" {...bind('at')} /></Field>
          <Field label="Proof" required error={errors[proof]} hint="For example the number of the receipt. You can add a photo of it to the transfer."><textarea rows={2} maxLength={500} {...bind(proof)} /></Field>
        </>
      )}
    </ActionDialog>
  )
}

function ResolveDialog({ transfer: t, item, ...rest }) {
  return (
    <ActionDialog title={`Missing: ${nameOfItem(item)}`} submitLabel="Save" url={`/transfers/${t.id}/items/${item.container_id}/resolve`} initial={{ what: '', reason: '' }} {...rest}>
      {(form) => (
        <>
          <p className="text-[13px] text-ink">If it turns up at the receiver, it can still be received there. Use this only when that will not happen.</p>
          <Field label="What happened?" required error={form.errors.what}><select {...form.bind('what')}><option value="">Choose</option><option value="not_sent">It was never sent. The sender still has it.</option><option value="lost">It is lost.</option></select></Field>
          <Reason form={form} />
        </>
      )}
    </ActionDialog>
  )
}

function PhotoDialog({ transfer: t, ...rest }) {
  return (
    <ActionDialog title="Add a photo" submitLabel="Add" url={`/transfers/${t.id}/photos`} initial={{ photo: null, caption: '' }} {...rest}>
      {({ errors, set, bind }) => (
        <>
          <Field label="Photo" required error={errors.photo} hint="JPEG, PNG or WebP. The place and time inside the file are removed."><input type="file" accept="image/jpeg,image/png,image/webp" onChange={(e) => set('photo', e.target.files[0] ?? null)} className={INPUT} /></Field>
          <Field label="What it shows" error={errors.caption}><input maxLength={255} {...bind('caption')} /></Field>
        </>
      )}
    </ActionDialog>
  )
}

const ROLES = { sender: 'Sender', receiver: 'Receiver' }

function Page({ transfer: t, request }) {
  const { user, p, readOnly } = useWorkspace()
  const [dialog, setDialog] = useState(null)
  const { say, notice } = useMessage()
  const live = useCustodyLive(request.refresh, (m) => ['disposal', 'storage', 'list'].includes(m.type) === false)
  const now = useServerNow(request.meta?.server_time)
  const close = () => setDialog(null)
  const done = ({ data, message }) => { close(); if (data?.items) request.mutate(() => data); request.refresh(); say(message) }
  const can = readOnly ? {} : t.can
  const open = (kind, more = {}) => setDialog({ kind, transfer: t, ...more })
  const button = (kind, Icon, label, look = BTN_GHOST) => <button type="button" className={look} onClick={() => open(kind)}><Icon className="h-4 w-4" aria-hidden="true" /> {label}</button>
  const shared = { transfer: dialog?.transfer, onDone: done, onClose: close }
  const time = (at) => at && fmtTime(at, p)
  const receiver = receiverOf(t)
  return (
    <div className="space-y-5 p-4 sm:p-6">
      <PageHeader icon={Truck} title={t.number} desc={<span className="flex flex-wrap items-center gap-x-4 gap-y-1"><TransferState value={t.state} /><span>{t.type_label}</span><LiveState live={live} /></span>}>
        {can.send && button('send', Send, 'Check and send', BTN)}
        {can.accept && button('accept', PackageCheck, 'Accept', BTN)}
        {can.receive && <Link to={receiptPath(t.id)} className={BTN}><PackageCheck className="h-4 w-4" aria-hidden="true" /> Receive</Link>}
        {can.edit && <Link to="edit" className={BTN_GHOST}><Pencil className="h-4 w-4" aria-hidden="true" /> Edit draft</Link>}
        {can.pick_up && button('pick_up', Truck, 'Carrier picked up')}
        {can.hand_over && button('hand_over', HandHelping, 'Hand over')}
        {can.photo && button('photo', Camera, 'Add a photo')}
        {t.can.export && <ExportButtons base={`/transfers/${t.id}`} name={t.number} />}
        {can.refuse && button('refuse', Ban, 'Refuse', BTN_DANGER)}
        {can.cancel && button('cancel', Undo2, t.state === 'draft' ? 'Discard draft' : 'Cancel transfer', BTN_DANGER)}
      </PageHeader>
      <NeedsConnection live={live} />
      {notice}
      {waits(t) && (
        <p role="status" className="rounded-xl border border-[#c46a14]/45 bg-white px-4 py-3 text-[14px] text-ink"><strong>Waiting for acceptance.</strong> {t.picked_up_at ? `${t.carrier_name ?? 'The carrier'} has the containers (not verified by login) until ${receiver} accepts them.` : `${t.sender?.id === user.id ? 'You stay' : `${t.sender?.name} stays`} responsible until ${t.to_user?.id === user.id ? 'you accept' : `${receiver} accepts`}.`}</p>
      )}
      {t.stop_reason && <p className="rounded-xl border border-ink/15 bg-white px-4 py-3 text-[13.5px] text-ink wrap-anywhere"><strong>{t.state === 'refused' ? 'Refused' : 'Cancelled'}:</strong> {t.stop_reason}</p>}
      <div className="grid gap-5 xl:grid-cols-2">
        <Section icon={ClipboardList} title="Transfer">
          <div className="px-4 pb-4 pt-2 sm:px-5"><Details rows={[
            ['Project', t.project && `${t.project.name} (${t.project.project_code})`], ['Sender', t.sender?.name], ['From', [t.from_laboratory?.name, t.from_location].filter(Boolean).join(', ')], ['Receiver', receiver], ['To', [t.to_laboratory?.name ?? t.to_place?.path, t.to_location].filter(Boolean).join(', ')], ['Accepted by', t.receiver?.name],
            ['Sent', time(t.sent_at)], ['Planned departure', time(t.planned_departure_at)], ['Planned arrival', time(t.planned_arrival_at)], ['Completed', time(t.completed_at)], ['Requested analyses', t.metals.map((m) => `${m.name} (${m.symbol})`).join(', ')], ['Reason', t.reason, true], ['Sent in spite of warnings', t.warning_reason, true], ['Notes', t.notes, true],
          ]} /></div>
        </Section>
        <Section icon={Truck} title="Transport">
          <div className="px-4 pb-4 pt-2 sm:px-5"><Details rows={[
            ['Method', t.transport_method], ['Carrier', t.carrier_name], ['Tracking number', t.tracking_number], ['Picked up', t.picked_up_at && `${time(t.picked_up_at)}, not verified by login`], ['Person of the carrier', t.carrier_person], ['Proof of the carrier', t.carrier_proof, true], ['Cooler or box', t.cooler], ['Cooling', t.cooling_method],
            ['Departure temperature', t.departure_temperature === null ? null : `${t.departure_temperature} °C`], ['Seal numbers', t.seals.join(', ')], ['Handed over to', t.outside_organization && `${[t.outside_name, t.outside_organization].filter(Boolean).join(', ')}, not verified by login`, true], ['Proof', t.outside_proof, true],
          ]} /></div>
        </Section>
      </div>
      <Section icon={PackageOpen} title={`Containers (${t.containers})`} action={t.state !== 'draft' && <span className="text-[13px] text-ink/75">{t.containers - t.open} of {t.containers} answered</span>}>
        <Table
          heads={['Container', 'Type', 'Amount', 'Cooler', 'Holding time', 'Result', 'Condition', ...(can.resolve && t.items.some((i) => i.result === 'missing' && i.open) ? ['Solve'] : [])]}
          rows={t.items.map((i) => [i.container_id, [
            <SampleLink key="s" sample={i} number={i.number} />, `${typeName(i.sample_type)}, ${nameOf(i.type)}`, amountOf(i.amount, i.unit), i.cooler ?? t.cooler, <HoldingLeft key="h" sample={i} now={now} />,
            <span key="r" className="flex flex-col items-start gap-1"><Result item={i} />{i.reason && <span className="text-[12px] text-ink/75 wrap-anywhere">{i.reason}</span>}</span>, i.condition && CONDITIONS[i.condition][0],
            ...(can.resolve && t.items.some((x) => x.result === 'missing' && x.open) ? [i.result === 'missing' && i.open && <button key="b" type="button" className={BTN_GHOST} aria-label={`Solve ${nameOfItem(i)}`} onClick={() => open('resolve', { item: i })}>Solve</button>] : []),
          ]])}
        />
      </Section>
      {t.problems.length > 0 && <Section icon={TriangleAlert} title="Problems"><ProblemList rows={t.problems} canExplain={can.explain} onDone={done} /></Section>}
      {t.temperatures.length > 0 && <Section icon={Thermometer} title="Arrival temperatures"><TemperatureTable rows={t.temperatures} /></Section>}
      <div className="grid gap-5 xl:grid-cols-2">
        <Section icon={PenLine} title="Signatures">
          {t.signatures.length === 0 ? <Empty icon={PenLine} title="Not signed yet" /> : <ul className="divide-y divide-ink/8">{t.signatures.map((s) => <li key={s.id} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-[13px] text-ink sm:px-5"><span><strong className="block">{s.printed_name}</strong>{ROLES[s.role] ?? s.role}, {time(s.signed_at)}{s.method === 'typed' && ', typed'}</span>{s.has_image && <Picture url={`/transfers/${t.id}/signatures/${s.id}/image`} alt={`Signature of ${s.printed_name}`} className="h-14 rounded border border-ink/12 bg-[#fff]" />}</li>)}</ul>}
        </Section>
        <Section icon={Camera} title="Photos">
          {t.photos.length === 0 ? <Empty icon={Camera} title="No photos" /> : <ul className="grid grid-cols-2 gap-3 p-4 sm:grid-cols-3 sm:p-5">{t.photos.map((x) => <li key={x.id} className="text-[12.5px] text-ink"><Picture url={`/transfers/${t.id}/photos/${x.id}/image?size=thumb`} full={`/transfers/${t.id}/photos/${x.id}/image`} alt={x.caption ?? 'Photo of the transfer'} className="h-28 w-full rounded-lg border border-ink/12 object-cover" /><span className="block wrap-anywhere">{x.caption}</span><span className="text-ink/70">{x.person}, {time(x.at)}</span></li>)}</ul>}
        </Section>
      </div>
      {dialog?.kind === 'send' && <SendDialog {...shared} />}
      {dialog?.kind === 'accept' && <AcceptDialog {...shared} />}
      {['pick_up', 'hand_over'].includes(dialog?.kind) && <OutsideDialog kind={dialog.kind} {...shared} />}
      {dialog?.kind === 'photo' && <PhotoDialog {...shared} />}
      {dialog?.kind === 'resolve' && <ResolveDialog item={dialog.item} {...shared} />}
      {dialog?.kind === 'refuse' && <ActionDialog title={`Refuse ${t.number}?`} submitLabel="Refuse" url={`/transfers/${t.id}/refuse`} initial={{ reason: '' }} onDone={done} onClose={close}>{(form) => <><p className="text-[13px] text-ink">You take none of the containers. They stay with {t.sender?.name}, who is told.</p><Reason form={form} /></>}</ActionDialog>}
      {dialog?.kind === 'cancel' && <ActionDialog title={t.state === 'draft' ? `Discard ${t.number}?` : `Cancel ${t.number}?`} submitLabel={t.state === 'draft' ? 'Discard draft' : 'Cancel transfer'} url={`/transfers/${t.id}/cancel`} initial={{ reason: '' }} onDone={done} onClose={close}>{(form) => <><p className="text-[13px] text-ink">The containers stay with the sender and can go into another transfer. The number is not used again.</p><Reason form={form} required={t.state !== 'draft'} /></>}</ActionDialog>}
    </div>
  )
}

export function TemperatureTable({ rows }) {
  const { p } = useWorkspace()
  return <Table heads={['Cooler or box', 'Temperature', 'Accepted range', 'Thermometer', 'Measured', 'By']} rows={rows.map((x) => [x.id, [x.cooler ?? 'All', <span key="t" className={x.is_outside ? 'inline-flex items-center gap-1.5 font-semibold text-red-700' : ''}>{x.is_outside && <TriangleAlert className="h-4 w-4" aria-hidden="true" />}{x.value} °C{x.is_outside && ', outside the range'}</span>, x.range ?? 'Range not set', x.thermometer, fmtTime(x.measured_at, p), x.person]])} />
}

/** Loads one transfer, and says plainly when there is none for this person. children(transfer, request) */
export function WithTransfer({ children }) {
  const { id } = useParams()
  const request = useApi(`/transfers/${id}`, {}, id)
  if (request.data?.id === Number(id) && !request.error) return children(request.data, request)
  if (request.error?.status === 404) return <div className="p-4 sm:p-6"><section className={PANEL}><Empty icon={SearchX} title="Transfer not found">It does not exist, or you cannot open it. <Link to={`${CUSTODY}/mine`} className={`${LINK} mt-2 block`}>My custody</Link></Empty></section></div>
  return <div className="p-4 sm:p-6"><section className={PANEL}><Loadable request={request}>{() => null}</Loadable></section></div>
}

export default function TransferPage() {
  return <WithTransfer>{(transfer, request) => <Page key={transfer.id} transfer={transfer} request={request} />}</WithTransfer>
}
