import { useState } from 'react'
import { Link, useOutletContext } from 'react-router-dom'
import { Trash2 } from 'lucide-react'
import { useScanSound } from '../../hooks/useScanner.js'
import { CUSTODY, DRAFT } from '../../lib/custody.js'
import { readDraft, writeDraft } from '../../lib/drafts.js'
import { sampleTitle, useField } from '../../lib/field/app.js'
import { showCode } from '../../lib/tracking.js'
import { findCode } from '../../components/field/Labels.jsx'
import { Block, MAIN, Saved, Screen } from '../../components/field/ui.jsx'
import { BTN_GHOST } from '../../components/dashboard/ui.jsx'
import Scanner from '../../components/tracking/Scanner.jsx'

/** The list of containers for a transfer. It is the draft of the page New transfer, so it is finished there with a connection. */
export default function Transfer() {
  useField()
  const { online, signedIn, person } = useOutletContext()
  const sound = useScanSound()
  const key = [person.id, person.organizationId, DRAFT]
  const [draft, setDraft] = useState(() => readDraft(...key) ?? {})
  const [message, setMessage] = useState('')
  const codes = draft.codes ?? []
  const keep = (next) => { const all = { ...draft, codes: next }; setDraft(all); writeDraft(next.length || draft.containers?.length || draft.type ? all : null, ...key) }
  const nameOf = (code) => { const found = findCode(code); return found?.sample ? `${sampleTitle(found.sample)}${found.container ? `, container ${found.container.number}` : ''}` : showCode(code) }
  const take = (code) => {
    if (codes.includes(code)) { sound.play('repeat'); return setMessage(`${nameOf(code)} is already in the list.`) }
    sound.play('ok')
    keep([...codes, code])
    return setMessage(`${nameOf(code)} added.`)
  }
  return (
    <Screen back="/field/scan" title="Prepare a transfer" progress="Works without a connection">
      <p className="text-ink">Scan the containers that you hand over. The list stays on this phone as a draft. Sending and accepting need a connection, because the server must check who has each container.</p>
      <Scanner onCode={take} sound={sound} action="Add" />
      <p role="status" aria-live="polite" className={message ? 'font-semibold text-ink' : 'sr-only'}>{message}</p>
      <Block title={`${codes.length} scanned`}>
        {codes.length === 0 ? <p className="text-ink">Nothing scanned yet.</p> : <ul className="divide-y divide-[var(--field-line)]">{codes.map((code) => <li key={code} className="flex items-center justify-between gap-3 py-2 text-ink"><span className="wrap-anywhere">{nameOf(code)}</span><button type="button" className={BTN_GHOST} aria-label={`Remove ${nameOf(code)}`} onClick={() => { keep(codes.filter((x) => x !== code)); setMessage(`${nameOf(code)} removed.`) }}><Trash2 className="h-5 w-5" aria-hidden="true" /></button></li>)}</ul>}
        {draft.containers?.length > 0 && <p className="text-ink">{draft.containers.length} more are in the draft already.</p>}
        <Saved />
      </Block>
      {codes.length > 0 && (online && signedIn ? <Link className={MAIN} to={`${CUSTODY}/new-transfer`}>Finish and send</Link> : <p className="text-ink">With a connection, open <strong>New transfer</strong> on this phone to finish and send it.</p>)}
    </Screen>
  )
}
