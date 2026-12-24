import { useEffect, useRef, useState } from 'react'
import { Bell } from 'lucide-react'
import { db } from '../../data/store.js'
import { useAlerts } from '../../hooks/useAlerts.js'
import AlertList from './AlertList.jsx'

/** Bell in the top bar with the live number of unread alerts. */
export default function NotificationBell() {
  const alerts = useAlerts()
  const [open, setOpen] = useState(false)
  const ref = useRef(null)
  const button = useRef(null)
  const unread = alerts.filter((a) => a.unread).length

  useEffect(() => {
    if (!open) return
    const onDown = (e) => !ref.current.contains(e.target) && setOpen(false)
    const onKey = (e) => {
      if (e.key !== 'Escape') return
      setOpen(false)
      button.current?.focus()
    }
    document.addEventListener('mousedown', onDown)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('mousedown', onDown)
      document.removeEventListener('keydown', onKey)
    }
  }, [open])

  return (
    <div ref={ref} className="sm:relative">
      <button
        ref={button}
        type="button"
        onClick={() => setOpen((v) => !v)}
        aria-expanded={open}
        aria-label={`Alerts, ${unread} unread`}
        className="relative grid h-10 w-10 place-items-center rounded-xl text-ink hover:bg-mint"
      >
        <Bell className="h-5 w-5" aria-hidden="true" />
        {unread > 0 && (
          <span className="absolute right-1 top-1 grid h-4 min-w-4 place-items-center rounded-full bg-red-600 px-1 text-[10px] font-bold text-white">
            {unread > 99 ? '99+' : unread}
          </span>
        )}
      </button>
      {open && (
        <section
          aria-label="Alerts"
          className="absolute inset-x-3 top-full z-50 mt-2 overflow-hidden rounded-2xl bg-white shadow-xl ring-1 ring-ink/10 sm:inset-x-auto sm:right-0 sm:w-96"
        >
          <div className="flex items-center justify-between border-b border-ink/8 px-4 py-3">
            <h2 className="font-display text-[16px] font-semibold text-ink">Alerts</h2>
            {unread > 0 && (
              <button type="button" onClick={() => db.markAlertsRead(alerts.map((a) => a.id))} className="text-[12px] font-semibold text-[#0b7a86] hover:text-leaf-700">
                Mark all as read
              </button>
            )}
          </div>
          <div className="max-h-[60vh] overflow-y-auto">
            {alerts.length ? (
              <AlertList alerts={alerts} onOpen={() => setOpen(false)} />
            ) : (
              <p className="px-4 py-8 text-center text-[13px] text-ink/60">Nothing needs attention.</p>
            )}
          </div>
        </section>
      )}
    </div>
  )
}
