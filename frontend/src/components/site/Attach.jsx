import { useEffect, useRef, useState } from 'react'
import { ArrowRight, Loader2, RotateCcw } from 'lucide-react'
import { api, apiError } from '../../lib/api.js'
import { BTN, BTN_GHOST } from '../dashboard/ui.jsx'
import { Notice, Section } from '../access/ui.jsx'
import { LeaveGuard } from '../project/SavedForm.jsx'
import { PhotoQueue } from './PhotoQueue.jsx'

/** The record exists. Its first note (of a site) and photos follow one by one; what fails can be sent again. queueProps: for PhotoQueue. */
export default function Attach({ id, message, note = null, queue, queueProps, onDone }) {
  const [busy, setBusy] = useState(true)
  const [failure, setFailure] = useState('')
  const waiting = useRef(note)
  const started = useRef(false)
  const send = async () => {
    setBusy(true)
    setFailure('')
    let failed = 0
    if (waiting.current) {
      try {
        await api.post(`/sites/${id}/notes`, waiting.current)
        waiting.current = null
      } catch (err) {
        failed += 1
        setFailure(`The note was not saved: ${apiError(err).message}`)
      }
    }
    failed += await queue.upload(id)
    if (failed) setBusy(false)
    else onDone()
  }
  useEffect(() => {
    if (!started.current) send()
    started.current = true
  }, []) // eslint-disable-line react-hooks/exhaustive-deps
  return (
    <div className="field-form space-y-4">
      <LeaveGuard dirty />
      <Notice ok>{message}</Notice>
      <Notice>{failure}</Notice>
      {queue.items.length > 0 && <Section title="Photos"><div className="p-4 sm:px-5"><PhotoQueue {...queueProps} queue={queue} busy={busy} /></div></Section>}
      <div className="btn-row">
        <button type="button" className={BTN} onClick={send} disabled={busy}>{busy ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : <RotateCcw className="h-4 w-4" aria-hidden="true" />} {busy ? 'Sending…' : 'Try again'}</button>
        {!busy && <button type="button" className={BTN_GHOST} onClick={onDone}>Continue without them <ArrowRight className="h-4 w-4" aria-hidden="true" /></button>}
      </div>
    </div>
  )
}
