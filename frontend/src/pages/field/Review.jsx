import { useEffect, useMemo, useState } from 'react'
import { useNavigate, useOutletContext } from 'react-router-dom'
import { CircleCheck, Flag, PenLine } from 'lucide-react'
import { sampleTitle, samplePath, sitePath, store, useField, useNow, useSync, visitPath } from '../../lib/field/app.js'
import { seconds } from '../../lib/field/form.js'
import { recordText, sha256 } from '../../lib/field/record.js'
import { blocking, checkVisit } from '../../lib/field/rules.js'
import { at, isTaken, recordTitle, useVisit, waitingOf } from '../../lib/field/screens.js'
import { Field, INPUT } from '../../components/dashboard/ui.jsx'
import { Notice } from '../../components/access/ui.jsx'
import { Choice } from '../../components/samples/fields.jsx'
import SignaturePad from '../../components/field/SignaturePad.jsx'
import { Block, Level, MAIN, Missing, RecordState, Row, Rows, Screen, SIDE } from '../../components/field/ui.jsx'
import { stepOf } from './Sample.jsx'

const CONSENT = 'I looked at the summary. It is what was done and recorded on this visit.'
const ROLES = { collector: 'Collector', leader: 'Team leader', witness: 'Witness' }

/** Where a problem is corrected. */
function pathOf(row, view, visitId) {
  if (view.samples.some((s) => s.ref === row.ref)) return row.rule === 'sample_not_collected' ? samplePath(visitId, row.ref) : samplePath(visitId, row.ref, `?step=${stepOf(row.field)}${row.field ? `&field=${encodeURIComponent(row.field)}` : ''}`)
  return row.ref === 'visit' ? (row.rule.startsWith('waiting') ? '/field/sync' : visitPath(visitId)) : sitePath(visitId, row.ref)
}
const nameOf = (row, view) => { const s = view.samples.find((x) => x.ref === row.ref); return s ? sampleTitle(s) : view.sites.find((x) => x.ref === row.ref)?.site_name ?? 'The visit' }

function Summary({ view }) {
  const [text, setText] = useState(null)
  const taken = view.samples.filter(isTaken)
  const facts = [
    ['Visit', `${view.visit.plan.name}, ${view.visit.start_date}${view.visit.end_date !== view.visit.start_date ? ` to ${view.visit.end_date}` : ''}`], ['Started and finished', `${at(view.visit.started_at) || 'not started'}, ${at(view.visit.finished_at)}`],
    ['Sites', `${view.sites.filter((s) => s.progress.status === 'done').length} done, ${view.sites.filter((s) => s.progress.status === 'skipped').length} skipped`], ['Samples', `${taken.length} collected, ${view.samples.filter((s) => s.status === 'planned').length} not collected`],
    ['Containers', taken.reduce((n, s) => n + s.containers.length, 0)], ['Readings', taken.reduce((n, s) => n + s.readings.length, 0)], ['Photos and notes', `${view.photos.length} and ${view.notes.filter((n) => n.kind === 'note').length}`], ['Version of the record', view.visit.revision],
  ]
  return (
    <Block title="What is signed">
      <dl className="grid gap-3 rounded-xl border border-ink/20 bg-white p-4 text-ink sm:grid-cols-2">{facts.map(([label, value]) => <div key={label}><dt>{label}</dt><dd className="font-semibold wrap-anywhere">{value}</dd></div>)}</dl>
      <ul className="list-disc space-y-1 pl-6 text-ink">{taken.map((s) => <li key={s.ref} className="wrap-anywhere">{sampleTitle(s)}: {s.sampling_site?.site_name}, {s.collection_date} {s.collection_time ?? ''}</li>)}</ul>
      <button type="button" className={SIDE} aria-expanded={text !== null} onClick={() => setText(text === null ? recordText(view) : null)}>{text === null ? 'Show the exact text' : 'Hide the exact text'}</button>
      {text !== null && <pre className="max-h-72 overflow-auto rounded-xl border border-ink/20 bg-white p-3 font-mono text-[1rem] whitespace-pre-wrap text-ink wrap-anywhere">{text}</pre>}
    </Block>
  )
}

function Sign({ visitId, view, roles }) {
  const { person } = useOutletContext()
  const [values, setValues] = useState({ role: roles[0], method: 'drawn', name: roles[0] === 'witness' ? '' : person.name, image: null, consent: false })
  const [busy, setBusy] = useState(false)
  const set = (patch) => setValues((v) => ({ ...v, ...patch }))
  const ready = values.consent && values.name.trim() && (values.method === 'typed' || values.image)
  const sign = async () => {
    setBusy(true)
    try {
      const fingerprint = await sha256(recordText(store.view(visitId)))
      await store.add(visitId, 'signature', { role: values.role, printed_name: values.name.trim(), method: values.method, ...(values.method === 'drawn' ? { image: values.image } : {}), fingerprint, consent: true, signed_at: seconds(store.now()) })
    } catch { setBusy(false) } // the notice about the full storage says why
  }
  return (
    <Block title="Field record signature">
      {roles.length > 1 && <Choice legend="Who signs" value={values.role} options={roles.map((r) => [r, r === 'witness' ? 'A witness, on this phone' : `Me, as ${ROLES[r].toLowerCase()}`])} onChange={(role) => set({ role, name: role === 'witness' ? '' : person.name, image: null })} />}
      {values.role === 'witness' ? <Notice ok>A witness has no login here. The signature is marked as not verified by login.</Notice> : <p className="text-ink">You sign as {ROLES[values.role].toLowerCase()} with your account, {person.name}.</p>}
      <Field label="Name in print" required><input className={INPUT} maxLength={150} autoComplete="off" value={values.name} onChange={(e) => set({ name: e.target.value })} /></Field>
      <Choice legend="How" value={values.method} options={[['drawn', 'Sign by hand'], ['typed', 'Type my name']]} onChange={(method) => set({ method, image: null })} />
      {values.method === 'drawn' ? <SignaturePad key={values.role} onChange={(image) => set({ image })} /> : <p className="text-ink">Your name in print is used as the signature.</p>}
      <label className="flex items-start gap-3 text-ink"><input type="checkbox" className="accent-leaf-600" checked={values.consent} onChange={(e) => set({ consent: e.target.checked })} /> <span>{CONSENT}</span></label>
      <button type="button" className={MAIN} disabled={!ready || busy} onClick={sign}><PenLine className="h-5 w-5" aria-hidden="true" /> Sign</button>
      <p className="text-ink">This shows who confirmed the record. It is not a certified electronic signature.</p>
    </Block>
  )
}

export default function Review() {
  const { visitId, view, closed, writable } = useVisit()
  const { person } = useOutletContext()
  const { reasons } = useField()
  const { sending } = useSync()
  const navigate = useNavigate()
  const now = useNow(60000)
  const mine = useMemo(() => reasons[visitId] ?? {}, [reasons, visitId])
  const [draft, setDraft] = useState(mine)
  useEffect(() => { setDraft((d) => ({ ...mine, ...d })) }, [mine])
  const rows = useMemo(() => (view ? checkVisit({ ...view, visit: { ...view.visit, field_reasons: { ...view.visit.field_reasons, ...draft } } }, { now }) : []), [view, draft, now])
  if (!view) return <Missing />
  const { visit, signatures, settings } = view
  const waiting = waitingOf(visitId)
  const drafts = waiting.filter((r) => r.draft)
  const failed = waiting.filter((r) => ['finish', 'signature'].includes(r.kind) && r.state === 'attention')
  const stuck = waiting.filter((r) => ['attention', 'refused'].includes(r.state) && !failed.includes(r))
  const stops = blocking(rows)
  const give = (row, text) => {
    const next = { ...draft, [`${row.rule}@${row.ref}`]: text }
    setDraft(next)
    store.setMeta('reasons', { ...store.get().reasons, [visitId]: next }).catch(() => {})
  }
  const finished = !!visit.finished_at
  const finish = async () => {
    if (failed.length) await store.drop(failed)
    const used = Object.fromEntries(rows.map((r) => [`${r.rule}@${r.ref}`, draft[`${r.rule}@${r.ref}`]?.trim()]).filter(([, why]) => why))
    await store.add(visitId, 'finish', { at: seconds(store.now()), reasons: used }).catch(() => {})
    window.scrollTo(0, 0)
  }
  const valid = signatures.filter((s) => s.status === 'valid')
  const collector = valid.find((s) => s.role === 'collector')
  const leads = visit.can_manage || visit.team.some((m) => m.id === person.id && m.is_leader)
  const roles = !finished || stops.length || drafts.length ? [] : !collector ? (writable ? ['collector'] : [])
    : settings.second_signature === 'off' || !visit.can_collect ? [] : [...(leads && collector.user?.id !== person.id && !valid.some((s) => s.role === 'leader') ? ['leader'] : []), ...(!valid.some((s) => s.role === 'witness') ? ['witness'] : [])]
  const group = (level) => rows.filter((r) => r.level === level)
  const problems = [['error', 'Has to be solved'], ['warning', 'Warnings'], ['info', 'Good to know']].map(([level, title]) => group(level).length > 0 && (
      <Block key={level} title={`${title} (${group(level).length})`}>
        <ul className="space-y-3">
          {group(level).map((r) => (
            <li key={`${r.rule}@${r.ref}@${r.field}`} className="space-y-3 rounded-xl border border-ink/20 bg-white p-4 text-ink">
              <p className="flex flex-wrap gap-x-3"><Level value={level} /> <strong className="font-semibold wrap-anywhere">{nameOf(r, view)}</strong></p>
              <p>{r.message}</p>
              {level === 'warning' && !visit.locked_at && writable && <Field label="Why you continue" required><input className={INPUT} maxLength={500} value={draft[`${r.rule}@${r.ref}`] ?? r.reason ?? ''} onChange={(e) => give(r, e.target.value)} /></Field>}
              {level === 'warning' && (visit.locked_at || !writable) && <p>Reason: {r.reason || 'none'}</p>}
              {level !== 'info' && writable && <button type="button" className={SIDE} onClick={() => navigate(pathOf(r, view, visitId))}>Open it</button>}
            </li>
          ))}
        </ul>
      </Block>
    ))
  return (
    <Screen
      back={visitPath(visitId)} title="Review and sign" progress={visit.plan.name}
      action={!finished && writable ? <button type="button" className={MAIN} disabled={stops.length > 0 || drafts.length > 0 || stuck.length > 0} onClick={finish}><Flag className="h-5 w-5" aria-hidden="true" /> Finish the visit</button> : null}
    >
      <Notice>{closed && !visit.locked_at ? closed : ''}</Notice>
      {failed.map((r) => (
        <div key={r.uuid} className="space-y-2">
          <Notice>{recordTitle(r, view)}: {r.problem.message}</Notice>
          {(r.problem.details?.problems ?? []).map((p, i) => <p key={i} className="text-ink">{p.message}</p>)}
          {r.kind === 'signature' && <button type="button" className={SIDE} onClick={() => store.drop([r])}>Look again and sign once more</button>}
        </div>
      ))}
      {(drafts.length > 0 || stuck.length > 0) && <Block title="Not finished"><Rows>{[...drafts, ...stuck].map((r) => <Row key={r.uuid} onClick={() => navigate(r.kind === 'sample' && !r.conflicts?.length ? samplePath(visitId, r.ref, '?step=check') : r.kind === 'site' ? visitPath(visitId, `/sites/new?ref=${r.ref}`) : '/field/sync')} title={recordTitle(r, view)}><RecordState record={r} sending={sending} /></Row>)}</Rows></Block>}
      {waiting.length > 0 && <p className="text-ink">{waiting.length === 1 ? '1 record of this visit is' : `${waiting.length} records of this visit are`} not on the server yet. {finished ? 'Everything is sent before the signature.' : 'You can finish the visit now: everything is sent first.'}</p>}
      {/* When it is finished and every warning has its reason, the signature comes first. */}
      {finished && !stops.length && rows.length > 0 ? <details className="rounded-xl border border-ink/20 bg-white p-4 text-ink"><summary className="flex cursor-pointer items-center font-semibold">Warnings and remarks ({rows.length})</summary><div className="space-y-5 pt-3">{problems}</div></details> : problems}
      {!rows.length && <p className="flex items-center gap-2 text-ink"><CircleCheck className="h-6 w-6" aria-hidden="true" /> No open problems.</p>}
      {finished && <Summary view={view} />}
      {finished && stops.length > 0 && <Notice>Solve the open problems before you sign.</Notice>}
      {valid.length > 0 && (
        <Block title="Signed by">
          <ul className="space-y-3">{valid.map((s) => <li key={s.uuid} className="space-y-1 rounded-xl border border-ink/20 bg-white p-4 text-ink"><strong className="block font-semibold">{s.printed_name}, {ROLES[s.role].toLowerCase()}</strong><span className="block">{s.verified ? `Account of ${s.user?.name}` : 'Not verified by login'}</span><span className="block">{at(s.signed_at)}{s.received_at && `, received by the server ${at(s.received_at)}`}</span><RecordState record={store.record(s.uuid)} sending={sending} /></li>)}</ul>
        </Block>
      )}
      {roles.length > 0 && <Sign key={roles.join()} visitId={visitId} view={view} roles={roles} />}
      {collector && settings.second_signature === 'required' && !valid.some((s) => s.role !== 'collector') && <Notice ok>Your organization asks for a second signature: a team leader with their own login, or a witness on this phone.</Notice>}
    </Screen>
  )
}
