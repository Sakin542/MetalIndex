import { useEffect, useRef, useState } from 'react'
import { Loader2, RefreshCw, Shuffle, X } from 'lucide-react'
import { api, apiError } from '../../lib/api.js'
import { fmtNumber, fmtTime } from '../../lib/research.js'
import { fmtLength } from '../../lib/sampling.js'
import { BTN, BTN_GHOST } from '../dashboard/ui.jsx'
import { ConfirmDialog, Notice } from '../access/ui.jsx'
import { useWorkspace } from '../research/context.js'

const POLL_MS = 2000
const WAIT_MS = 20000
const isOpen = (run) => ['queued', 'running'].includes(run?.status)

/** Makes the points, asks before something is lost, and follows a plan that the queue works on. onChange(plan) */
export default function Generate({ plan, onChange, onReload }) {
  const { p } = useWorkspace()
  const [run, setRun] = useState(plan.run)
  const [busy, setBusy] = useState(false)
  const [failure, setFailure] = useState('')
  const [message, setMessage] = useState('')
  const [ask, setAsk] = useState(null) // { about, text }
  const confirmed = useRef([])
  const [slow, setSlow] = useState(false)
  const open = isOpen(run)

  const start = async (confirm) => {
    confirmed.current = confirm
    setAsk(null)
    setBusy(true)
    setFailure('')
    setMessage('')
    try {
      const { data } = await api.post(`/sampling-plans/${plan.id}/generate`, { version: plan.version, confirm }, { timeout: 120000 })
      setRun(data.data.run)
      onChange(data.data)
      if (!isOpen(data.data.run)) setMessage(data.message)
    } catch (err) {
      const about = /^confirm_(\w+)$/.exec(err.response?.data?.code ?? '')?.[1]
      if (about) setAsk({ about, text: err.response.data.message })
      else setFailure(apiError(err).message)
    }
    setBusy(false)
  }

  const reload = useRef(onReload)
  reload.current = onReload
  useEffect(() => {
    if (!open) return undefined
    const began = Date.now()
    const timer = setInterval(async () => {
      const next = await api.get(`/sampling-plans/${plan.id}/generate`).then(({ data }) => data.data.run, () => null)
      if (!next) return
      setRun(next)
      setSlow(next.status === 'queued' && Date.now() - began > WAIT_MS)
      if (!isOpen(next)) {
        if (next.status === 'done') setMessage(`${next.points} points generated.`)
        reload.current()
      }
    }, POLL_MS)
    return () => { clearInterval(timer); setSlow(false) }
  }, [open, plan.id])

  const cancel = () => api.delete(`/sampling-plans/${plan.id}/generate`).then(({ data }) => { setRun(data.data.run); setMessage(data.message) }, (err) => setFailure(apiError(err).message))
  const { generated } = plan
  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center gap-2">
        {open ? (
          <button type="button" className={BTN_GHOST} onClick={cancel}><X className="h-4 w-4" aria-hidden="true" /> Stop</button>
        ) : (
          <button type="button" className={BTN} disabled={busy} onClick={() => start([])}>{busy ? <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" /> : generated ? <RefreshCw className="h-4 w-4" aria-hidden="true" /> : <Shuffle className="h-4 w-4" aria-hidden="true" />} {generated ? 'Generate again' : 'Generate points'}</button>
        )}
        {generated && !open && (
          <p className="text-[12.5px] text-ink/70">
            {fmtNumber(generated.points, p)} points, {fmtTime(generated.finished_at, p)}{generated.summary?.spacing ? `, spacing ${fmtLength(generated.summary.spacing, p)}` : ''}{generated.settings.seed != null ? `, seed ${generated.settings.seed}` : ''}, algorithm {generated.algorithm_version}
          </p>
        )}
      </div>
      {open && (
        <div>
          <progress max="100" value={run.progress} aria-label="Progress" className="h-2 w-full accent-leaf-600" />
          <p role="status" className="text-[12.5px] text-ink/75">{run.status === 'queued' ? 'Waiting for the queue.' : `${run.progress}% done.`} You can leave this page, the work goes on.</p>
          {slow && <Notice>Nothing has started yet. An administrator can check that the queue worker is running.</Notice>}
        </div>
      )}
      <Notice ok>{message}</Notice>
      <Notice>{failure || (run?.status === 'failed' && !busy && !message ? run.message : '')}</Notice>
      {plan.outdated && !open && <Notice>The area, zones or settings changed after these points were made. Generate them again.</Notice>}
      {ask && <ConfirmDialog title={ask.about === 'points' ? 'Replace the points?' : 'Generate with these strata?'} consequences={[ask.text]} confirmLabel="Generate" danger={ask.about === 'points'} onConfirm={async () => start([...confirmed.current, ask.about])} onClose={() => setAsk(null)} />}
    </div>
  )
}
