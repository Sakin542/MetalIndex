import { Link } from 'react-router-dom'
import { AlertTriangle, CircleAlert, Hourglass } from 'lucide-react'
import { db } from '../../data/store.js'

const LOOK = {
  high: [AlertTriangle, 'bg-red-50 text-red-600', 'High'],
  medium: [CircleAlert, 'bg-[#fdf1de] text-[#c46a14]', 'Medium'],
  info: [Hourglass, 'bg-[#e3f0fb] text-[#1d6fa8]', 'Info'],
}

/** Alerts as links to their sample. Opening one marks it as read. */
export default function AlertList({ alerts, onOpen }) {
  return (
    <ul className="divide-y divide-ink/6">
      {alerts.map((a) => {
        const [Icon, tone, severity] = LOOK[a.severity]
        return (
          <li key={a.id}>
            <Link
              to={`/dashboard/samples?q=${encodeURIComponent(a.code)}`}
              onClick={() => {
                db.markAlertsRead([a.id])
                onOpen?.()
              }}
              className="flex items-start gap-3 px-4 py-3 transition hover:bg-mint/60"
            >
              <span className={`grid h-8 w-8 shrink-0 place-items-center rounded-full ${tone}`}>
                <Icon className="h-4 w-4" aria-hidden="true" />
              </span>
              <span className="min-w-0 flex-1">
                <span className={`block text-[13px] leading-snug text-ink ${a.unread ? 'font-semibold' : ''}`}>
                  <span className="sr-only">{severity}: </span>
                  {a.title}
                </span>
                <span className="mt-0.5 block text-[12px] text-ink/60">{a.detail}</span>
              </span>
              {a.unread && (
                <span className="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-[#1a68c0]">
                  <span className="sr-only">Unread</span>
                </span>
              )}
            </Link>
          </li>
        )
      })}
    </ul>
  )
}
