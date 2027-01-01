import { useState } from 'react'
import { Hand } from 'lucide-react'
import { fromLocal, filled, toLocal } from '../../lib/custody.js'
import { fmtTime } from '../../lib/research.js'
import { Badge, BTN, BTN_GHOST, Field, Table } from '../dashboard/ui.jsx'
import { useWorkspace } from '../research/context.js'
import { ActionDialog, Mark, Reason, SampleLink } from './parts.jsx'

export const DISPOSAL_STATES = { requested: ['Waiting for approval', 'yellow'], approved: ['Approved', 'blue'], refused: ['Refused', 'gray'], done: ['Disposed of', 'green'] }

/** Approve, refuse, or write down that it was done. */
function WorkDialog({ kind, disposal: d, ...rest }) {
  const name = `${d.sample_code}, container ${d.container}`
  if (kind === 'finish') return (
    <ActionDialog title={`Dispose of ${name}`} submitLabel="Save disposal" url={`/disposals/${d.id}/finish`} initial={{ method: '', at: toLocal(new Date()), note: '' }} body={(v) => ({ ...filled(v), at: fromLocal(v.at), version: d.version })} {...rest}>
      {({ errors, bind }) => (
        <>
          <p className="text-[13px] text-ink">Save this only when it is done. It ends the custody of the container and cannot be taken back.</p>
          <Field label="Method" required error={errors.method}><input maxLength={150} {...bind('method')} /></Field>
          <Field label="When" error={errors.at}><input type="datetime-local" {...bind('at')} /></Field>
          <Field label="Note" error={errors.note}><textarea rows={2} maxLength={500} {...bind('note')} /></Field>
        </>
      )}
    </ActionDialog>
  )
  const approve = kind === 'approve'
  return (
    <ActionDialog title={approve ? `Approve the disposal of ${name}?` : `Refuse the disposal of ${name}?`} submitLabel={approve ? 'Approve' : 'Refuse'} url={`/disposals/${d.id}/decide`} initial={{ note: '' }} body={(v) => ({ approve, note: v.note.trim() || null, version: d.version })} {...rest}>
      {(form) => <><p className="text-[13px] text-ink wrap-anywhere">{d.requested_by.name} asked for it: {d.reason}</p><Reason form={form} name="note" label={approve ? 'Note' : 'Reason'} required={!approve} /></>}
    </ActionDialog>
  )
}

export function DisposalTable({ rows, onDone }) {
  const { p, readOnly } = useWorkspace()
  const [dialog, setDialog] = useState(null)
  const button = (d, kind, label, look = BTN_GHOST) => d.can[kind] && !readOnly && <button key={kind} type="button" className={look} aria-label={`${label}: ${d.sample_code}, container ${d.container}`} disabled={d.on_hold && kind !== 'refuse'} title={d.on_hold ? 'It is marked: hold, do not dispose.' : undefined} onClick={() => setDialog({ kind, disposal: d })}>{label}</button>
  return (
    <>
      <Table heads={['Container', 'State', 'Reason', 'Requested', 'Decided', 'Disposed of', 'Work']} rows={rows.map((d) => [d.id, [
        <SampleLink key="s" sample={d} number={d.container} />, <span key="b" className="flex flex-col items-start gap-1"><Badge tone={DISPOSAL_STATES[d.state][1]}>{DISPOSAL_STATES[d.state][0]}</Badge>{d.on_hold && <Mark icon={Hand} tone="orange">On hold</Mark>}</span>, <span key="r" className="wrap-anywhere">{d.reason}</span>,
        <span key="q">{d.requested_by.name}<span className="block text-[12px] text-ink/70">{fmtTime(d.requested_at, p)}</span></span>, d.decided_at && <span key="d">{d.decided_by}<span className="block text-[12px] text-ink/70">{fmtTime(d.decided_at, p)}{d.decision_note && `: ${d.decision_note}`}</span></span>,
        d.disposed_at && <span key="o">{d.method}<span className="block text-[12px] text-ink/70">{d.disposed_by}, {fmtTime(d.disposed_at, p)}{d.note && `: ${d.note}`}</span></span>,
        Object.values(d.can).some(Boolean) && <span key="w" className="flex flex-wrap gap-2">{button(d, 'approve', 'Approve', BTN)}{button(d, 'finish', 'Record disposal', BTN)}{button(d, 'refuse', d.state === 'approved' ? 'Take back' : 'Refuse')}</span>,
      ]])} />
      {dialog && <WorkDialog {...dialog} onClose={() => setDialog(null)} onDone={(body) => { setDialog(null); onDone(body) }} />}
    </>
  )
}
