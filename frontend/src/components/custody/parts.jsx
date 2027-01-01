import { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { Link } from 'react-router-dom'
import { Ban, CircleCheck, CircleDashed, CircleDot, CircleSlash, Download, FileDown, Hourglass, Loader2, PackageCheck, PackageX, Truck } from 'lucide-react'
import { api, apiError } from '../../lib/api.js'
import { loadPhoto } from '../../lib/photos.js'
import { fmtTime, labelOf } from '../../lib/research.js'
import { newKey, SAMPLES_HOME } from '../../lib/samples.js'
import { CUSTODY_STATES, receiverOf, RESULTS, STATES, transferPath, waits } from '../../lib/custody.js'
import { BTN_GHOST, Field, INPUT, Table, TONE } from '../dashboard/ui.jsx'
import { downloadFromApi, Notice } from '../access/ui.jsx'
import { PhotoDialog } from '../access/PhotoZoom.jsx'
import { FormDialog } from '../organization/parts.jsx'
import SignaturePad from '../field/SignaturePad.jsx'
import { LINK } from '../research/RecordPage.jsx'
import { useWorkspace } from '../research/context.js'

const LOOK = { draft: [CircleDashed, 'gray'], sent: [Hourglass, 'yellow'], in_transit: [Truck, 'yellow'], partly_received: [CircleDot, 'orange'], received: [CircleCheck, 'green'], refused: [CircleSlash, 'red'], cancelled: [Ban, 'gray'] }
const CONTAINER_LOOK = { held: [CircleDot, 'blue'], stored: [PackageCheck, 'green'], received: [PackageCheck, 'blue'], in_analysis: [Hourglass, 'purple'], rejected: [CircleSlash, 'red'], used_up: [CircleCheck, 'gray'], lost: [PackageX, 'red'], disposed: [Ban, 'gray'] }

/** Icon and text, so nobody needs the colour. */
export function Mark({ icon: Icon, tone = 'gray', children }) {
  return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold ${TONE[tone]}`}><Icon className="h-3.5 w-3.5 shrink-0" aria-hidden="true" /> {children}</span>
}
export const TransferState = ({ value }) => <Mark icon={LOOK[value][0]} tone={LOOK[value][1]}>{labelOf(STATES, value)}</Mark>
export const CustodyState = ({ value }) => (value ? <Mark icon={CONTAINER_LOOK[value][0]} tone={CONTAINER_LOOK[value][1]}>{labelOf(CUSTODY_STATES, value)}</Mark> : <span className="text-ink/65">Not recorded yet</span>)
export const Result = ({ item }) => (item.result ? <Mark icon={item.result === 'accepted' ? CircleCheck : item.result === 'problem' ? CircleDot : CircleSlash} tone={RESULTS[item.result]}>{item.result_label}</Mark> : <span className="text-ink/65">No answer yet</span>)

export const SampleLink = ({ sample, number }) => <Link to={`${SAMPLES_HOME}/${sample.id ?? sample.sample_id}?tab=custody`} className={`${LINK} wrap-anywhere`}>{sample.sample_code}{number && <span className="block text-[12px] font-normal text-ink/70">Container {number}</span>}</Link>

export function TransferTable({ rows, to = (t) => transferPath(t.id) }) {
  const { p } = useWorkspace()
  return (
    <Table
      heads={['Transfer', 'State', 'Type', 'From', 'To', 'Containers', 'Sent', 'Planned arrival']}
      rows={rows.map((t) => [t.id, [
        <Link key="n" to={to(t)} className={`${LINK} whitespace-nowrap`}>{t.number}</Link>, <span key="s" className="flex flex-col items-start gap-1"><TransferState value={t.state} />{waits(t) && <span className="text-[12px] text-ink/75">Waiting for acceptance</span>}</span>, t.type_label,
        t.from_laboratory?.name ?? t.sender?.name, receiverOf(t), t.state === 'partly_received' ? `${t.containers - t.open} of ${t.containers} answered` : t.containers, t.sent_at && fmtTime(t.sent_at, p), t.planned_arrival_at && fmtTime(t.planned_arrival_at, p),
      ]])}
    />
  )
}

/** Without a connection nobody can know who has a container now. */
export const NeedsConnection = ({ live }) => live.state === 'offline' && <Notice>You are offline. Sending, accepting, receiving, storing and disposing need a connection, because the server must check who has the container now. You can still prepare a transfer: it stays on this device as a draft.</Notice>

/** One form for one action. The same key goes with every try, so pressing twice does it once. body(values): what is sent; a file makes it a form with files. */
export function ActionDialog({ url, method = 'post', body = (v) => v, ...rest }) {
  const key = useRef(newKey())
  const send = (values) => {
    const content = { ...body(values), request_key: key.current }
    const file = Object.values(content).some((value) => value instanceof File)
    return api[method](url, file ? Object.entries(content).reduce((form, [name, value]) => { if (value !== null && value !== '') form.append(name, value); return form }, new FormData()) : content, { timeout: 120000 })
  }
  return <FormDialog clear {...rest} send={send} />
}

export const Reason = ({ form, name = 'reason', label = 'Reason', hint, required = true }) => <Field label={label} required={required} error={form.errors[name]} hint={hint}><textarea rows={2} maxLength={500} {...form.bind(name)} /></Field>
export const Check = ({ form, name, children }) => <label className="flex items-start gap-2.5 text-[13px] text-ink"><input type="checkbox" className="mt-0.5 h-4 w-4 shrink-0 accent-leaf-600" checked={!!form.values[name]} onChange={(e) => form.set(name, e.target.checked)} /> <span>{children}</span></label>

/** First values of a form with <SignatureFields>, and what the API gets. */
export const unsigned = (user) => ({ sign_name: user.name, sign_method: 'drawn', sign_image: null, sign_consent: false })
export const signatureOf = (v) => ({ printed_name: v.sign_name, method: v.sign_method, ...(v.sign_method === 'drawn' ? { image: v.sign_image } : {}), consent: v.sign_consent })

/** The signature of step 16: by hand or typed, always with the account of the person. */
export function SignatureFields({ form, consent }) {
  const { values, errors, set } = form
  return (
    <fieldset className="space-y-3 rounded-xl border border-ink/12 p-4">
      <legend className="px-1 text-[12.5px] font-semibold text-ink">Signature</legend>
      <div className="grid gap-3.5 sm:grid-cols-2">
        <Field label="Name in print" required error={errors['signature.printed_name']}><input maxLength={150} autoComplete="off" value={values.sign_name} onChange={(e) => set('sign_name', e.target.value)} className={INPUT} /></Field>
        <Field label="How"><select value={values.sign_method} onChange={(e) => { set('sign_method', e.target.value); set('sign_image', null) }} className={INPUT}><option value="drawn">Sign by hand</option><option value="typed">Type my name</option></select></Field>
      </div>
      {values.sign_method === 'drawn' && <SignaturePad button={BTN_GHOST} onChange={(image) => set('sign_image', image)} />}
      {errors['signature.image'] && <p role="alert" className="text-[11.5px] text-red-600">Sign in the box, or type your name.</p>}
      <Check form={form} name="sign_consent">{consent}</Check>
      {errors['signature.consent'] && <p role="alert" className="text-[11.5px] text-red-600">Confirm this before you sign.</p>}
      <p className="text-[12px] text-ink/70">You sign with your account. This is not a certified electronic signature.</p>
    </fieldset>
  )
}

const ExplainDialog = ({ problem, onDone, onClose }) => (
  <ActionDialog title={`Explain: ${problem.title}`} submitLabel="Save explanation" url={`/custody-problems/${problem.id}/explain`} initial={{ explanation: '' }} body={(v) => ({ ...v, version: problem.version })} onDone={onDone} onClose={onClose}>
    {(form) => <><p className="text-[13px] text-ink wrap-anywhere">{problem.detail}</p><Reason form={form} name="explanation" label="What happened?" hint="The problem stays in the history. It is marked as explained, with your name." /></>}
  </ActionDialog>
)

/** What was found in the custody, open or explained. Nothing is ever removed. */
export function ProblemList({ rows, canExplain = false, onDone, withSample = false }) {
  const { p } = useWorkspace()
  const [open, setOpen] = useState(null)
  return (
    <>
      <Table
        heads={['Problem', ...(withSample ? ['Sample'] : ['Container']), 'Found', 'State', ...(canExplain ? ['Explain'] : [])]}
        rows={rows.map((x) => [x.id, [
          <span key="t" className="wrap-anywhere"><strong className="block">{x.title}</strong>{x.detail}</span>, withSample ? (x.sample_id ? <SampleLink key="l" sample={x} number={x.container} /> : x.transfer_id && <Link key="l" to={transferPath(x.transfer_id)} className={LINK}>Transfer</Link>) : x.container && `Container ${x.container}`, fmtTime(x.found_at, p),
          x.state === 'open' ? <Mark key="s" icon={CircleDot} tone="orange">Open</Mark> : <span key="s" className="flex flex-col items-start gap-1"><Mark icon={CircleCheck} tone="gray">Explained</Mark><span className="text-[12px] text-ink/75 wrap-anywhere">{x.explanation} ({x.explained_by}, {fmtTime(x.explained_at, p)})</span></span>,
          ...(canExplain ? [x.state === 'open' && <button key="b" type="button" className={BTN_GHOST} aria-label={`Explain: ${x.title}`} onClick={() => setOpen(x)}>Explain</button>] : []),
        ]])}
      />
      {open && <ExplainDialog problem={open} onClose={() => setOpen(null)} onDone={(body) => { setOpen(null); onDone(body) }} />}
    </>
  )
}

/** A private picture, loaded with the session of the person. It opens large, with zoom. */
export function Picture({ url, full = url, alt, className }) {
  const [src, setSrc] = useState(null)
  const [open, setOpen] = useState(false)
  useEffect(() => { let here = true; loadPhoto(url).then((s) => here && setSrc(s)); return () => { here = false } }, [url])
  if (!src) return <span className="grid h-14 place-items-center rounded-lg bg-ink/5 px-3 text-[12px] text-ink/70">{alt}</span>
  return (
    <>
      <button type="button" onClick={() => setOpen(true)} title="Open the picture"><img src={src} alt={alt} className={className} /></button>
      {open && createPortal(<PhotoDialog name={alt} photoUrl={full} onClose={() => setOpen(false)} />, document.body)}
    </>
  )
}

const POLL_MS = 1500
/** The custody form as PDF, made in the background, and the same as CSV. base: /transfers/1 or /samples/1/custody */
export function ExportButtons({ base, name }) {
  const [busy, setBusy] = useState(false)
  const [failure, setFailure] = useState('')
  const here = useRef(true)
  useEffect(() => { here.current = true; return () => { here.current = false } }, [])
  const run = async (work) => {
    setBusy(true)
    setFailure('')
    try { await work() } catch (err) { if (here.current) setFailure(err.response || err.request ? apiError(err).message : err.message) }
    if (here.current) setBusy(false)
  }
  const pdf = async () => {
    let { data: { data: made } } = await api.post(`${base}/pdf`, { request_key: newKey() })
    for (let tries = 0; here.current && ['queued', 'running'].includes(made.status) && tries < 120; tries += 1) {
      await new Promise((done) => { setTimeout(done, POLL_MS) })
      made = (await api.get(`/custody-exports/${made.id}`)).data.data
    }
    if (!here.current) return
    if (made.status !== 'completed') throw new Error(made.status === 'failed' ? 'The PDF could not be made. Try again.' : 'The PDF takes longer than usual. Try again later.')
    await downloadFromApi(`/custody-exports/${made.id}/file`, {}, `${name}.pdf`)
  }
  return (
    <>
      <button type="button" className={BTN_GHOST} disabled={busy} onClick={() => run(pdf)}>{busy ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <FileDown className="h-4 w-4" aria-hidden="true" />} {busy ? 'Preparing…' : 'PDF'}</button>
      <button type="button" className={BTN_GHOST} disabled={busy} onClick={() => run(() => downloadFromApi(`${base}/csv`, {}, `${name}.csv`))}><Download className="h-4 w-4" aria-hidden="true" /> CSV</button>
      {failure && <span role="alert" className="col-span-full basis-full text-[12.5px] text-red-700 md:text-right">{failure}</span>}
    </>
  )
}

/** Saved or failed, for the page. */
export function useMessage() {
  const [message, setMessage] = useState({ ok: true, text: '' })
  return { say: (text, ok = true) => setMessage({ ok, text }), notice: <Notice ok={message.ok}>{message.text}</Notice> }
}
