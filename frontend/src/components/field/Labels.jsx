import { useState } from 'react'
import { useOutletContext } from 'react-router-dom'
import { PackageCheck, ScanLine } from 'lucide-react'
import { useScanSound } from '../../hooks/useScanner.js'
import { sampleTitle, store, useSync } from '../../lib/field/app.js'
import { at, CUSTODY } from '../../lib/field/screens.js'
import { nameOf } from '../../lib/samples.js'
import { CONDITIONS, showCode } from '../../lib/tracking.js'
import { BTN_GHOST } from '../dashboard/ui.jsx'
import { Notice } from '../access/ui.jsx'
import CustodyDialog from '../tracking/CustodyDialog.jsx'
import Scanner from '../tracking/Scanner.jsx'
import { RecordState } from './ui.jsx'

/** Where a code is on this phone: { visitId, sample, container }, also when it is not sent yet. */
export function findCode(code) {
  for (const p of store.packages()) {
    for (const sample of store.view(p.visitId).samples) {
      const container = sample.containers.find((c) => c.code === code)
      if (container) return { visitId: p.visitId, sample, container }
    }
  }
  return null
}
/** Links a code of a pre-printed label; returns what is wrong, or ''. */
export async function linkCode(visitId, view, container, code) {
  const used = findCode(code)
  if (used) return `This code is already on container ${used.container.number} of ${sampleTitle(used.sample)}.`
  await store.add(visitId, 'code', { container: container.ref, code, reason: null })
  return ''
}
export const isKnownFree = (view, code) => view.free_codes.includes(code)

/** The label and the custody of each container of a sample. */
export default function Labels({ visitId, view, sample, writable }) {
  const { sending } = useSync()
  const { person } = useOutletContext()
  const sound = useScanSound()
  const [scan, setScan] = useState(null)
  const [custody, setCustody] = useState(null)
  const [state, setState] = useState({ ok: true, text: '' })
  const records = store.records(visitId)
  const take = async (code) => {
    const problem = await linkCode(visitId, view, scan, code).catch(() => 'The code could not be saved on this phone.')
    sound.play(problem ? 'bad' : 'ok')
    if (!problem) setScan(null)
    setState({ ok: !problem, text: problem || (isKnownFree(view, code) ? 'The code is linked.' : 'The code is linked. This phone does not know the label, so the server checks it when it is sent.') })
  }
  if (!sample?.containers.length) return <p className="text-ink">Add a container first.</p>
  const locations = [...new Set(view.samples.flatMap((s) => s.containers.map((c) => c.last_location)).filter(Boolean))]
  return (
    <div className="space-y-4">
      {!sample.sample_code && <p className="text-ink">The official sample ID comes from the server. Until then link a pre-printed code, or write the field ID on the bottle. Do not write the temporary ID as if it were the official one.</p>}
      <Notice ok={state.ok}>{state.text}</Notice>
      {sample.containers.map((c) => {
        const codes = records.filter((r) => r.kind === 'code' && r.values.container === c.ref && r.state !== 'saved')
        const events = records.filter((r) => r.kind === 'custody' && r.values.container === c.ref && r.state !== 'saved')
        return (
          <section key={c.ref} aria-label={`Container ${c.number}`} className="space-y-3 rounded-xl border border-ink/20 bg-white p-4 text-ink">
            <h2 className="font-display text-[1.1875rem] font-semibold">Container {c.number}{c.type && `, ${nameOf(c.type)}`}</h2>
            <p>{c.code ? <>Code <strong className="font-mono font-semibold">{showCode(c.code)}</strong></> : 'No code yet'}</p>
            {codes.map((r) => (
              <div key={r.uuid} className="space-y-2">
                {r.state !== 'waiting' && <p className="font-mono">{showCode(r.values.code)}</p>}
                <RecordState record={r} sending={sending} />
                <Notice>{r.problem?.message}</Notice>
                {writable && r.state !== 'held' && !sending?.includes(r.uuid) && <button type="button" className={`${BTN_GHOST} w-full`} onClick={() => { store.drop([r]); setState({ ok: true, text: '' }) }}>Remove this code</button>}
              </div>
            ))}
            {writable && !c.code && scan?.ref !== c.ref && <button type="button" className={`${BTN_GHOST} w-full`} onClick={() => { setScan(c); setState({ ok: true, text: '' }) }}><ScanLine className="h-5 w-5" aria-hidden="true" /> Link a pre-printed code</button>}
            {scan?.ref === c.ref && <><Scanner onCode={take} sound={sound} action="Link" /><button type="button" className={`${BTN_GHOST} w-full`} onClick={() => setScan(null)}>Cancel</button></>}
            <p>{c.last_event_at ? `${c.holder ? `With ${c.holder.name}` : 'Not carried by anybody'}${c.last_location ? `, ${c.last_location}` : ''}${c.last_condition ? `, ${CONDITIONS[c.last_condition]?.[0].toLowerCase()}` : ''}. ${at(c.last_event_at)}` : 'No custody event yet'}</p>
            {events.map((r) => <div key={r.uuid} className="space-y-2"><p>{CUSTODY.types.find((t) => t.value === r.values.type).label}: <RecordState record={r} sending={sending} /></p><Notice>{r.problem?.message}</Notice></div>)}
            {writable && !scan && <button type="button" className={`${BTN_GHOST} w-full`} onClick={() => setCustody(c)}><PackageCheck className="h-5 w-5" aria-hidden="true" /> Record custody</button>}
          </section>
        )
      })}
      {custody && (
        <CustodyDialog
          containers={[{ id: custody.ref, number: custody.number, holder: custody.holder, sample: { sample_code: sampleTitle(sample) } }]} options={{ ...CUSTODY, locations }} type={custody.holder?.id === person.id ? 'stored' : 'taken'}
          onSave={async (values) => { await store.add(visitId, 'custody', { ...values, container: custody.ref }); setCustody(null) }} onDone={() => {}} onClose={() => setCustody(null)}
        />
      )}
    </div>
  )
}
