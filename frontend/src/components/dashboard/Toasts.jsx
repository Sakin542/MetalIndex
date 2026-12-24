import { useEffect, useRef, useState } from 'react'
import { AlertTriangle, CheckCircle2, RefreshCw, X } from 'lucide-react'
import { TAB_ID, uid, useDB } from '../../data/store.js'
import { useAlerts } from '../../hooks/useAlerts.js'

const LOOK = {
  done: [CheckCircle2, 'text-leaf-600'],
  sync: [RefreshCw, 'text-[#1a68c0]'],
  alert: [AlertTriangle, 'text-red-600'],
}
const SHOW_MS = 5000

/** Short confirmations: every change to the data (from this tab or another) and any alert it raises. */
export default function Toasts() {
  const { activity } = useDB()
  const alerts = useAlerts()
  const [toasts, setToasts] = useState([])
  const latest = useRef(activity[0]?.id)
  const known = useRef(new Set(alerts.map((a) => a.id)))
  const timers = useRef(new Set())

  useEffect(() => {
    const pending = timers.current
    return () => pending.forEach(clearTimeout)
  }, [])

  useEffect(() => {
    const raised = alerts.filter((a) => !known.current.has(a.id))
    known.current = new Set(alerts.map((a) => a.id))

    const entry = activity[0]
    if (!entry || entry.id === latest.current) return
    latest.current = entry.id

    const next = [entry.tab === TAB_ID ? { kind: 'done', text: entry.text } : { kind: 'sync', text: `${entry.text} (in another tab)` }]
    if (raised.length && entry.kind !== 'data') {
      next.push({ kind: 'alert', text: raised.length === 1 ? raised[0].title : `${raised.length} new alerts` })
    }
    const added = next.map((t) => ({ ...t, id: uid('toast') }))
    setToasts((all) => [...all, ...added].slice(-4))
    const timer = setTimeout(() => {
      timers.current.delete(timer)
      setToasts((all) => all.filter((t) => !added.some((a) => a.id === t.id)))
    }, SHOW_MS)
    timers.current.add(timer)
  }, [activity, alerts])

  return (
    <div role="status" className="pointer-events-none fixed inset-x-4 bottom-4 z-70 flex flex-col items-end gap-2 print:hidden sm:left-auto sm:w-90">
      {toasts.map((t) => {
        const [Icon, tone] = LOOK[t.kind]
        return (
          <div key={t.id} className="animate-fade-up pointer-events-auto flex w-full items-start gap-3 rounded-xl bg-white p-3.5 shadow-xl ring-1 ring-ink/10">
            <Icon className={`mt-px h-4.5 w-4.5 shrink-0 ${tone}`} aria-hidden="true" />
            <p className="min-w-0 flex-1 text-[13px] leading-snug text-ink">{t.text}</p>
            <button type="button" aria-label="Dismiss" onClick={() => setToasts((all) => all.filter((x) => x.id !== t.id))} className="text-ink/45 hover:text-ink">
              <X className="h-4 w-4" />
            </button>
          </div>
        )
      })}
    </div>
  )
}
