import { Link } from 'react-router-dom'
import { ShieldAlert } from 'lucide-react'
import { BTN, BTN_GHOST, PANEL } from '../../components/dashboard/ui.jsx'

export default function AccessDenied({ unverified = false }) {
  return (
    <div className="p-4 sm:p-6">
      <section className={`${PANEL} mx-auto max-w-lg px-6 py-12 text-center`} role="alert">
        <span className="mx-auto grid h-14 w-14 place-items-center rounded-full bg-red-50 text-red-600">
          <ShieldAlert className="h-7 w-7" aria-hidden="true" />
        </span>
        <h1 className="mt-4 font-display text-[24px] font-bold text-ink">Access denied</h1>
        <p className="mt-2 text-[14px] text-ink/70">
          {unverified
            ? 'Verify your email address first. This page is available as soon as you open the link we sent you.'
            : 'Your role does not include this page. An administrator may have changed your access.'}
        </p>
        <div className="mt-6 flex flex-wrap justify-center gap-2">
          <Link to="/dashboard" className={BTN}>Go to dashboard</Link>
          {!unverified && <Link to="/dashboard/profile" className={BTN_GHOST}>See your role</Link>}
        </div>
      </section>
    </div>
  )
}
