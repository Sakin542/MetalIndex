import { useState } from 'react'
import { Link } from 'react-router-dom'
import { BadgeCheck, Boxes, CircleCheck, CornerDownRight, FlaskConical, Hand, Loader2, PackageOpen, Plus, ShieldCheck, Trash2, TriangleAlert, Truck, X } from 'lucide-react'
import { useApi } from '../../hooks/useApi.js'
import { useCustodyLive, useServerNow } from '../../hooks/useTracking.js'
import { api, apiError } from '../../lib/api.js'
import { amountOf, filled, SUB_KINDS, treeOf, UNITS, unitOf } from '../../lib/custody.js'
import { fmtDay, fmtTime, labelOf } from '../../lib/research.js'
import { INSTRUMENT_STATES } from '../../lib/laboratory.js'
import { nameOf, SAMPLES_HOME } from '../../lib/samples.js'
import { BTN_GHOST, Empty, Field, INPUT, Table } from '../dashboard/ui.jsx'
import { Loadable, Section } from '../access/ui.jsx'
import { Options } from '../organization/parts.jsx'
import { MetalChecks } from '../metals/select.jsx'
import { LINK } from '../research/RecordPage.jsx'
import { useWorkspace } from '../research/context.js'
import { LiveState } from '../samples/parts.jsx'
import { Warning } from '../laboratory/parts.jsx'
import { Holder, Place, Since } from '../tracking/parts.jsx'
import { DisposalTable } from './DisposalTable.jsx'
import { ActionDialog, Check, CustodyState, ExportButtons, Mark, NeedsConnection, ProblemList, Reason, TransferTable, useMessage } from './parts.jsx'

const name = (c) => `${c.sample.sample_code}, container ${c.number}`
const units = UNITS.map((unit) => [unit, unitOf(unit)])

function AmountFields({ form, value, unit, label, required, hint }) {
  return (
    <div className="grid grid-cols-[1fr_7rem] gap-3">
      <Field label={label} required={required} error={form.errors[value]} hint={hint}><input type="number" min={0} step="any" inputMode="decimal" {...form.bind(value)} /></Field>
      <Field label="Unit" error={form.errors[unit]}><select {...form.bind(unit)}><Options list={units} /></select></Field>
    </div>
  )
}

/** Taken for analysis: for which metals. Chromium VI is not the same as total chromium. */
function AnalysisFields({ form, container }) {
  const { errors, values, set, bind } = form
  const chosen = values.metal_ids
  const o = useApi(chosen.length ? `/containers/${container.id}/analysis-options` : null, { metal_ids: chosen }, chosen.join()).data // what the laboratory has for these metals and this sample type
  const method = o?.methods.find((m) => String(m.id) === String(values.laboratory_method_version_id))
  const instruments = (o?.instruments ?? []).filter((i) => !method?.instrument_ids.length || method.instrument_ids.includes(i.id))
  const instrument = instruments.find((i) => String(i.id) === String(values.instrument_id))
  const state = (i) => [labelOf(INSTRUMENT_STATES, i.state).toLowerCase(), i.late && (i.permit ? 'calibration late, allowed once' : 'calibration late')].filter(Boolean).join(', ')
  return (
    <>
      <MetalChecks label="For which metals?" value={chosen} onChange={(ids) => set('metal_ids', ids)} error={errors.metal_ids} />
      {o && (o.methods.length > 0 || o.instruments.length > 0) && (
        <div className="grid gap-3.5 sm:grid-cols-2">
          <Field label="Method" error={errors.laboratory_method_version_id} hint={method && !method.authorized ? undefined : 'Only approved methods for all these metals.'}>
            <select {...bind('laboratory_method_version_id')}><option value="">Not chosen</option><Options list={o.methods.map((m) => [m.id, `${m.code}, version ${m.number}${m.authorized ? '' : ' (you are not authorized)'}`])} /></select>
          </Field>
          <Field label="Instrument" error={errors.instrument_id}><select {...bind('instrument_id')}><option value="">Not chosen</option><Options list={instruments.map((i) => [i.id, `${i.name} (${state(i)})`])} /></select></Field>
        </div>
      )}
      {method && !method.authorized && <p role="status"><Warning>You have no valid authorization for this method and sample type. A manager or quality person of the laboratory can add one.</Warning></p>}
      {instrument && !instrument.usable && <p role="status"><Warning>{instrument.name} cannot be used now: {state(instrument)}.</Warning></p>}
      <Reason form={form} required={false} label="Reason" hint="Needed when a holding time is over or not set." />
    </>
  )
}

/** Back from the analysis, or nothing is left. */
function EndFields({ form, container }) {
  const { errors, values, bind } = form
  const places = useApi('/storage-places', {}, 'storage', { live: false }).data?.places ?? []
  const used = values.outcome === 'used_up'
  return (
    <>
      <Field label="What happened?"><select {...bind('outcome')}><option value="returned">Some is left, and it goes back</option><option value="used_up">It is used up</option></select></Field>
      <AmountFields form={form} value="amount" unit="unit" label="Amount used" required={!used && container.amount_left !== null} hint={container.amount_left === null ? 'The amount in the container is not recorded.' : `${amountOf(container.amount_left, container.unit)} were left.`} />
      {!used && <Field label="Put into" error={errors.storage_place_id}><select {...bind('storage_place_id')}><option value="">No storage place, it stays with the laboratory</option><Options list={places.filter((x) => x.is_active && x.can.work && x.laboratory_id === container.laboratory?.id).map((x) => [x.id, x.path])} /></select></Field>}
      {!used && values.storage_place_id && <Check form={form} name="confirmed">Put it there even if the place is full or does not fit the preservation.</Check>}
      <Field label="Note" error={errors.note}><input maxLength={500} {...bind('note')} /></Field>
    </>
  )
}

const part = (c) => ({ sub_kind: 'aliquot', amount: '', unit: c.unit ?? 'mL', taken: '', taken_unit: c.unit ?? 'mL', purpose: '' })
function DivideFields({ form, container }) {
  const { values, errors, set } = form
  const change = (i, patch) => set('parts', values.parts.map((x, j) => (j === i ? { ...x, ...patch } : x)))
  return (
    <>
      <p className="text-[13px] text-ink">Each one becomes a container with its own tracking code and history.{container.amount_left !== null && ` ${amountOf(container.amount_left, container.unit)} are left in this container.`}</p>
      {errors.parts && <p role="alert" className="text-[12.5px] text-red-700">{errors.parts}</p>}
      {values.parts.map((x, i) => {
        const input = (key, label, props = {}) => <Field label={label} error={errors[`parts.${i}.${key}`]}><input value={x[key]} onChange={(e) => change(i, { [key]: e.target.value })} className={INPUT} {...props} /></Field>
        const select = (key, label, list) => <Field label={label} error={errors[`parts.${i}.${key}`]}><select value={x[key]} onChange={(e) => change(i, { [key]: e.target.value })} className={INPUT}><Options list={list} /></select></Field>
        const number = { type: 'number', min: 0, step: 'any', inputMode: 'decimal' }
        return (
          <fieldset key={i} className="rounded-xl border border-ink/12 p-3.5">
            <legend className="px-1 text-[12.5px] font-semibold text-ink">Sub-sample {i + 1}</legend>
            <div className="grid gap-3 sm:grid-cols-2">
              {select('sub_kind', 'Kind', SUB_KINDS)}{input('purpose', 'For what?', { maxLength: 255 })}
              <div className="grid grid-cols-[1fr_5.5rem] gap-2">{input('taken', 'Taken from the container', number)}{select('taken_unit', 'Unit', units)}</div>
              <div className="grid grid-cols-[1fr_5.5rem] gap-2">{input('amount', 'Amount of the sub-sample', number)}{select('unit', 'Unit', units)}</div>
            </div>
            {values.parts.length > 1 && <button type="button" className={`${BTN_GHOST} mt-3`} onClick={() => set('parts', values.parts.filter((_, j) => j !== i))}><X className="h-4 w-4" aria-hidden="true" /> Remove</button>}
          </fieldset>
        )
      })}
      {values.parts.length < 50 && <button type="button" className={`${BTN_GHOST} w-full`} onClick={() => set('parts', [...values.parts, part(container)])}><Plus className="h-4 w-4" aria-hidden="true" /> Another one</button>}
    </>
  )
}

/** One form for one kind of work with a container. */
function WorkDialog({ kind, container: c, use, ...rest }) {
  const at = `/containers/${c.id}`
  const forms = {
    seal: { title: `Seal ${name(c)}`, submitLabel: 'Save seal', url: `${at}/seal`, initial: { number: '' }, children: ({ errors, bind }) => <Field label="Seal number" required error={errors.number} hint="Each number is used once in the organization."><input maxLength={50} {...bind('number')} /></Field> },
    hold: { title: c.on_hold ? `Remove the hold of ${name(c)}?` : `Hold ${name(c)}`, submitLabel: c.on_hold ? 'Remove hold' : 'Hold', url: `${at}/hold`, method: 'put', initial: { reason: '' }, body: (v) => ({ ...v, on: !c.on_hold }), children: (form) => <><p className="text-[13px] text-ink">{c.on_hold ? `Held: ${c.hold_reason}` : 'It cannot be disposed of until the hold is removed.'}</p><Reason form={form} /></> },
    analyse: { title: `Take ${name(c)} for analysis`, submitLabel: 'Take for analysis', url: `${at}/analysis-use`, initial: { metal_ids: [], laboratory_method_version_id: '', instrument_id: '', reason: '' }, body: filled, children: (form) => <AnalysisFields form={form} container={c} /> },
    end: { title: `End the analysis of ${name(c)}`, submitLabel: 'Save', url: `/analysis-uses/${use?.id}/end`, initial: { outcome: 'returned', amount: '', unit: c.unit ?? 'mL', storage_place_id: '', confirmed: false, note: '' }, body: ({ unit, storage_place_id, confirmed, ...v }) => ({ ...filled(v), ...(v.amount === '' ? {} : { unit }), ...(storage_place_id && v.outcome === 'returned' ? { storage_place_id: Number(storage_place_id), confirmed } : {}) }), children: (form) => <EndFields form={form} container={c} /> },
    divide: { title: `Sub-samples of ${name(c)}`, submitLabel: 'Make sub-samples', url: `${at}/sub-samples`, initial: { parts: [part(c)] }, body: ({ parts }) => ({ parts: parts.map((x) => ({ sub_kind: x.sub_kind, purpose: x.purpose.trim() || null, ...(x.amount === '' ? {} : { amount: x.amount, unit: x.unit }), ...(x.taken === '' ? {} : { taken: x.taken, taken_unit: x.taken_unit }) })) }), children: (form) => <DivideFields form={form} container={c} /> },
    disposal: { title: `Ask to dispose of ${name(c)}`, submitLabel: 'Ask for disposal', url: `${at}/disposal`, initial: { reason: '' }, children: (form) => <><p className="text-[13px] text-ink">Another person has to approve it.</p><Reason form={form} /></> },
  }
  return <ActionDialog {...forms[kind]} {...rest} />
}

const GONE = ['used_up', 'lost', 'disposed']

function Container({ container: c, depth, use, asked, now, onWork, readOnly }) {
  const { p, user } = useWorkspace()
  const open = !c.removed && !GONE.includes(c.custody_state) && !readOnly
  const free = open && !c.transfer
  const work = [
    free && c.can.analyse && !use && ['received', 'stored'].includes(c.custody_state) && ['analyse', 'Take for analysis'], open && c.can.analyse && use && ['end', 'End analysis'],
    free && c.can.analyse && c.custody_state !== 'rejected' && ['divide', 'Sub-samples'], free && c.can.custody && ['seal', 'Seal'],
    open && (c.on_hold ? c.can.release_hold : c.can.custody || c.can.release_hold) && ['hold', c.on_hold ? 'Remove hold' : 'Hold'], free && c.can.custody && !asked && !c.on_hold && ['disposal', 'Ask for disposal'],
  ].filter(Boolean)
  const seal = c.seals.at(-1)
  const line = (label, value) => value && <div><dt className="text-[12px] text-ink/70">{label}</dt><dd className="wrap-anywhere">{value}</dd></div>
  return (
    <li className="px-4 py-3.5 text-[13px] text-ink sm:px-5" style={depth ? { paddingLeft: `${1.25 + 1.5 * depth}rem` } : undefined}>
      <div className="flex flex-wrap items-center gap-2">
        {depth > 0 && <CornerDownRight className="h-4 w-4 text-ink/55" aria-hidden="true" />}
        <strong>Container {c.number}{c.removed && ', removed'}</strong><span className="text-ink/75">{[c.sub_kind && labelOf(SUB_KINDS, c.sub_kind), nameOf(c.type)].filter(Boolean).join(', ')}</span>
        <CustodyState value={c.custody_state} />{c.on_hold && <Mark icon={Hand} tone="orange">Hold, do not dispose</Mark>}{asked && <Mark icon={Trash2} tone="yellow">Disposal {asked.state === 'approved' ? 'approved' : 'requested'}</Mark>}
      </div>
      <dl className="mt-2 grid gap-x-5 gap-y-2 sm:grid-cols-2 lg:grid-cols-4">
        {line('Who has it', <Holder container={c} />)}{line('Last place', <Place container={c} />)}{line('Last event', <Since at={c.last_event_at} now={now} />)}{line('Amount left', amountOf(c.amount_left, c.unit))}
        {line('Seal', seal && `${seal.number}, ${seal.applied_by}, ${fmtTime(seal.applied_at, p)}`)}{line('In analysis', use && `${use.metals.join(', ')}, by ${use.taken_by.id === user.id ? 'you' : use.taken_by.name}`)}{line('Hold', c.on_hold && c.hold_reason)}
      </dl>
      {work.length > 0 && <div className="btn-row mt-3">{work.map(([kind, label]) => <button key={kind} type="button" className={BTN_GHOST} aria-label={`${label}: container ${c.number}`} onClick={() => onWork(kind, c, use)}>{label}</button>)}</div>}
    </li>
  )
}

/** Compares every entry with its fingerprint. */
function CheckHistory({ sampleId }) {
  const [state, setState] = useState({})
  const run = async () => {
    setState({ busy: true })
    try { setState({ result: (await api.get(`/samples/${sampleId}/custody/verify`)).data.data }) } catch (err) { setState({ failure: apiError(err).message }) }
  }
  const { busy, result, failure } = state
  return (
    <Section icon={ShieldCheck} title="Check history" action={<button type="button" className={BTN_GHOST} disabled={busy} onClick={run}>{busy && <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />} Check now</button>}>
      <div className="p-4 text-[13px] text-ink sm:px-5" aria-live="polite">
        {failure ? <p className="text-red-700">{failure}</p> : !result ? <p>Every entry has a fingerprint of its data and of the entry before it. The check finds the first one that does not match.</p> : (
          <ul className="space-y-1.5">{result.containers.map((c) => <li key={c.container_id} className={`flex items-start gap-2 ${c.ok ? '' : 'font-semibold text-red-700'}`}>{c.ok ? <CircleCheck className="h-4.5 w-4.5 shrink-0 text-leaf-700" aria-hidden="true" /> : <TriangleAlert className="h-4.5 w-4.5 shrink-0" aria-hidden="true" />}<span>Container {c.number}: {c.ok ? `${c.entries} ${c.entries === 1 ? 'entry matches' : 'entries match'}` : `${c.why}${c.sequence ? ` First wrong entry: number ${c.sequence}.` : ''}`}</span></li>)}</ul>
        )}
        <p className="mt-2 text-[12.5px] text-ink/70">It shows accidental or simple changes. Somebody with full access to the database could rebuild the fingerprints.</p>
      </div>
    </Section>
  )
}

/** The chain-of-custody record of a sample: who has each container, what is open, and what was done with it. */
export default function CustodyTab({ sample }) {
  const { p, readOnly } = useWorkspace()
  const request = useApi(`/samples/${sample.id}/custody`, {}, String(sample.id))
  const live = useCustodyLive(request.refresh, (m) => ['transfer', 'storage', 'disposal', 'problem'].includes(m.type) || m.id === sample.id)
  const now = useServerNow(request.meta?.server_time)
  const [dialog, setDialog] = useState(null)
  const { say, notice } = useMessage()
  const close = () => setDialog(null)
  const done = ({ message }) => { close(); say(message); request.refresh() }
  return (
    <div className="space-y-5">
      <NeedsConnection live={live} />
      {notice}
      <Loadable request={request}>
        {(d) => {
          const { complete, open } = d.completeness
          const uses = Object.fromEntries(d.uses.filter((u) => !u.ended_at).map((u) => [u.container_id, u]))
          const asked = Object.fromEntries(d.disposals.filter((x) => ['requested', 'approved'].includes(x.state)).map((x) => [x.container_id, x]))
          return (
            <div className="space-y-5">
              <Section icon={BadgeCheck} title="Chain-of-custody record" action={d.can.export && <span className="btn-row"><ExportButtons base={`/samples/${sample.id}/custody`} name={`custody-${sample.sample_code}`} /></span>}>
                <div className="space-y-3 p-4 text-[13px] text-ink sm:px-5">
                  <p className="flex flex-wrap items-center gap-3">{complete ? <Mark icon={CircleCheck} tone="green">Complete</Mark> : <Mark icon={TriangleAlert} tone="orange">Open problems: {open.length}</Mark>}{d.summary && <strong>{d.summary}</strong>}<LiveState live={live} /></p>
                  {!complete && <ul className="list-disc space-y-1 pl-5">{open.map((text) => <li key={text} className="wrap-anywhere">{text}</li>)}</ul>}
                  {d.keep_until && <p>Keep until {fmtDay(d.keep_until, p)}.</p>}
                  <p>All handovers in order are on the <Link to={`${SAMPLES_HOME}/${sample.id}?tab=timeline`} className={LINK}>Timeline</Link>.</p>
                </div>
              </Section>
              <Section icon={Boxes} title="Containers">
                {d.containers.length === 0 ? <Empty icon={PackageOpen} title="This sample has no containers yet" /> : <ul className="divide-y divide-ink/8">{treeOf(d.containers).map(([c, depth]) => <Container key={c.id} container={c} depth={depth} use={uses[c.id]} asked={asked[c.id]} now={now} readOnly={readOnly} onWork={(kind, container, use) => setDialog({ kind, container, use })} />)}</ul>}
              </Section>
              <Section icon={TriangleAlert} title="Problems">{d.problems.length === 0 ? <Empty icon={CircleCheck} title="No problems found" /> : <ProblemList rows={d.problems} canExplain={d.can.explain && !readOnly} onDone={done} />}</Section>
              <Section icon={Truck} title="Transfers">{d.transfers.length === 0 ? <Empty icon={Truck} title="No transfers yet" /> : <TransferTable rows={d.transfers} />}</Section>
              {d.uses.length > 0 && <Section icon={FlaskConical} title="Taken for analysis"><Table heads={['Container', 'Metals', 'Taken', 'Returned or used up', 'Used', 'Left', 'Reason']} rows={d.uses.map((u) => [u.id, [`Container ${u.container}`, u.metals.join(', '), `${u.taken_by.name}, ${fmtTime(u.taken_at, p)}`, u.ended_at ? `${u.outcome === 'used_up' ? 'Used up' : 'Returned'}, ${u.ended_by}, ${fmtTime(u.ended_at, p)}` : 'Still in analysis', amountOf(u.amount_used, u.unit), amountOf(u.amount_left, u.unit), u.reason]])} /></Section>}
              {d.disposals.length > 0 && <Section icon={Trash2} title="Disposal"><DisposalTable rows={d.disposals} onDone={done} /></Section>}
              <CheckHistory sampleId={sample.id} />
            </div>
          )
        }}
      </Loadable>
      {dialog && <WorkDialog {...dialog} onClose={close} onDone={done} />}
    </div>
  )
}
